<?php

use App\Models\Admin;
use App\Models\Box;
use App\Models\Brand;
use App\Models\Collaborator;
use App\Models\CollaboratorCommission;
use App\Models\Order;
use App\Models\OrderBox;
use App\Models\Product;
use App\Models\ProductSupplierPrice;
use App\Models\PromoCode;
use App\Models\Setting;
use App\Models\SkinType;
use App\Models\User;
use App\Services\Admin\Accounting\AccountingSettings;
use App\Services\Admin\Accounting\SalesProfitService;
use Database\Seeders\GiftBoxSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 1)->setTime(10, 0));
    $this->brand = Brand::factory()->create(['logo' => 'brands/test.png']);
    $this->cleanser = Product::factory()->create(['brand_id' => $this->brand->id, 'price' => 600]);
    $this->cream = Product::factory()->create(['brand_id' => $this->brand->id, 'price' => 400]);
});

function giftBox(array $attributes = [], ?array $products = null): Box
{
    $box = Box::create($attributes + [
        'name_ar' => 'بوكس', 'name_en' => 'Box', 'slug' => 'box-'.uniqid(),
        'brand_id' => test()->brand->id, 'is_active' => true,
    ]);

    foreach ($products ?? [test()->cleanser, test()->cream] as $product) {
        $box->items()->create(['product_id' => $product->id, 'quantity' => 1]);
    }

    return $box;
}

function card(Box $box, array $extra = []): array
{
    return $extra + [
        'boxId' => $box->id, 'cardFrom' => 'Omar', 'cardTo' => 'Mama',
        'cardMessage' => 'Happy birthday', 'neededBy' => '2026-12-20',
    ];
}

function guestGift(array $boxes, array $extra = []): array
{
    return $extra + [
        'customerName' => 'Omar', 'customerMobile' => '01012345678',
        'customerAddress' => 'Street 9, Maadi', 'paymentType' => 'CASH_ON_DELIVERY', 'boxes' => $boxes,
    ];
}

function prepay(?string $details = 'InstaPay: shop@instapay'): void
{
    Setting::firstOrCreate([])->update(['gift_prepay_details' => $details]);
}

// ---- Price --------------------------------------------------------------------------------------------

test('a box costs its products plus the global packaging price, or its own', function () {
    $box = giftBox();
    $own = giftBox(['packaging_price' => 60]);

    getJson('/api/boxes')->assertOk()
        ->assertJsonPath('data.0.productsTotal', 1000)
        ->assertJsonPath('data.0.packagingPrice', 140)
        ->assertJsonPath('data.0.price', 1140)
        ->assertJsonPath('data.1.price', 1060);

    $this->cream->update(['price' => 500]);

    getJson("/api/boxes/{$box->slug}")->assertOk()->assertJsonPath('data.price', 1240);
});

test('the public box never carries costs', function () {
    $box = giftBox();
    ProductSupplierPrice::factory()->create(['product_id' => $this->cream->id, 'price' => 123]);

    $body = getJson("/api/boxes/{$box->slug}")->assertOk()->getContent();

    expect($body)->not->toContain('packaging_cost')->not->toContain('packagingCost')->not->toContain('supplier');
});

test('inactive boxes are not public and a sold out product makes a box unavailable', function () {
    giftBox(['is_active' => false]);
    $box = giftBox();
    $this->cream->update(['is_available' => false]);

    getJson('/api/boxes')->assertJsonCount(1, 'data')->assertJsonPath('data.0.available', false);
    postJson('/api/orders/guest', guestGift([card($box)]))->assertStatus(422)->assertJsonValidationErrorFor('boxes.0.boxId');

    expect(Order::count())->toBe(0)->and(User::where('mobile', '01012345678')->exists())->toBeFalse();
});

// ---- Orders -------------------------------------------------------------------------------------------

test('an order with one box writes linked items and counts the money once', function () {
    $box = giftBox();

    postJson('/api/orders/guest', guestGift([card($box)]))->assertCreated()
        ->assertJsonPath('order.total', 1190)      // 1000 products + 50 shipping + 140 packaging
        ->assertJsonPath('order.subtotal', 1000)
        ->assertJsonPath('order.packaging', 140)
        ->assertJsonPath('order.boxes.0.cardMessage', 'Happy birthday')
        ->assertJsonCount(2, 'order.items');

    $order = Order::with('items', 'boxes', 'payment')->first();
    expect($order->items->pluck('order_box_id')->unique()->all())->toBe([$order->boxes->first()->id])
        ->and((float) $order->items->sum('total') + 140 + $order->shipping - $order->discount)->toBe((float) $order->total)
        ->and((float) $order->payment->amount)->toBe(1190.0)
        ->and($order->boxes->first()->packaging_cost)->toBe(100.0);
});

test('two boxes are two slips, and packaging does not reach the free shipping threshold', function () {
    $one = giftBox();
    $two = giftBox();
    $this->cream->update(['price' => 399]); // products 1998, with packaging 2278

    postJson('/api/orders/guest', guestGift([card($one), card($two, ['cardTo' => 'Sara'])]))->assertCreated()
        ->assertJsonPath('order.shipping', 50)
        ->assertJsonPath('order.total', 2328)
        ->assertJsonCount(2, 'order.boxes')
        ->assertJsonCount(4, 'order.items');

    expect(OrderBox::pluck('card_to')->all())->toBe(['Mama', 'Sara']);
});

test('a box and a loose product make one total', function () {
    $box = giftBox();
    $extra = Product::factory()->create(['price' => 100]);

    postJson('/api/orders/guest', guestGift([card($box)], ['items' => [['product_id' => $extra->id, 'quantity' => 2]]]))
        ->assertCreated()
        ->assertJsonPath('order.subtotal', 1200)
        ->assertJsonPath('order.total', 1390);

    expect(Order::first()->items()->whereNull('order_box_id')->count())->toBe(1);
});

test('later price changes, edits and deletion leave an old order as it was', function () {
    $box = giftBox();
    postJson('/api/orders/guest', guestGift([card($box)]))->assertCreated();

    $this->cream->update(['price' => 999]);
    $box->update(['name_ar' => 'اسم جديد', 'packaging_price' => 5]);
    $box->items()->delete();
    $box->delete();

    $order = Order::with('items', 'boxes')->first();
    expect((float) $order->total)->toBe(1190.0)
        ->and($order->items)->toHaveCount(2)
        ->and((float) $order->items->sum('total'))->toBe(1000.0)
        ->and($order->boxes->first()->box_name)->toBe('بوكس')
        ->and($order->boxes->first()->box_id)->toBeNull()
        ->and($order->boxes->first()->packaging_price)->toBe(140.0);
});

test('packaging is left out of coupon discounts and collaborator commission', function () {
    $box = giftBox();
    $collaborator = Collaborator::factory()->create(['status' => 'ACTIVE', 'commission_rate' => 10]);
    PromoCode::create(['code' => 'SARA10', 'discount' => 10, 'is_percent' => true, 'active' => true, 'times_used' => 0, 'collaborator_id' => $collaborator->id]);

    postJson('/api/orders/guest/quote', ['promoCode' => 'SARA10', 'boxes' => [card($box)]])
        ->assertOk()->assertJson(['discount' => 100, 'packaging' => 140, 'total' => 1090]);

    postJson('/api/orders/guest', guestGift([card($box)], ['promoCode' => 'SARA10']))->assertCreated()
        ->assertJsonPath('order.total', 1090);

    expect((float) CollaboratorCommission::first()->commission_base)->toBe(900.0);
});

// ---- Rejections ---------------------------------------------------------------------------------------

test('bad box requests are refused', function (array $change, string $field) {
    prepay();
    $box = giftBox();

    postJson('/api/orders/guest', guestGift([card($box, $change)]))->assertStatus(422)->assertJsonValidationErrorFor($field);

    expect(Order::count())->toBe(0);
})->with([
    'date too early' => [['neededBy' => '2026-12-10'], 'boxes.0.neededBy'],
    'message too long' => [['cardMessage' => str_repeat('م', 151)], 'boxes.0.cardMessage'],
    'anonymous gift' => [['cardFrom' => '  '], 'boxes.0.cardFrom'],
    'name too long' => [['cardTo' => str_repeat('a', 41)], 'boxes.0.cardTo'],
    'tampered price' => [['price' => 1], 'boxes.0.price'],
    'tampered packaging' => [['packagingPrice' => 0], 'boxes.0.packagingPrice'],
    'no recipient phone' => [['shipsToRecipient' => true], 'boxes.0.recipientPhone'],
    'cash on her doorstep' => [['shipsToRecipient' => true, 'recipientPhone' => '01098765432'], 'paymentType'],
]);

test('the earliest date is counted in Cairo', function () {
    // 23:30 UTC on 1 Dec is already 2 Dec in Cairo.
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-01 23:30', 'UTC'));
    $box = giftBox();

    postJson('/api/orders/guest', guestGift([card($box, ['neededBy' => '2026-12-11'])]))->assertStatus(422);
    postJson('/api/orders/guest', guestGift([card($box, ['neededBy' => '2026-12-12'])]))->assertCreated();
});

test('sending to their address needs transfer details, is prepaid and keeps the buyer as the contact', function () {
    $box = giftBox();
    $toHer = card($box, ['shipsToRecipient' => true, 'recipientPhone' => '01098765432']);

    postJson('/api/orders/guest', guestGift([$toHer], ['paymentType' => 'ONLINE']))
        ->assertStatus(422)->assertJsonValidationErrorFor('boxes.0.shipsToRecipient');

    prepay();
    postJson('/api/orders/guest', guestGift([$toHer], ['paymentType' => 'ONLINE']))->assertCreated();

    $order = Order::with('payment', 'boxes')->first();
    expect($order->recipient_phone)->toBe('01012345678')
        ->and($order->boxes->first()->recipient_phone)->toBe('01098765432')
        ->and($order->payment->payment_status)->toBe('PENDING');

    $shipping = app(\App\Services\Admin\ShippingService::class)->defaults($order);
    expect($shipping['phone'])->toBe('01098765432')->and($shipping['recipient_name'])->toBe('Mama')->and($shipping['cod_amount'])->toBe(0);

    Sanctum::actingAs(Admin::factory()->create(), ['*']);
    postJson("/api/admin/orders/{$order->id}/confirm-payment")->assertOk()->assertJsonPath('data.payment.payment_status', 'PAID');
    postJson("/api/admin/orders/{$order->id}/confirm-payment")->assertStatus(422);
});

test('two boxes cannot go to different addresses', function () {
    prepay();
    $box = giftBox();

    postJson('/api/orders/guest', guestGift([card($box), card($box, ['shipsToRecipient' => true, 'recipientPhone' => '01098765432'])], ['paymentType' => 'ONLINE']))
        ->assertStatus(422)->assertJsonValidationErrorFor('boxes');
});

test('an order without a box is charged as before', function () {
    postJson('/api/orders/guest', [
        'customerName' => 'Omar', 'customerMobile' => '01012345678', 'customerAddress' => 'Maadi',
        'paymentType' => 'CASH_ON_DELIVERY', 'items' => [['product_id' => $this->cleanser->id, 'quantity' => 2]],
    ])->assertCreated()
        ->assertJsonPath('order.total', 1250)
        ->assertJsonPath('order.packaging', 0)
        ->assertJsonPath('order.boxes', []);

    expect(OrderBox::count())->toBe(0);
});

// ---- Cart ---------------------------------------------------------------------------------------------

test('a signed-in shopper keeps a box in the cart, edits the card and orders it', function () {
    Sanctum::actingAs($user = User::factory()->create(), ['*']);
    $box = giftBox();

    postJson('/api/cart/boxes', card($box, ['neededBy' => '2026-12-05']))->assertStatus(422)->assertJsonValidationErrorFor('neededBy');

    $id = postJson('/api/cart/boxes', card($box))->assertSuccessful()
        ->assertJsonPath('data.subtotal', 1000)->assertJsonPath('data.packaging', 140)->assertJsonPath('data.finalPrice', 1140)
        ->assertJsonPath('data.totalItems', 1)->json('data.boxes.0.id');

    putJson("/api/cart/boxes/$id", ['cardMessage' => 'New words'])->assertOk()->assertJsonPath('data.boxes.0.cardMessage', 'New words');

    postJson('/api/orders', ['customerName' => 'Omar', 'customerMobile' => '01012345678', 'customerAddress' => 'Maadi', 'paymentType' => 'CASH_ON_DELIVERY'])
        ->assertSuccessful()->assertJsonPath('data.total', 1190)->assertJsonPath('data.boxes.0.cardMessage', 'New words');

    getJson('/api/cart')->assertJsonCount(0, 'data.boxes');
});

test('the mobile app neither sees nor charges the boxes in the cart', function () {
    Sanctum::actingAs(User::factory()->create(), ['*']);
    postJson('/api/cart/boxes', card(giftBox()))->assertSuccessful();
    $extra = Product::factory()->create(['price' => 100]);
    postJson('/api/app/cart/items', ['productId' => $extra->id, 'quantity' => 1])->assertSuccessful();

    getJson('/api/app/cart')->assertOk()->assertJsonMissingPath('data.boxes')->assertJsonPath('data.subtotal', 100);
    postJson('/api/app/orders', ['customerName' => 'Omar', 'customerMobile' => '01012345678', 'customerAddress' => 'Maadi', 'paymentType' => 'CASH_ON_DELIVERY'])
        ->assertSuccessful()->assertJsonPath('data.total', 150);

    getJson('/api/cart')->assertJsonCount(1, 'data.boxes');
});

test('another shopper cannot touch a cart box', function () {
    Sanctum::actingAs(User::factory()->create(), ['*']);
    $id = postJson('/api/cart/boxes', card(giftBox()))->json('data.boxes.0.id');

    Sanctum::actingAs(User::factory()->create(), ['*']);
    putJson("/api/cart/boxes/$id", ['cardMessage' => 'x'])->assertNotFound();
    deleteJson("/api/cart/boxes/$id")->assertOk();

    expect(\App\Models\CartBox::count())->toBe(1);
});

// ---- Accounting ---------------------------------------------------------------------------------------

test('a completed gift order books the packaging price as income and its cost as an expense, once', function () {
    app(AccountingSettings::class)->set(AccountingSettings::SALES_POSTING_FROM, '2026-12-01');
    postJson('/api/orders/guest', guestGift([card(giftBox())]))->assertCreated();
    $order = Order::first();

    $balance = fn (string $key) => \App\Models\JournalEntry::with('lines')->get()->flatMap->lines
        ->where('account_id', \App\Models\Account::forKey($key)->id)->sum(fn ($l) => $l->debit - $l->credit);

    $order->update(['status' => 'COMPLETED']);
    expect($balance('SALES_REVENUE'))->toBe(-114000)->and($balance('PACKAGING'))->toBe(10000);

    $profit = app(SalesProfitService::class)->summary('2026-12-01', '2026-12-31');
    expect($profit['packaging_cost'])->toBe(10000)->and($profit['profit'])->toBe($profit['net_revenue'] - 10000);

    $order->update(['status' => 'REFUNDED']);
    expect($balance('PACKAGING'))->toBe(0)->and($balance('SALES_REVENUE'))->toBe(0);
});

// ---- Admin --------------------------------------------------------------------------------------------

test('the admin creates, edits, orders and deletes boxes', function () {
    Sanctum::actingAs(Admin::factory()->create(), ['*']);
    ProductSupplierPrice::factory()->create(['product_id' => $this->cream->id, 'price' => 300]);
    ProductSupplierPrice::factory()->create(['product_id' => $this->cream->id, 'price' => 250]);

    getJson("/api/admin/boxes/products?brand_id={$this->brand->id}")->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonFragment(['supplier_cost' => 250])->assertJsonFragment(['supplier_cost' => null])
        ->assertJsonPath('meta.packaging_cost', 100);

    $payload = ['name_ar' => 'بوكس', 'name_en' => 'Dry skin box', 'brand_id' => $this->brand->id,
        'items' => [['product_id' => $this->cream->id]]];

    $id = postJson('/api/admin/boxes', $payload)->assertCreated()
        ->assertJsonPath('data.slug', 'dry-skin-box')->assertJsonPath('data.is_active', false)->json('data.id');

    $foreign = Product::factory()->create();
    putJson("/api/admin/boxes/$id", ['items' => [['product_id' => $foreign->id]]])->assertStatus(422)->assertJsonValidationErrorFor('items');
    putJson("/api/admin/boxes/$id", ['is_active' => true])->assertOk()->assertJsonPath('data.is_active', true)->assertJsonCount(1, 'data.items');

    $second = giftBox();
    putJson('/api/admin/boxes/order', ['ids' => [$second->id, $id]])->assertNoContent();
    getJson('/api/admin/boxes')->assertJsonPath('data.0.id', $second->id);

    deleteJson("/api/admin/boxes/$id")->assertNoContent();
    expect(Box::count())->toBe(1);
});

test('gift orders can be listed by nearest date', function () {
    $box = giftBox();
    postJson('/api/orders/guest', guestGift([card($box, ['neededBy' => '2026-12-28'])]))->assertCreated();
    postJson('/api/orders/guest', guestGift([card($box, ['neededBy' => '2026-12-15'])]))->assertCreated();
    Order::factory()->create();

    Sanctum::actingAs(Admin::factory()->create(), ['*']);
    getJson('/api/admin/orders?gift=1')->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.gift.needed_by', '2026-12-15');
});

test('the four gift settings are saved and the cost stays private', function () {
    Sanctum::actingAs(Admin::factory()->create(), ['*']);
    putJson('/api/admin/settings', ['gift_packaging_price' => 160, 'gift_packaging_cost' => 90, 'gift_min_lead_days' => 7, 'gift_prepay_details' => 'x'])
        ->assertOk()->assertJsonPath('data.gift_min_lead_days', 7);

    expect(getJson('/api/settings')->getContent())->not->toContain('gift_packaging_cost');
});

// ---- Seeder -------------------------------------------------------------------------------------------

test('the seeder creates inactive boxes once and skips what it cannot match', function () {
    $brand = Brand::factory()->create(['name_en' => 'CeraVe']);
    foreach (['CeraVe Foaming Cleanser for Normal to Oily Skin 236ml', 'CeraVe Oil Control Moisturising Gel-Cream 52ml', 'CeraVe Facial Moisturising Lotion AM SPF 25 52ml'] as $name) {
        Product::factory()->create(['brand_id' => $brand->id, 'name_en' => $name]);
    }
    SkinType::factory()->create(['name_en' => 'Oily Skin']);
    $products = Product::count();

    $report = implode("\n", (new GiftBoxSeeder)->seed());
    (new GiftBoxSeeder)->seed();

    expect(Box::count())->toBe(1)
        ->and(Box::first()->is_active)->toBeFalse()
        ->and(Box::first()->items)->toHaveCount(3)
        ->and(Product::count())->toBe($products)
        ->and($report)->toContain('created cerave-oily-skin')->toContain('SKIPPED cerave-dry-skin');
});

test('before the migration runs, ordering, the cart and the admin list behave as before', function () {
    \Illuminate\Support\Facades\Schema::drop('cart_boxes');
    \Illuminate\Support\Facades\Schema::drop('order_boxes');
    \App\Support\GiftBoxes::forgetReady();
    app(AccountingSettings::class)->set(AccountingSettings::SALES_POSTING_FROM, '2026-12-01');

    try {
        Sanctum::actingAs(User::factory()->create(), ['*']);
        postJson('/api/cart/items', ['productId' => $this->cleanser->id, 'quantity' => 1])->assertSuccessful();
        getJson('/api/cart')->assertOk()->assertJsonPath('data.finalPrice', 600)->assertJsonPath('data.boxes', []);
        postJson('/api/orders', ['customerName' => 'Omar', 'customerMobile' => '01012345678', 'customerAddress' => 'Maadi', 'paymentType' => 'CASH_ON_DELIVERY'])
            ->assertSuccessful()->assertJsonPath('data.total', 650);
        getJson('/api/boxes')->assertOk()->assertJsonCount(0, 'data');

        Sanctum::actingAs(Admin::factory()->create(), ['*']);
        Order::first()->update(['status' => 'COMPLETED']);
        getJson('/api/admin/orders?gift=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.gift', null);
    } finally {
        \App\Support\GiftBoxes::forgetReady();
    }
});

it('gives each public box its brand logo', function () {
    Box::query()->update(['is_active' => true]);

    foreach (\Pest\Laravel\getJson('/api/boxes')->assertOk()->json('data') as $box) {
        expect($box['brand']['logo'])->toEndWith('storage/brands/test.png');
    }
});

it('never shows the wrapping fee on its own line in the order email', function () {
    $order = \App\Models\Order::factory()->create(['subtotal' => 1000, 'shipping' => 50, 'total' => 1190]);
    $order->boxes()->create([
        'box_name' => 'Box', 'packaging_price' => 140, 'packaging_cost' => 100,
        'card_from' => 'a', 'card_to' => 'b', 'card_message' => 'c', 'needed_by' => now()->addDays(20),
    ]);

    $html = view('emails.orders._summary', ['order' => $order->fresh(), 'paymentLabel' => null])->render();

    expect($html)->toContain('1,140.00')->not->toContain('تغليف');
});
