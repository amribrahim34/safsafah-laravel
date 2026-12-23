<?php

namespace App\Services\Crm;

use App\Models\CrmFollowUp;
use App\Models\Order;

/** Reminders nobody has to type: after a delivery, and when what was bought is likely running out. */
class CrmReminderService
{
    public const CHECK_IN_DAYS = 5;

    public function orderCompleted(Order $order): void
    {
        $order->loadMissing(['crmContact', 'items.product']);
        $contact = $order->crmContact;

        if (! $contact || $contact->opted_out_at) {
            return;
        }

        $this->remind($order, CrmFollowUp::CHECK_IN, self::CHECK_IN_DAYS, 'متابعة بعد الاستلام');

        foreach ($order->items->groupBy('product_id') as $lines) {
            $product = $lines->first()->product;

            if ($product?->refill_days) {
                // The newest delivery decides when it runs out.
                $this->closeRefills($order->crm_contact_id, [$product->id]);
                // Two of them last twice as long.
                $this->remind(
                    $order,
                    CrmFollowUp::REFILL,
                    $product->refill_days * (int) $lines->sum('quantity'),
                    "{$product->name_ar} قرب يخلص",
                    $product->id,
                );
            }
        }
    }

    /** Buying a product again answers the reminder that it was running out. */
    public function orderCreated(Order $order): void
    {
        $this->closeRefills($order->crm_contact_id, $order->items()->pluck('product_id')->all());
    }

    private function closeRefills(int $contactId, array $productIds): void
    {
        CrmFollowUp::open()
            ->where('contact_id', $contactId)
            ->where('kind', CrmFollowUp::REFILL)
            ->whereIn('product_id', $productIds)
            ->update(['done_at' => now()]);
    }

    private function remind(Order $order, string $kind, int $days, string $note, ?int $productId = null): void
    {
        CrmFollowUp::create([
            'contact_id' => $order->crm_contact_id,
            'order_id' => $order->id,
            'product_id' => $productId,
            'kind' => $kind,
            'due_on' => CrmFollowUpService::cairoDate($days),
            'note' => $note,
        ]);
    }
}
