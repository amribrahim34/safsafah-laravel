<?php

namespace App\Services\Crm;

use App\Enums\OrderStatusEnum;
use App\Models\CrmActivity;
use App\Models\CrmContact;
use App\Models\CrmFollowUp;
use App\Models\PromoCode;
use App\Support\EgyptianMobile;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The customer list, one customer's history, and what was offered to them. */
class CrmCustomerService
{
    public const NOT_CONTACTED_DAYS = 30;

    public const NOT_BOUGHT_DAYS = 60;

    public const FILTERS = ['stale', 'never_offered', 'lapsed', 'opted_out'];

    public function list(?string $search, ?string $filter): LengthAwarePaginator
    {
        return CrmContact::query()
            ->withCount(['orders' => fn ($query) => $this->bought($query)])
            ->withMax(['orders as last_order_at' => fn ($query) => $this->bought($query)], 'created_at')
            ->withMax(['activities as last_offer_at' => fn ($query) => $query->where('type', CrmActivity::OFFER)], 'created_at')
            ->when($search, fn ($query) => $this->search($query, $search))
            ->when($filter, fn ($query) => $this->filter($query, $filter))
            ->latest('id')
            ->paginate(20);
    }

    /** Promo codes a customer could still use, newest first. */
    public function offerCodes(): Collection
    {
        return PromoCode::query()
            ->where('active', true)
            ->where(fn ($query) => $query->whereNull('expiry_date')->orWhere('expiry_date', '>', now()))
            ->where(fn ($query) => $query->whereNull('usage_limit')->orWhereColumn('times_used', '<', 'usage_limit'))
            ->latest('id')
            ->get(['id', 'code', 'discount', 'is_percent']);
    }

    /** Everything known about one customer. */
    public function history(CrmContact $contact): CrmContact
    {
        return $contact->load([
            'orders' => fn ($query) => $query->latest()->latest('id'),
            'activities' => fn ($query) => $query->with('promoCode')->latest()->latest('id'),
            'followUps' => fn ($query) => $query->open()->with(['contact', 'order', 'product'])->orderBy('due_on'),
        ]);
    }

    public function logOffer(CrmContact $contact, string $body, ?int $promoCodeId, ?int $adminId): CrmActivity
    {
        if ($contact->opted_out_at) {
            throw ValidationException::withMessages(['body' => 'العميل طلب عدم التواصل.']);
        }

        return DB::transaction(function () use ($contact, $body, $promoCodeId, $adminId) {
            $contact->update(['last_contacted_at' => now()]);

            return $contact->activities()->create([
                'type' => CrmActivity::OFFER,
                'body' => $body,
                'promo_code_id' => $promoCodeId,
                'admin_id' => $adminId,
            ]);
        });
    }

    public function setOptedOut(CrmContact $contact, bool $optedOut): CrmContact
    {
        return DB::transaction(function () use ($contact, $optedOut) {
            $contact->update(['opted_out_at' => $optedOut ? ($contact->opted_out_at ?? now()) : null]);

            // Order reminders stay: a pending order still has to be delivered.
            if ($optedOut) {
                CrmFollowUp::open()->where('contact_id', $contact->id)
                    ->where(fn ($query) => $query
                        ->whereNull('order_id')
                        ->orWhereIn('kind', [CrmFollowUp::CHECK_IN, CrmFollowUp::REFILL]))
                    ->update(['done_at' => now()]);
            }

            return $contact;
        });
    }

    /** Orders that were not canceled, failed or refunded. */
    private function bought(Builder $query): Builder
    {
        return $query->whereNotIn('status', [
            OrderStatusEnum::CANCELED->value,
            OrderStatusEnum::FAILED->value,
            OrderStatusEnum::REFUNDED->value,
        ]);
    }

    private function search(Builder $query, string $search): void
    {
        $digits = EgyptianMobile::digits($search);

        $query->where(function ($query) use ($search, $digits) {
            $query->where('name', 'like', "%{$search}%");

            if ($digits !== null) {
                $query->orWhere('mobile', 'like', "%{$digits}%");
            }
        });
    }

    private function filter(Builder $query, string $filter): void
    {
        if ($filter === 'opted_out') {
            $query->whereNotNull('opted_out_at');

            return;
        }

        // The other filters are lists of who to get back to.
        $query->whereNull('opted_out_at');

        match ($filter) {
            'stale' => $query->where(fn ($query) => $query
                ->whereNull('last_contacted_at')
                ->orWhere('last_contacted_at', '<', now()->subDays(self::NOT_CONTACTED_DAYS))),
            'never_offered' => $query->whereDoesntHave(
                'activities',
                fn ($query) => $query->where('type', CrmActivity::OFFER),
            ),
            'lapsed' => $query
                ->whereHas('orders', fn ($query) => $this->bought($query))
                ->whereDoesntHave('orders', fn ($query) => $this->bought($query)
                    ->where('created_at', '>=', now()->subDays(self::NOT_BOUGHT_DAYS))),
        };
    }
}
