<?php

use App\Models\Admin;
use App\Models\InventoryBalance;
use App\Models\InventoryMovement;
use App\Models\JournalEntry;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\PurchaseLine;
use App\Models\Supplier;
use App\Services\Admin\Accounting\AccountingSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 15)->setTime(12, 0));
    Sanctum::actingAs(Admin::factory()->create(['can_access_accounting' => true]), ['*']);
    app(AccountingSettings::class)->set(AccountingSettings::SALES_POSTING_FROM, '2026-12-01');

    $this->supplier = Supplier::factory()->create();
    $this->serum = Product::factory()->create(['name_ar' => 'سيروم', 'name_en' => 'Serum']);
});

function buy(int $quantity, ?string $expiry, array $line = []): int
{
    return test()->postJson('/api/admin/accounting/purchases', [
        'supplier_id'   => test()->supplier->id,
        'purchase_date' => '2026-12-10',
        'lines'         => [array_merge(['product_id' => test()->serum->id, 'quantity' => $quantity, 'unit_cost' => 50, 'expiry_date' => $expiry], $line)],
    ])->assertCreated()->json('data.id');
}

function orderOfSerum(int $quantity = 1): Order
{
    $order = Order::factory()->create(['subtotal' => 100, 'discount' => 0, 'tax' => 0, 'shipping' => 0, 'total' => 100, 'status' => 'PENDING']);
    OrderItem::create(['order_id' => $order->id, 'product_id' => test()->serum->id, 'quantity' => $quantity, 'unit_price' => 100, 'total' => 100]);
    Payment::create(['order_id' => $order->id, 'payment_method' => 'CASH_ON_DELIVERY', 'payment_status' => 'PENDING', 'amount' => 100, 'currency' => 'EGP']);

    return $order;
}

function serumRow(): array
{
    return test()->getJson('/api/admin/accounting/inventory')->assertOk()->json('data.rows.0');
}

/** [[date, quantity], ...] */
function serumShelf(): array
{
    return array_map(fn (array $lot) => [$lot['expiry_date'], $lot['quantity']], serumRow()['lots']);
}

test('a purchase keeps its expiry date and inventory shows it', function () {
    $id = buy(10, '2027-03-01');

    $this->getJson("/api/admin/accounting/purchases/{$id}")->assertOk()->assertJsonPath('data.lines.0.expiry_date', '2027-03-01');
    expect(serumShelf())->toBe([['2027-03-01', 10]])->and(serumRow()['nearest_expiry'])->toBe('2027-03-01');
});

test('completing an order takes from the soonest date', function () {
    buy(2, '2028-01-01');
    buy(2, '2027-03-01');

    orderOfSerum(3)->update(['status' => 'COMPLETED']);

    expect(serumShelf())->toBe([['2028-01-01', 1]]);
});

test('opening stock and added units carry a date', function () {
    $url = '/api/admin/accounting/inventory';
    $this->postJson("{$url}/opening-stock", ['product_id' => $this->serum->id, 'quantity' => 4, 'unit_cost' => 30, 'expiry_date' => '2027-02-01'])->assertCreated();
    $this->postJson("{$url}/adjustments", ['product_id' => $this->serum->id, 'quantity' => 1, 'unit_cost' => 30, 'date' => '2026-12-15', 'expiry_date' => '2027-01-01'])->assertCreated();

    expect(serumShelf())->toBe([['2027-01-01', 1], ['2027-02-01', 4]]);
});

test('an item bought for a returned order keeps its date on the shelf', function () {
    $order = orderOfSerum();
    buy(1, '2027-04-01', ['allocation' => 'ORDER', 'order_id' => $order->id]);
    $order->update(['status' => 'COMPLETED']);
    $order->update(['status' => 'REFUNDED']);

    expect(serumShelf())->toBe([['2027-04-01', 1]])->and(InventoryBalance::firstWhere('product_id', $this->serum->id)->quantity)->toBe(1);
});

test('cancelling an order moves what was bought for it into stock', function (string $status) {
    $order = orderOfSerum();
    buy(2, '2027-04-01', ['allocation' => 'ORDER', 'order_id' => $order->id]);
    $entries = JournalEntry::count();

    $order->update(['status' => $status]);

    expect(serumShelf())->toBe([['2027-04-01', 2]])
        ->and(PurchaseLine::first()->allocation)->toBe('STOCK')
        ->and(JournalEntry::count())->toBe($entries)
        ->and($this->getJson('/api/admin/accounting/inventory')->json('data.difference'))->toEqual(0);
})->with(['CANCELED', 'REFUNDED', 'FAILED']);

test('a purchase recorded after its order was cancelled goes straight to stock', function () {
    $order = orderOfSerum();
    $order->update(['status' => 'CANCELED']);

    buy(1, '2027-04-01', ['allocation' => 'ORDER', 'order_id' => $order->id]);

    expect(serumShelf())->toBe([['2027-04-01', 1]]);
});

test('a released purchase can still be voided', function () {
    $order = orderOfSerum();
    $id = buy(1, '2027-04-01', ['allocation' => 'ORDER', 'order_id' => $order->id]);
    $order->update(['status' => 'CANCELED']);

    $this->postJson("/api/admin/accounting/purchases/{$id}/void")->assertOk();

    expect(InventoryBalance::firstWhere('product_id', $this->serum->id)->quantity)->toBe(0)->and(serumShelf())->toBe([]);
});

test('a mistyped date can be fixed without touching the books', function () {
    $id = buy(5, '2027-03-01');
    $entries = JournalEntry::count();
    $movement = serumRow()['lots'][0]['movement_id'];

    $this->patchJson("/api/admin/accounting/inventory/movements/{$movement}/expiry", ['expiry_date' => '2028-03-01'])->assertOk();

    expect(serumShelf())->toBe([['2028-03-01', 5]])
        ->and(PurchaseLine::where('purchase_id', $id)->first()->expiry_date->toDateString())->toBe('2028-03-01')
        ->and(JournalEntry::count())->toBe($entries);

    $sold = InventoryMovement::create(['product_id' => $this->serum->id, 'type' => 'SALE_OUT', 'quantity' => -1, 'total_value' => 0]);
    $this->patchJson("/api/admin/accounting/inventory/movements/{$sold->id}/expiry", ['expiry_date' => '2028-03-01'])->assertUnprocessable();
});

test('the date of an item still held for an order can be fixed on the purchase', function () {
    $order = orderOfSerum();
    buy(1, '2027-04-01', ['allocation' => 'ORDER', 'order_id' => $order->id]);
    $line = PurchaseLine::first();

    $this->patchJson("/api/admin/accounting/purchase-lines/{$line->id}/expiry", ['expiry_date' => '2027-06-01'])
        ->assertOk()->assertJsonPath('data.lines.0.expiry_date', '2027-06-01');
});

test('the overview warns about stock expiring within six months', function () {
    $keys = fn () => collect($this->getJson('/api/admin/accounting/overview')->assertOk()->json('data.attention'));

    buy(1, '2027-07-01'); // more than six months away
    expect($keys()->firstWhere('key', 'expiring_stock'))->toBeNull();

    buy(1, '2027-06-15'); // exactly six months
    expect($keys()->firstWhere('key', 'expiring_stock')['count'])->toBe(1);
});
