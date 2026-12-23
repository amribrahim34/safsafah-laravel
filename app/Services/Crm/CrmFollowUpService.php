<?php

namespace App\Services\Crm;

use App\Enums\CrmChannelEnum;
use App\Enums\CrmOutcomeEnum;
use App\Enums\OrderStatusEnum;
use App\Models\CrmActivity;
use App\Models\CrmContact;
use App\Models\CrmFollowUp;
use App\Models\Order;
use App\Services\Admin\OrderService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** What the admin does about a chat or an order, and what is still waiting for them. */
class CrmFollowUpService
{
    public function __construct(
        private readonly CrmContactService $contacts,
        private readonly CrmOrderSync $sync,
        private readonly OrderService $orders,
    ) {}

    /** A calendar day in Cairo, where the store works; the app itself runs in UTC. */
    public static function cairoDate(int $addDays = 0): string
    {
        return now('Africa/Cairo')->addDays($addDays)->toDateString();
    }

    /** Pending orders nothing is scheduled for, so none can quietly drop off. */
    public function ordersToHandle(): Collection
    {
        return Order::query()
            ->with(['user', 'address', 'crmActivities'])
            ->where('status', OrderStatusEnum::PENDING->value)
            ->whereDoesntHave('crmFollowUps', fn ($query) => $query->whereNull('done_at'))
            ->oldest()
            ->orderBy('id')
            ->get();
    }

    public function dueFollowUps(): Collection
    {
        return CrmFollowUp::open()
            ->with(['contact', 'order', 'product'])
            ->where('due_on', '<=', self::cairoDate())
            ->orderBy('due_on')
            ->orderBy('id')
            ->get();
    }

    /** Saves a chat: who it was, what they asked, and when to get back to them. */
    public function quickAdd(array $data, ?int $adminId): CrmContact
    {
        return DB::transaction(function () use ($data, $adminId) {
            $contact = $this->contacts->findOrCreate(
                $data['name'],
                $data['mobile'] ?? null,
                CrmChannelEnum::from($data['channel']),
            );

            $this->record($contact->id, null, CrmOutcomeEnum::NOTE, $data['note'], $adminId);

            $contact->followUps()->create([
                'kind' => CrmFollowUp::MANUAL,
                'due_on' => $data['remind_on'] ?? self::cairoDate(1),
                'note' => $data['note'],
            ]);

            return $contact;
        });
    }

    public function logOrder(
        Order $order,
        CrmOutcomeEnum $outcome,
        ?string $note,
        ?string $nextOn,
        ?int $adminId,
    ): Order {
        // Reached but not ready: without a day to try again the order would just sit there.
        if ($outcome === CrmOutcomeEnum::REACHED && ! $nextOn) {
            $this->refuse('next_on', 'حدد اليوم اللي هتكلمه فيه تاني.');
        }

        return DB::transaction(function () use ($order, $outcome, $note, $nextOn, $adminId) {
            // Locked so a double tap cannot confirm twice and email the customer again.
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($outcome === CrmOutcomeEnum::CONFIRMED && $order->status !== OrderStatusEnum::PENDING->value) {
                $this->refuse('outcome', 'الطلب ليس قيد الانتظار.');
            }

            $this->sync->link($order);
            $this->record($order->crm_contact_id, $order->id, $outcome, $note, $adminId);

            if ($outcome === CrmOutcomeEnum::CONFIRMED) {
                $this->orders->updateOrderStatus($order->id, OrderStatusEnum::CONFIRMED->value);
            }

            if (in_array($outcome, [CrmOutcomeEnum::NO_ANSWER, CrmOutcomeEnum::MESSAGED, CrmOutcomeEnum::REACHED], true)) {
                CrmFollowUp::updateOrCreate(
                    ['order_id' => $order->id, 'kind' => CrmFollowUp::MANUAL, 'done_at' => null],
                    [
                        'contact_id' => $order->crm_contact_id,
                        'due_on' => $outcome === CrmOutcomeEnum::REACHED ? $nextOn : self::cairoDate(1),
                        'note' => match ($outcome) {
                            CrmOutcomeEnum::NO_ANSWER => 'لم يرد',
                            CrmOutcomeEnum::MESSAGED => 'في انتظار الرد',
                            default => $note ?: 'اتكلمنا، نرجع له',
                        },
                    ],
                );
            }

            return Order::with(['user', 'items.product', 'address', 'promoCode', 'payment', 'crmActivities'])
                ->findOrFail($order->id);
        });
    }

    public function logFollowUp(
        CrmFollowUp $followUp,
        CrmOutcomeEnum $outcome,
        ?string $note,
        ?string $nextOn,
        ?int $adminId,
    ): CrmFollowUp {
        if ($outcome === CrmOutcomeEnum::CONFIRMED) {
            $this->refuse('outcome', 'التأكيد يكون من الطلب نفسه.');
        }

        return DB::transaction(function () use ($followUp, $outcome, $note, $nextOn, $adminId) {
            $followUp = CrmFollowUp::whereKey($followUp->id)->lockForUpdate()->firstOrFail();

            if ($followUp->done_at) {
                $this->refuse('outcome', 'هذا التذكير انتهى بالفعل.');
            }

            $this->record($followUp->contact_id, $followUp->order_id, $outcome, $note, $adminId);

            if ($outcome === CrmOutcomeEnum::NO_ANSWER) {
                $followUp->update(['due_on' => self::cairoDate(1)]);
            }

            if (in_array($outcome, [CrmOutcomeEnum::REACHED, CrmOutcomeEnum::MESSAGED], true)) {
                $followUp->update(['done_at' => now()]);

                if ($nextOn) {
                    CrmFollowUp::create([
                        'contact_id' => $followUp->contact_id,
                        'order_id' => $followUp->order_id,
                        // Postponed, it is still about the same thing.
                        'product_id' => $followUp->product_id,
                        'kind' => $followUp->kind,
                        'due_on' => $nextOn,
                        'note' => $note ?: $followUp->note,
                    ]);
                }
            }

            return $followUp;
        });
    }

    private function record(int $contactId, ?int $orderId, CrmOutcomeEnum $outcome, ?string $note, ?int $adminId): void
    {
        CrmActivity::create([
            'contact_id' => $contactId,
            'order_id' => $orderId,
            'type' => $outcome === CrmOutcomeEnum::NOTE ? CrmActivity::NOTE : CrmActivity::CONTACT,
            'outcome' => $outcome,
            'body' => $note,
            'admin_id' => $adminId,
        ]);

        // Trying is not the same as reaching them.
        if (! in_array($outcome, [CrmOutcomeEnum::NOTE, CrmOutcomeEnum::NO_ANSWER], true)) {
            CrmContact::whereKey($contactId)->update(['last_contacted_at' => now()]);
        }
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
