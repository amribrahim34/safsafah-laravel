<?php

namespace App\Services\Website\Orders;

use App\Enums\OrderStatusEnum;
use App\Events\OrderCreated;
use App\Exceptions\PromoCodeException;
use App\Models\Address;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\PromoCode;
use App\Models\User;
use App\Services\Website\Boxes\GiftOrder;
use App\Support\EmailAddress;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class GuestOrderService
{
    public function __construct(private OrderCalculationService $calculationService)
    {
    }

    /**
     * What a guest would pay with this promo code, computed exactly as create() charges it.
     *
     * @return array{subtotal: float, discount: float, tax: int, shipping: int, total: float, packaging: float}
     */
    public function quote(array $data): array
    {
        $gift = GiftOrder::from($data['boxes'] ?? []);
        $totals = $this->calculationService->calculate(
            $this->itemsFrom($data['items'] ?? [])->concat($gift->lines()),
            $this->findPromoCode($data['promoCode']),
        );
        $totals['total'] += $gift->packagingTotal();

        return [...$totals, 'packaging' => $gift->packagingTotal()];
    }

    private function itemsFrom(array $rows): Collection
    {
        $products = Product::whereIn('id', array_column($rows, 'product_id'))->get()->keyBy('id');

        return collect($rows)->map(fn ($row) => (object) [
            'product'    => $products[$row['product_id']],
            'quantity'   => $row['quantity'],
            'product_id' => $row['product_id'],
        ]);
    }

    /** @throws PromoCodeException when there is no such code. */
    private function findPromoCode(string $code, bool $lock = false): PromoCode
    {
        return PromoCode::where('code', strtoupper(trim($code)))
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->first()
            ?? throw new PromoCodeException(__('website/promo.unknown'));
    }

    public function create(array $data): array
    {
        $order = null;
        // A box or code that cannot be used must stop the order before an account is created for it.
        GiftOrder::from($data['boxes'] ?? [])->assertPaymentAllowed($data['paymentType']);
        if (! empty($data['promoCode'])) {
            $this->quote($data);
        }
        $user = User::firstOrCreate(
                ['mobile' => $data['customerMobile']],
                [
                    'name'     => $data['customerName'],
                    // Placeholder only: EmailAddress::isDeliverable() rejects it, so nothing is ever mailed there.
                    'email'    => EmailAddress::guestPlaceholder($data['customerMobile']),
                    // Random and never shown to anyone: the guest signs in with the token returned below,
                    // and can set a real password through password reset. A shared default let anyone
                    // sign in as any guest customer with just their mobile number.
                    'password' => Hash::make(Str::random(40)),
                ]
        );
        DB::transaction(function () use ($data , &$order , &$user) {
            // 2. Load products and build items collection for calculation
            $items = $this->itemsFrom($data['items'] ?? []);
            $gift = GiftOrder::from($data['boxes'] ?? [], lock: true);
            $lines = $items->toBase()->concat($gift->lines());

            // 3. Calculate totals. The code is locked so two orders cannot both take its last use.
            $promoCode = empty($data['promoCode']) ? null : $this->findPromoCode($data['promoCode'], lock: true);
            $totals = $this->calculationService->calculate($lines, $promoCode);
            $totals['total'] += $gift->packagingTotal();

            // 4. Create address
            $address = Address::create([
                'user_id'   => $user->id,
                'name'      => $data['customerName'],
                'details'   => $data['customerAddress'],
                'latitude'  => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'notes'     => $data['deliveryNotes'] ?? null,
            ]);

            // 5. Create order
            $order = Order::create([
                'user_id'   => $user->id,
                'subtotal'  => $totals['subtotal'],
                'discount'  => $totals['discount'],
                'tax'       => $totals['tax'],
                'shipping'  => $totals['shipping'],
                'total'     => $totals['total'],
                'status'    => OrderStatusEnum::PENDING->value,
                'address_id' => $address->id,
                'recipient_phone' => $data['customerMobile'],
                'promo_code_id' => $promoCode?->id,
            ]);

            $promoCode?->increment('times_used');

            // 6. Create order items
            foreach ($items as $item) {
                OrderItem::create([
                    'order_id'   => $order->id,
                    'product_id' => $item->product_id,
                    'quantity'   => $item->quantity,
                    'unit_price' => $item->product->price,
                    'total'      => $item->product->price * $item->quantity,
                ]);
            }

            $gift->writeTo($order);

            // 7. Create payment record
            Payment::create([
                'order_id'       => $order->id,
                'payment_method' => $data['paymentType'],
                'payment_status' => 'PENDING',
                'amount'         => $order->total,
                'currency'       => 'SAR',
            ]);

            $order = $order->load(['items.product.media', 'address', 'payment', ...Order::boxRelations()]);
        });
        OrderCreated::dispatch($order);

        // Typing a mobile number proves nothing, so only the account this order just created is
        // signed in. An existing customer gets their order placed and nothing about their account.
        $isNew = $user->wasRecentlyCreated;

        return [
            'user' => $isNew ? $user : null,
            'order' => $order,
            'token' => $isNew ? $user->createToken('guest_token')->plainTextToken : null,
        ];
    }
}
