<?php

use App\Models\Address;
use App\Models\Admin;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Shipping\Contracts\ShippingProvider;
use App\Services\Shipping\Data\BookedShipment;
use App\Services\Shipping\Data\RateQuote;
use App\Services\Shipping\Data\ShipmentData;
use App\Services\Shipping\Data\TrackingResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'scout.driver' => 'null',
        'shipping.aramex.base_url' => 'https://aramex.test/ShippingAPI.V2',
        'shipping.aramex.username' => 'user@example.com',
        'shipping.aramex.password' => 'secret',
        'shipping.aramex.account_number' => '1000',
        'shipping.aramex.account_pin' => '2000',
        'shipping.shipper' => [
            'name' => 'Store', 'company' => 'Safsafah', 'phone' => '01000000000',
            'email' => 'store@example.com', 'address' => '1 Warehouse St', 'city' => 'Cairo',
        ],
    ]);
    Http::preventStrayRequests();
});

function asAdmin(): void
{
    Sanctum::actingAs(Admin::factory()->create(), ['*']);
}

function codOrder(array $attributes = [], string $method = 'CASH_ON_DELIVERY'): Order
{
    $user = User::factory()->create(['mobile' => '01111111111']);
    $order = Order::factory()->create($attributes + [
        'user_id' => $user->id,
        'address_id' => Address::factory()->create(['user_id' => $user->id, 'name' => 'Mona', 'details' => '5 Makram Ebeid, Nasr City']),
        'recipient_phone' => '01222222222',
        'total' => 450,
    ]);
    OrderItem::create(['order_id' => $order->id, 'product_id' => Product::factory()->create()->id, 'quantity' => 3, 'unit_price' => 150, 'total' => 450]);
    Payment::create(['order_id' => $order->id, 'payment_method' => $method, 'payment_status' => 'PENDING', 'amount' => 450, 'currency' => 'EGP']);

    return $order;
}

function parcel(array $overrides = []): array
{
    return $overrides + [
        'recipient_name' => 'Mona', 'phone' => '01222222222', 'address' => '5 Makram Ebeid, Nasr City',
        'city' => 'Cairo', 'weight' => 0.9, 'pieces' => 1, 'cod_amount' => 450, 'provider' => 'aramex',
    ];
}

function fakeAramex(array $overrides = []): void
{
    Http::fake($overrides + [
        '*CalculateRate' => Http::response(['HasErrors' => false, 'TotalAmount' => ['CurrencyCode' => 'EGP', 'Value' => 62.5]]),
        '*CreateShipments' => Http::response(['HasErrors' => false, 'Shipments' => [
            ['ID' => '44000000001', 'HasErrors' => false, 'ShipmentLabel' => ['LabelURL' => 'https://aramex.test/label.pdf']],
        ]]),
        '*TrackShipments' => Http::response(['HasErrors' => false, 'TrackingResults' => [['Key' => '44000000001', 'Value' => [
            ['UpdateCode' => 'SH014', 'UpdateDescription' => 'Record created', 'UpdateLocation' => 'Cairo', 'UpdateDateTime' => '/Date(1797000000000+0200)/'],
            ['UpdateCode' => 'SH003', 'UpdateDescription' => 'Out for delivery', 'UpdateLocation' => 'Cairo', 'UpdateDateTime' => '/Date(1797100000000+0200)/'],
        ]]]]),
    ]);
}

// ─── Admin ───────────────────────────────────────────────────────────────────

test('the shipping form starts from the order: checkout phone, cash to collect and weight by item count', function () {
    asAdmin();
    $order = codOrder();

    $this->getJson("/api/admin/orders/{$order->id}/shipment")->assertOk()
        ->assertJsonPath('data', null)
        ->assertJsonPath('defaults.phone', '01222222222')
        ->assertJsonPath('defaults.recipient_name', 'Mona')
        ->assertJsonPath('defaults.cod_amount', 450)
        ->assertJsonPath('defaults.weight', 0.9);
});

test('nothing is collected at the door for an order not paid in cash', function () {
    asAdmin();
    $order = codOrder(method: 'ONLINE');

    $this->getJson("/api/admin/orders/{$order->id}/shipment")->assertJsonPath('defaults.cod_amount', 0);
});

test('a quote shows the carrier price', function () {
    asAdmin();
    fakeAramex();

    $this->postJson('/api/admin/orders/'.codOrder()->id.'/shipping-quotes', parcel())->assertOk()
        ->assertJsonPath('data.0.provider', 'aramex')
        ->assertJsonPath('data.0.amount', 62.5)
        ->assertJsonPath('data.0.cheapest', false);
});

test('a second carrier plugs in through config and the cheaper one is marked', function () {
    asAdmin();
    fakeAramex();
    config(['shipping.providers.cheapo' => CheapoProvider::class]);

    $this->postJson('/api/admin/orders/'.codOrder()->id.'/shipping-quotes', parcel())->assertOk()
        ->assertJsonPath('data.0.cheapest', false)
        ->assertJsonPath('data.1.provider', 'cheapo')
        ->assertJsonPath('data.1.cheapest', true);
});

test('a quote explains missing account details instead of calling the carrier', function () {
    asAdmin();
    config(['shipping.aramex.username' => null]);
    Http::fake();

    $this->postJson('/api/admin/orders/'.codOrder()->id.'/shipping-quotes', parcel())->assertOk()
        ->assertJsonPath('data.0.configured', false)
        ->assertJsonPath('data.0.amount', null);
    Http::assertNothingSent();
});

test('booking stores the tracking number, the label and the price', function () {
    asAdmin();
    fakeAramex();
    $order = codOrder();

    $this->postJson("/api/admin/orders/{$order->id}/shipment", parcel())->assertCreated()
        ->assertJsonPath('data.status', 'CREATED')
        ->assertJsonPath('data.tracking_number', '44000000001')
        ->assertJsonPath('data.label_url', 'https://aramex.test/label.pdf')
        ->assertJsonPath('data.cost', 62.5);

    Http::assertSent(function ($request) {
        if (! str_ends_with($request->url(), 'CreateShipments')) {
            return false;
        }
        $shipment = $request['Shipments'][0];

        return $shipment['Consignee']['Contact']['PhoneNumber1'] === '01222222222'
            && $shipment['Details']['Services'] === 'CODS'
            && $shipment['Details']['CashOnDeliveryAmount'] == ['CurrencyCode' => 'EGP', 'Value' => 450]
            // Aramex rejects the request when these keys are absent, even though they may be null.
            && array_key_exists('Dimensions', $shipment['Details'])
            && array_key_exists('ChargeableWeight', $shipment['Details'])
            // WCF only reads dates whose slashes are escaped.
            && str_contains($request->body(), '"ShippingDateTime":"\/Date(');
    });
});

test('an order cannot be booked twice', function () {
    asAdmin();
    fakeAramex();
    $order = codOrder();

    $this->postJson("/api/admin/orders/{$order->id}/shipment", parcel())->assertCreated();
    $this->postJson("/api/admin/orders/{$order->id}/shipment", parcel())->assertUnprocessable();

    expect(Shipment::count())->toBe(1);
    expect(Http::recorded(fn ($request) => str_ends_with($request->url(), 'CreateShipments')))->toHaveCount(1);
});

test('a refused booking shows the carrier reason and leaves the order free to retry', function () {
    asAdmin();
    fakeAramex(['*CreateShipments' => Http::response(['HasErrors' => true, 'Notifications' => [], 'Shipments' => [
        ['ID' => null, 'HasErrors' => true, 'Notifications' => [['Code' => 'REQ46', 'Message' => 'Invalid city']]],
    ]])]);
    $order = codOrder();

    $this->postJson("/api/admin/orders/{$order->id}/shipment", parcel())->assertUnprocessable()
        ->assertJsonPath('message', 'Aramex: REQ46 Invalid city');

    expect(Shipment::count())->toBe(0);
});

test('a booking with no clear answer is kept as unknown so it is not sent twice', function () {
    asAdmin();
    fakeAramex(['*CreateShipments' => fn () => throw new ConnectionException('cURL error 28: Operation timed out')]);
    $order = codOrder();

    $this->postJson("/api/admin/orders/{$order->id}/shipment", parcel())->assertUnprocessable();
    expect($order->shipment()->first()->status->value)->toBe('UNKNOWN');

    $this->postJson("/api/admin/orders/{$order->id}/shipment", parcel())->assertUnprocessable();
    $this->deleteJson("/api/admin/orders/{$order->id}/shipment")->assertOk();
    expect(Shipment::count())->toBe(0);
});

test('closed orders cannot be shipped', function (string $status) {
    asAdmin();
    Http::fake();
    $order = codOrder(['status' => $status]);

    $this->postJson("/api/admin/orders/{$order->id}/shipment", parcel())->assertUnprocessable();
    expect(Shipment::count())->toBe(0);
})->with(['CANCELED', 'COMPLETED', 'ON_HOLD', 'REFUNDED', 'FAILED']);

test('booking validates the parcel', function () {
    asAdmin();

    $this->postJson('/api/admin/orders/'.codOrder()->id.'/shipment', ['provider' => 'nobody', 'weight' => 0])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['provider', 'recipient_name', 'phone', 'address', 'city', 'weight', 'pieces', 'cod_amount']);
});

test('shipping endpoints are admin only', function () {
    $order = codOrder();
    $this->postJson("/api/admin/orders/{$order->id}/shipment", parcel())->assertUnauthorized();

    Sanctum::actingAs($order->user, ['*']);
    $this->postJson("/api/admin/orders/{$order->id}/shipment", parcel())->assertForbidden();
});

// ─── Customer tracking ───────────────────────────────────────────────────────

function bookedShipment(Order $order): Shipment
{
    return Shipment::create([
        'order_id' => $order->id, 'provider' => 'aramex', 'status' => 'CREATED', 'tracking_number' => '44000000001',
        'cost' => 62.5, 'label_url' => 'https://aramex.test/label.pdf', 'weight' => 1, 'city' => 'Cairo', 'address' => 'x', 'phone' => '0100',
    ]);
}

test('a customer sees the progress of their parcel, newest first, without shop-only details', function () {
    fakeAramex();
    $order = codOrder();
    bookedShipment($order);
    Sanctum::actingAs($order->user, ['*']);

    $this->getJson("/api/orders/{$order->id}/tracking")->assertOk()
        ->assertJsonPath('data.status', 'OUT_FOR_DELIVERY')
        ->assertJsonPath('data.trackingNumber', '44000000001')
        ->assertJsonPath('data.events.0.description', 'Out for delivery')
        ->assertJsonPath('stale', false)
        ->assertJsonMissingPath('data.cost')
        ->assertJsonMissingPath('data.label_url');

    // A second look within the cache window does not ask Aramex again.
    $this->getJson("/api/orders/{$order->id}/tracking")->assertOk();
    Http::assertSentCount(1);

    $this->getJson("/api/orders/{$order->id}")->assertJsonPath('data.hasTracking', true);
});

test('tracking still answers when the carrier is down', function () {
    Http::fake(['*' => Http::response('oops', 500)]);
    $order = codOrder();
    bookedShipment($order);
    Sanctum::actingAs($order->user, ['*']);

    $this->getJson("/api/orders/{$order->id}/tracking")->assertOk()
        ->assertJsonPath('data.status', 'CREATED')
        ->assertJsonPath('stale', true);
});

test('an unshipped order has no tracking, and another customer cannot look', function () {
    $order = codOrder();
    Sanctum::actingAs($order->user, ['*']);
    $this->getJson("/api/orders/{$order->id}/tracking")->assertOk()->assertJsonPath('data', null);

    Sanctum::actingAs(User::factory()->create(), ['*']);
    $this->getJson("/api/orders/{$order->id}/tracking")->assertNotFound();
});

test('a customer cannot cancel an order already booked with a courier', function () {
    $order = codOrder();
    bookedShipment($order);
    Sanctum::actingAs($order->user, ['*']);

    $this->postJson("/api/orders/{$order->id}/cancel")->assertUnprocessable();
    expect($order->fresh()->status)->toBe('PENDING');
});

test('checkout keeps the mobile the courier should call', function () {
    $product = Product::factory()->create();

    $this->postJson('/api/orders/guest', [
        'customerName' => 'Guest', 'customerMobile' => '01555555555', 'customerAddress' => '9 Test St',
        'paymentType' => 'CASH_ON_DELIVERY', 'items' => [['product_id' => $product->id, 'quantity' => 1]],
    ])->assertCreated();

    expect(Order::latest('id')->first()->recipient_phone)->toBe('01555555555');
});

class CheapoProvider implements ShippingProvider
{
    public function key(): string { return 'cheapo'; }
    public function name(): string { return 'Cheapo'; }
    public function isConfigured(): bool { return true; }
    public function cities(string $search = ''): array { return []; }
    public function rate(ShipmentData $data): RateQuote { return new RateQuote(40.0, 'EGP'); }
    public function createShipment(ShipmentData $data): BookedShipment { return new BookedShipment('C1'); }
    public function track(string $trackingNumber): TrackingResult { return new TrackingResult(null); }
    public function trackingUrl(string $trackingNumber): ?string { return null; }
}
