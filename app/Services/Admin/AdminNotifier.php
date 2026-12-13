<?php

namespace App\Services\Admin;

use App\Enums\OrderStatusEnum;
use App\Models\Admin;
use App\Models\AdminNotification;
use App\Models\Collaborator;
use App\Models\Order;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Writes the dashboard notifications. Called from model observers, so every path that creates or
 * changes a record is covered. A new event type needs one method here and one call to it.
 *
 * Nothing in here may break the action being reported: rows are written after the surrounding
 * transaction commits, and failures are only logged.
 */
class AdminNotifier
{
    public function orderCreated(Order $order): void
    {
        $this->later(function () use ($order) {
            $order = $order->fresh(['user', 'address']);
            if (! $order) {
                return;
            }

            $this->write(
                AdminNotification::ORDER_CREATED,
                "طلب جديد #{$order->id}",
                $this->customerName($order).' · '.$this->money($order->total),
                "/orders/{$order->id}",
                null,
            );
        });
    }

    public function orderStatusChanged(Order $order, string $from, string $to): void
    {
        $actor = $this->actor();

        $this->later(function () use ($order, $from, $to, $actor) {
            $by = match (true) {
                $actor instanceof Admin => $actor->name,
                $actor instanceof User => (int) $actor->id === (int) $order->user_id ? 'العميل' : $actor->name,
                default => 'النظام',
            };
            $canceled = $to === OrderStatusEnum::CANCELED->value;

            $this->write(
                $canceled ? AdminNotification::ORDER_CANCELED : AdminNotification::ORDER_STATUS,
                $canceled ? "إلغاء الطلب #{$order->id}" : "تحديث حالة الطلب #{$order->id}",
                $this->customerName($order).' · من «'.$this->statusLabel($from).'» إلى «'.$this->statusLabel($to).'» · بواسطة '.$by,
                "/orders/{$order->id}",
                $actor,
            );
        });
    }

    public function collaboratorApplied(Collaborator $collaborator): void
    {
        $this->later(function () use ($collaborator) {
            $user = $collaborator->user;
            $code = $collaborator->requested_code ? ' · الكود المطلوب: '.$collaborator->requested_code : '';

            $this->write(
                AdminNotification::COLLABORATOR_APPLIED,
                'طلب تعاون جديد',
                trim(($user?->name ?? 'مستخدم').($user?->mobile ? ' · '.$user->mobile : '')).$code,
                "/collaborators/{$collaborator->id}",
                null,
            );
        });
    }

    private function later(callable $callback): void
    {
        DB::afterCommit(fn () => rescue($callback));
    }

    /** One row per admin. Whoever did the action sees it already read. */
    private function write(string $type, string $title, string $body, string $link, ?Authenticatable $actor): void
    {
        $now = now();
        $actorId = $actor instanceof Admin ? (int) $actor->id : null;

        AdminNotification::insert(Admin::query()->pluck('id')->map(fn ($id) => [
            'admin_id' => $id,
            'type' => $type,
            'title' => $title,
            'body' => Str::limit($body, 490),
            'link' => $link,
            'read_at' => (int) $id === $actorId ? $now : null,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all());
    }

    private function actor(): ?Authenticatable
    {
        return auth('sanctum')->user() ?? auth()->user();
    }

    private function customerName(Order $order): string
    {
        return $order->address?->name ?: ($order->user?->name ?: 'عميل');
    }

    private function money(float|string|null $amount): string
    {
        return rtrim(rtrim(number_format((float) $amount, 2), '0'), '.').' ج.م';
    }

    /** Same wording as the dashboard's order pages. */
    private function statusLabel(string $status): string
    {
        return match (OrderStatusEnum::tryFrom($status)) {
            OrderStatusEnum::PENDING => 'قيد الانتظار',
            OrderStatusEnum::CONFIRMED => 'مؤكد',
            OrderStatusEnum::PROCESSING => 'قيد المعالجة',
            OrderStatusEnum::SHIPPED => 'تم الشحن',
            OrderStatusEnum::COMPLETED => 'مكتمل',
            OrderStatusEnum::CANCELED => 'ملغي',
            OrderStatusEnum::REFUNDED => 'مُسترجع',
            OrderStatusEnum::FAILED => 'فشل',
            OrderStatusEnum::ON_HOLD => 'معلّق',
            null => $status,
        };
    }
}
