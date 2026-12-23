<?php

namespace App\Services\Admin;

use App\Enums\OrderStatusEnum;
use App\Events\OrderCreated;
use App\Exceptions\PromoCodeException;
use App\Models\Address;
use App\Models\CrmContact;
use App\Models\Order;
use App\Models\Product;
use App\Models\PromoCode;
use App\Models\User;
use App\Services\Crm\CrmContactService;
use App\Services\Website\Orders\OrderCalculationService;
use App\Support\EgyptianMobile;
use App\Support\EmailAddress;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Orders the store records for a customer, e.g. one taken on WhatsApp. Prices come from the same
 * calculation as the website; only the shipping fee and an extra discount are the admin's to set.
 */
class ManualOrderService
{
    public function __construct(private readonly OrderCalculationService $calculation)
    {
    }

    /** @param  string  $mobile  Already normalised to 01XXXXXXXXX. */
    public function findCustomer(string $mobile): ?User
    {
        return User::whereIn('mobile', EgyptianMobile::variants($mobile))
            ->orderByRaw('mobile = ? desc', [$mobile])
            ->orderBy('id')
            ->first();
    }

    /**
     * @return array{subtotal: float, discount: float, manual_discount: float, shipping: float, default_shipping: float, total: float}
     */
    public function quote(array $data): array
    {
        return $this->totals($this->itemsFrom($data['items']), $this->promoCode($data), $data);
    }

    public function create(array $data): Order
    {
        $order = DB::transaction(function () use ($data) {
            $items = $this->itemsFrom($data['items']);
            // Locked so two orders cannot both take the code's last use.
            $promoCode = $this->promoCode($data, lock: true);
            $totals = $this->totals($items, $promoCode, $data);

            $customer = $this->findCustomer($data['mobile']) ?? $this->createCustomer($data);

            $order = Order::create([
                'user_id' => $customer->id,
                'subtotal' => $totals['subtotal'],
                'discount' => round($totals['discount'] + $totals['manual_discount'], 2),
                'tax' => 0,
                'shipping' => $totals['shipping'],
                'total' => $totals['total'],
                'status' => OrderStatusEnum::PENDING->value,
                'address_id' => $this->address($customer, $data)->id,
                'recipient_phone' => $data['mobile'],
                'promo_code_id' => $promoCode?->id,
            ]);

            $promoCode?->increment('times_used');

            foreach ($items as $item) {
                $order->items()->create([
                    'product_id' => $item->product_id,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->product->price,
                    'total' => $item->product->price * $item->quantity,
                ]);
            }

            $order->payment()->create([
                'payment_method' => $data['payment_method'],
                'payment_status' => 'PENDING',
                'amount' => $order->total,
                'currency' => 'SAR',
            ]);

            $this->numberChat($data);

            return $order;
        });

        $order->load(['user', 'items.product', 'address', 'promoCode', 'payment']);
        OrderCreated::dispatch($order);

        return $order;
    }

    /**
     * A chat saved without a number gets it from its order, so both land on the same contact.
     * Inside the order's transaction: a refused order must not leave a mistyped number behind.
     */
    private function numberChat(array $data): void
    {
        if (empty($data['crm_contact_id'])) {
            return;
        }

        rescue(function () use ($data) {
            if ($contact = CrmContact::find($data['crm_contact_id'])) {
                // Resolved here: the contact service itself depends on this class.
                app(CrmContactService::class)->adoptMobile($contact, $data['mobile']);
            }
        });
    }

    private function itemsFrom(array $rows): Collection
    {
        $products = Product::whereIn('id', array_column($rows, 'product_id'))->get()->keyBy('id');

        return collect($rows)
            ->groupBy('product_id')
            ->map(fn (Collection $lines, $productId) => (object) [
                'product' => $products[$productId],
                'product_id' => (int) $productId,
                'quantity' => (int) $lines->sum('quantity'),
            ])
            ->values();
    }

    /** @throws PromoCodeException when there is no such code. */
    private function promoCode(array $data, bool $lock = false): ?PromoCode
    {
        if (empty($data['promo_code'])) {
            return null;
        }

        return PromoCode::where('code', strtoupper(trim($data['promo_code'])))
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->first()
            ?? throw new PromoCodeException(__('website/promo.unknown'));
    }

    private function totals(Collection $items, ?PromoCode $promoCode, array $data): array
    {
        $calculated = $this->calculation->calculate($items, $promoCode);

        $shipping = (float) ($data['shipping'] ?? $calculated['shipping']);
        $manual = (float) ($data['manual_discount'] ?? 0);
        $total = round($calculated['subtotal'] - $calculated['discount'] + $shipping - $manual, 2);

        if ($total < 0) {
            throw ValidationException::withMessages([
                'manual_discount' => 'الخصم الإضافي أكبر من قيمة الطلب.',
            ]);
        }

        return [
            'subtotal' => (float) $calculated['subtotal'],
            'discount' => round((float) $calculated['discount'], 2),
            'manual_discount' => $manual,
            'shipping' => $shipping,
            'default_shipping' => (float) $calculated['shipping'],
            'total' => $total,
        ];
    }

    /** The same kind of account guest checkout makes, so the customer can claim it later. */
    private function createCustomer(array $data): User
    {
        $email = EmailAddress::guestPlaceholder($data['mobile']);

        // An account that later changed its mobile still holds the placeholder for the old one.
        if (User::where('email', $email)->exists()) {
            $email = EmailAddress::guestPlaceholder($data['mobile'].'-'.Str::lower(Str::random(6)));
        }

        return User::create([
            'mobile' => $data['mobile'],
            'name' => $data['name'],
            'email' => $email,
            'password' => Hash::make(Str::random(40)),
        ]);
    }

    private function address(User $customer, array $data): Address
    {
        if (! empty($data['address_id'])) {
            $saved = Address::where('user_id', $customer->id)->find($data['address_id'])
                ?? throw ValidationException::withMessages(['address_id' => 'هذا العنوان لا يخص العميل.']);

            if ($saved->name === $data['name']) {
                return $saved;
            }

            // The courier reads the name off the address. Earlier orders share the saved row,
            // so a different recipient gets a copy rather than a rename.
            $copy = $saved->replicate()->fill(['name' => $data['name']]);
            $copy->save();

            return $copy;
        }

        return Address::create([
            'user_id' => $customer->id,
            'name' => $data['name'],
            'details' => $data['address'],
            'notes' => $data['notes'] ?? null,
        ]);
    }
}
