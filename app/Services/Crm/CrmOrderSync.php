<?php

namespace App\Services\Crm;

use App\Enums\CrmChannelEnum;
use App\Enums\OrderStatusEnum;
use App\Models\CrmFollowUp;
use App\Models\Order;
use App\Support\EgyptianMobile;

/** Keeps the follow-up list in step with orders, whichever path created or changed them. */
class CrmOrderSync
{
    public function __construct(
        private readonly CrmContactService $contacts,
        private readonly CrmReminderService $reminders,
    ) {}

    /** Ties the order to whoever will be called about it: the recipient's number, else the account's. */
    public function link(Order $order): void
    {
        if ($order->crm_contact_id) {
            return;
        }

        $user = $order->user;
        $phone = $order->recipient_phone ?: $user?->mobile;
        $number = EgyptianMobile::normalize($phone);
        $own = EgyptianMobile::normalize($user?->mobile);
        // A different number is a gift recipient, who is not the account holder. With no number
        // on the account there is nothing to show the one called is theirs.
        $isHolder = $number === null || $number === $own;

        $contact = $this->contacts->findOrCreate(
            $order->address?->name ?: ($user?->name ?: 'عميل'),
            $phone,
            CrmChannelEnum::WEBSITE,
            $isHolder ? $order->user_id : null,
        );

        // Past the model, so linking does not count as an edit of the order.
        Order::whereKey($order->id)->toBase()->update(['crm_contact_id' => $contact->id]);
        $order->setAttribute('crm_contact_id', $contact->id);
        $order->syncOriginalAttribute('crm_contact_id');
    }

    public function orderCreated(Order $order): void
    {
        $this->link($order);

        // The chat turned into an order, so its reminder has done its job.
        CrmFollowUp::open()
            ->where('contact_id', $order->crm_contact_id)
            ->where('kind', CrmFollowUp::MANUAL)
            ->whereNull('order_id')
            ->update(['done_at' => now()]);

        $this->reminders->orderCreated($order);
    }

    public function orderStatusChanged(Order $order): void
    {
        // Back to pending, an order keeps what was typed about it, but its after-delivery
        // reminders would keep it off Today for weeks.
        CrmFollowUp::open()
            ->where('order_id', $order->id)
            ->when(
                $order->status === OrderStatusEnum::PENDING->value,
                fn ($query) => $query->whereIn('kind', [CrmFollowUp::CHECK_IN, CrmFollowUp::REFILL]),
            )
            ->update(['done_at' => now()]);

        if ($order->status === OrderStatusEnum::COMPLETED->value) {
            $this->reminders->orderCompleted($order);
        }
    }
}
