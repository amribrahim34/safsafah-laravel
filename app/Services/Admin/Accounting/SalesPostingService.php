<?php

namespace App\Services\Admin\Accounting;

use App\Enums\CollaboratorCommissionStatusEnum as CommissionStatus;
use App\Enums\OrderStatusEnum;
use App\Enums\ShipmentStatusEnum;
use App\Models\Account;
use App\Models\CollaboratorCommission;
use App\Models\CollaboratorPayout;
use App\Models\JournalEntry;
use App\Models\Order;
use App\Models\OrderRevenue;
use App\Models\Shipment;
use App\Support\GiftBoxes;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Turns what happens in the shop into ledger entries: a completed order books revenue and cost, a delivered parcel
 * books the courier's fee, an approved commission is an expense, a payout settles it.
 *
 * Nothing here may break the shop: a failure is logged and the next run (or `accounting:backfill`) picks it up,
 * because every posting is idempotent. Nothing is posted before the start date chosen in the accounting settings.
 */
class SalesPostingService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly AccountingSettings $settings,
        private readonly PeriodService $periods,
        private readonly OrderCostService $costs,
    ) {
    }

    public function enabledFor(CarbonInterface|string $date): bool
    {
        $from = $this->settings->salesPostingFrom();

        return $from !== null && CarbonImmutable::parse($date)->toDateString() >= $from;
    }

    /** Runs a posting without ever letting it break the caller. */
    public function safely(callable $work): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            report($e);
        }
    }

    // ---- Orders -----------------------------------------------------------------------------------------

    /** Called when an order's status changes. */
    public function orderStatusChanged(Order $order, ?string $oldStatus): void
    {
        $this->safely(function () use ($order, $oldStatus) {
            if ($order->status === OrderStatusEnum::COMPLETED->value) {
                $this->completeOrder($order, now());
            } elseif ($oldStatus === OrderStatusEnum::COMPLETED->value) {
                $this->uncompleteOrder($order);
            }
        });
        // Stock, not bookkeeping, so it does not wait for the posting start date.
        $this->safely(fn () => $this->costs->releaseIfDead($order->id));
    }

    /**
     * Revenue, cost and the courier's fee for a completed order.
     *
     * @return array{revenue:bool, costed:int, missing:int}
     */
    public function completeOrder(Order $order, CarbonInterface $date): array
    {
        $result = ['revenue' => false, 'costed' => 0, 'missing' => 0];

        if (! $this->enabledFor($date)) {
            return $result;
        }

        $order->loadMissing(['payment', 'shipment']);

        $revenue = $this->postRevenue($order, $date);
        $result['revenue'] = $revenue !== null;

        $entryDate = $revenue?->entry_date ?? $date;
        $this->safely(fn () => $this->postPackaging($order, $entryDate));
        $settled = $this->costs->settle($order, $entryDate);
        $result['costed'] = $settled['costed'];
        $result['missing'] = $settled['missing'];

        if ($order->shipment) {
            $this->postShippingCost($order->shipment, $date);
        }

        return $result;
    }

    private function postRevenue(Order $order, CarbonInterface $date): ?OrderRevenue
    {
        if (OrderRevenue::query()->active()->where('order_id', $order->id)->exists()) {
            return null;
        }

        $total = Money::toPiastres($order->total);
        $discounts = Money::toPiastres((float) $order->discount + (float) $order->points_discount);
        $shipping = Money::toPiastres($order->shipping);

        // Whatever is left after shipping is goods (tax, if any, rides along), so the entry always balances.
        $sales = max(0, $total + $discounts - $shipping);
        $shipping = $total + $discounts - $sales;

        if ($total + $discounts === 0) {
            return null; // a free order carries no revenue
        }

        $method = $order->payment?->payment_method;
        $debitAccount = $method === 'CASH_ON_DELIVERY' ? Account::forKey('COD_RECEIVABLE') : $this->settings->onlinePaymentAccount();
        $date = $this->openDate($date);
        $count = OrderRevenue::query()->where('order_id', $order->id)->count();

        return DB::transaction(function () use ($order, $total, $discounts, $sales, $shipping, $method, $debitAccount, $date, $count) {
            $entry = $this->ledger->post([
                'entry_date'  => $date,
                'memo'        => __('messages.accounting_sale_memo', ['order' => $order->id]),
                'kind'        => 'SALE',
                'source_type' => 'order',
                'source_id'   => $order->id,
                'event'       => $count === 0 ? 'REVENUE' : 'REVENUE:'.($count + 1),
                'lines'       => [
                    ['account_id' => $debitAccount->id, 'debit' => $total, 'dimension' => 'order:'.$order->id],
                    ['account_id' => Account::forKey('SALES_DISCOUNTS')->id, 'debit' => $discounts, 'dimension' => 'order:'.$order->id],
                    ['account_id' => Account::forKey('SALES_REVENUE')->id, 'credit' => $sales, 'dimension' => 'order:'.$order->id],
                    ['account_id' => Account::forKey('SHIPPING_INCOME')->id, 'credit' => $shipping, 'dimension' => 'order:'.$order->id],
                ],
            ]);

            return OrderRevenue::create([
                'order_id'         => $order->id,
                'journal_entry_id' => $entry->id,
                'entry_date'       => $entry->entry_date,
                'sales'            => $sales,
                'discounts'        => $discounts,
                'shipping_income'  => $shipping,
                'total'            => $total,
                'payment_method'   => $method,
            ]);
        });
    }

    /** An order that was completed is no longer: its revenue and cost are reversed. */
    public function uncompleteOrder(Order $order): void
    {
        $date = $this->openDate(now());

        DB::transaction(function () use ($order, $date) {
            foreach (OrderRevenue::query()->active()->where('order_id', $order->id)->get() as $revenue) {
                $this->ledger->reverse(JournalEntry::query()->findOrFail($revenue->journal_entry_id), $date, __('messages.accounting_sale_reversal_memo', ['order' => $order->id]));
                $revenue->update(['reversed_at' => now()]);
            }

            $this->costs->reverse($order, $date);

            if ($entry = $this->activeEntry('order', $order->id, 'PACKAGING')) {
                $this->ledger->reverse($entry, $date, __('messages.accounting_packaging_reversal_memo', ['order' => $order->id]));
            }
        });
    }

    /** What wrapping the order's gift boxes cost, paid in cash. The price charged for it is already in the sale. */
    public function postPackaging(Order $order, CarbonInterface $date): ?JournalEntry
    {
        if (! GiftBoxes::ready() || ! $this->enabledFor($date) || $this->activeEntry('order', $order->id, 'PACKAGING')) {
            return null;
        }

        $cost = Money::toPiastres($order->boxes()->sum('packaging_cost'));

        if ($cost <= 0) {
            return null;
        }

        $count = JournalEntry::query()->where(['source_type' => 'order', 'source_id' => $order->id])->where('event', 'like', 'PACKAGING%')->count();

        return $this->ledger->post([
            'entry_date'  => $this->openDate($date),
            'memo'        => __('messages.accounting_packaging_memo', ['order' => $order->id]),
            'kind'        => 'PACKAGING',
            'source_type' => 'order',
            'source_id'   => $order->id,
            'event'       => $count === 0 ? 'PACKAGING' : 'PACKAGING:'.($count + 1),
            'lines'       => [
                ['account_id' => Account::forKey('PACKAGING')->id, 'debit' => $cost, 'dimension' => 'order:'.$order->id],
                ['account_id' => Account::forKey('CASH')->id, 'credit' => $cost, 'dimension' => 'order:'.$order->id],
            ],
        ]);
    }

    // ---- Shipping ---------------------------------------------------------------------------------------

    /** Called when a shipment changes. Only a parcel that reached its end (delivered or returned) costs us the fee. */
    public function shipmentChanged(Shipment $shipment): void
    {
        $this->safely(function () use ($shipment) {
            if (in_array($shipment->status, [ShipmentStatusEnum::DELIVERED, ShipmentStatusEnum::RETURNED], true)) {
                $this->postShippingCost($shipment, now());
            }
        });
    }

    public function postShippingCost(Shipment $shipment, CarbonInterface $date): ?JournalEntry
    {
        $cost = Money::toPiastres($shipment->cost);
        $currency = strtoupper((string) ($shipment->cost_currency ?: 'EGP'));

        if ($cost <= 0 || $currency !== 'EGP' || ! $this->enabledFor($date)) {
            return null;
        }

        return $this->ledger->post([
            'entry_date'  => $this->openDate($date),
            'memo'        => __('messages.accounting_shipping_cost_memo', ['order' => $shipment->order_id]),
            'kind'        => 'SHIPPING',
            'source_type' => 'shipment',
            'source_id'   => $shipment->id,
            'event'       => 'SHIPPING_COST',
            'lines'       => [
                ['account_id' => Account::forKey('SHIPPING_EXPENSE')->id, 'debit' => $cost, 'dimension' => 'order:'.$shipment->order_id],
                ['account_id' => Account::forKey('COURIER_PAYABLE')->id, 'credit' => $cost, 'dimension' => 'order:'.$shipment->order_id],
            ],
        ]);
    }

    // ---- Collaborators ----------------------------------------------------------------------------------

    /** Called when a commission changes status: earned means an expense, no longer earned means undo it. */
    public function commissionChanged(CollaboratorCommission $commission, ?string $oldStatus): void
    {
        $this->safely(function () use ($commission, $oldStatus) {
            if ($commission->status === CommissionStatus::APPROVED->value) {
                $this->postCommission($commission, $commission->approved_at ?? now());
            } elseif ($oldStatus === CommissionStatus::APPROVED->value && $commission->status !== CommissionStatus::PAID->value) {
                $this->reverseCommission($commission);
            }
        });
    }

    public function postCommission(CollaboratorCommission $commission, CarbonInterface $date): ?JournalEntry
    {
        $amount = Money::toPiastres($commission->amount);

        if ($amount <= 0 || ! $this->enabledFor($date) || $this->activeEntry('collaborator_commission', $commission->id, 'EARNED')) {
            return null;
        }

        $count = JournalEntry::query()->where(['source_type' => 'collaborator_commission', 'source_id' => $commission->id])->where('event', 'like', 'EARNED%')->count();

        return $this->ledger->post([
            'entry_date'  => $this->openDate($date),
            'memo'        => __('messages.accounting_commission_memo', ['order' => $commission->order_id]),
            'kind'        => 'COMMISSION',
            'source_type' => 'collaborator_commission',
            'source_id'   => $commission->id,
            'event'       => $count === 0 ? 'EARNED' : 'EARNED:'.($count + 1),
            'lines'       => [
                ['account_id' => Account::forKey('COMMISSION_EXPENSE')->id, 'debit' => $amount, 'dimension' => 'order:'.$commission->order_id],
                ['account_id' => Account::forKey('COMMISSIONS_PAYABLE')->id, 'credit' => $amount, 'dimension' => 'collaborator:'.$commission->collaborator_id],
            ],
        ]);
    }

    private function reverseCommission(CollaboratorCommission $commission): void
    {
        $entry = $this->activeEntry('collaborator_commission', $commission->id, 'EARNED');

        if ($entry) {
            $this->ledger->reverse($entry, $this->openDate(now()), __('messages.accounting_commission_reversal_memo', ['order' => $commission->order_id]));
        }
    }

    public function payoutCreated(CollaboratorPayout $payout): void
    {
        $this->safely(fn () => $this->postPayout($payout, $payout->paid_at ?? now()));
    }

    public function postPayout(CollaboratorPayout $payout, CarbonInterface $date): ?JournalEntry
    {
        $amount = Money::toPiastres($payout->amount);

        if ($amount <= 0 || ! $this->enabledFor($date)) {
            return null;
        }

        return $this->ledger->post([
            'entry_date'  => $this->openDate($date),
            'memo'        => __('messages.accounting_payout_memo', ['collaborator' => $payout->collaborator?->name ?? '#'.$payout->collaborator_id]),
            'kind'        => 'PAYOUT',
            'source_type' => 'collaborator_payout',
            'source_id'   => $payout->id,
            'event'       => 'PAYOUT',
            'lines'       => [
                ['account_id' => Account::forKey('COMMISSIONS_PAYABLE')->id, 'debit' => $amount, 'dimension' => 'collaborator:'.$payout->collaborator_id],
                ['account_id' => $this->settings->payoutAccount()->id, 'credit' => $amount],
            ],
        ]);
    }

    // ---- Helpers ----------------------------------------------------------------------------------------

    /** The latest entry of this kind that has not been reversed. */
    private function activeEntry(string $sourceType, int $sourceId, string $eventBase): ?JournalEntry
    {
        return JournalEntry::query()
            ->where(['source_type' => $sourceType, 'source_id' => $sourceId])
            ->where('event', 'like', $eventBase.'%')
            ->whereDoesntHave('reversal')
            ->latest('id')
            ->first();
    }

    /** The wanted date, or today when that month is already closed. */
    private function openDate(CarbonInterface|string $date): CarbonInterface
    {
        $date = CarbonImmutable::parse($date);

        return $this->periods->isClosed($date) ? now() : $date;
    }
}
