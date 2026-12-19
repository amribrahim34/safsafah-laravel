<?php

use App\Enums\ShipmentStatusEnum;
use App\Models\Account;
use App\Models\Admin;
use App\Models\Collaborator;
use App\Models\CollaboratorCommission;
use App\Models\CollaboratorPayout;
use App\Models\FiscalPeriod;
use App\Models\InventoryBalance;
use App\Models\JournalEntry;
use App\Models\Order;
use App\Models\OrderCost;
use App\Models\OrderItem;
use App\Models\OrderRevenue;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\Supplier;
use App\Services\Admin\Accounting\AccountingSettings;
use App\Services\Admin\Accounting\SalesBackfillService;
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

function salesAcct(string $key): int
{
    return Account::forKey($key)->id;
}

/** Debit minus credit on an account, in piastres. */
function salesBal(string $key): int
{
    $lines = JournalEntry::with('lines')->get()->flatMap->lines->where('account_id', salesAcct($key));

    return $lines->sum('debit') - $lines->sum('credit');
}

function stockBought(int $qty, float $unit, array $extra = [], ?array $line = null): void
{
    test()->postJson('/api/admin/accounting/purchases', array_merge([
        'supplier_id'   => test()->supplier->id,
        'purchase_date' => '2026-12-10',
        'lines'         => [array_merge(['product_id' => test()->serum->id, 'quantity' => $qty, 'unit_cost' => $unit], $line ?? [])],
    ], $extra))->assertCreated();
}

/** An order of 2 serums: goods 400, discount 50, shipping 50, total 400. */
function newOrder(string $method = 'CASH_ON_DELIVERY', string $status = 'PENDING', array $attrs = []): Order
{
    $order = Order::factory()->create(array_merge(['subtotal' => 400, 'discount' => 50, 'tax' => 0, 'shipping' => 50, 'total' => 400, 'status' => $status], $attrs));
    OrderItem::create(['order_id' => $order->id, 'product_id' => test()->serum->id, 'quantity' => 2, 'unit_price' => 200, 'total' => 400]);
    Payment::create(['order_id' => $order->id, 'payment_method' => $method, 'payment_status' => 'PENDING', 'amount' => 400, 'currency' => 'EGP']);

    return $order;
}

function complete(Order $order): Order
{
    $order->update(['status' => 'COMPLETED']);

    return $order->fresh();
}

test('a completed cash-on-delivery order books revenue to the courier receivable and its cost to COGS', function () {
    stockBought(10, 50);
    $order = complete(newOrder());

    expect(salesBal('COD_RECEIVABLE'))->toBe(40000)
        ->and(salesBal('SALES_DISCOUNTS'))->toBe(5000)
        ->and(salesBal('SALES_REVENUE'))->toBe(-40000)
        ->and(salesBal('SHIPPING_INCOME'))->toBe(-5000)
        ->and(salesBal('COGS'))->toBe(10000)
        ->and(salesBal('INVENTORY'))->toBe(40000)
        ->and(InventoryBalance::firstWhere('product_id', $this->serum->id)->quantity)->toBe(8)
        ->and(OrderRevenue::where('order_id', $order->id)->count())->toBe(1)
        ->and(OrderCost::first()->total_cost)->toBe(10000);
});

test('an online order lands in the bank account', function () {
    stockBought(10, 50);
    complete(newOrder('ONLINE'));

    expect(salesBal('BANK'))->toBe(40000)->and(salesBal('COD_RECEIVABLE'))->toBe(0);
});

test('completing the same order again posts nothing new', function () {
    stockBought(10, 50);
    $order = complete(newOrder());

    $order->update(['status' => 'SHIPPED']);
    complete($order);
    $order->update(['status' => 'SHIPPED']);

    // Two reversal/complete cycles, still exactly one active revenue and cost.
    complete($order);
    expect(OrderRevenue::where('order_id', $order->id)->whereNull('reversed_at')->count())->toBe(1)
        ->and(OrderCost::where('order_id', $order->id)->whereNull('reversed_at')->count())->toBe(1)
        ->and(salesBal('SALES_REVENUE'))->toBe(-40000)
        ->and(salesBal('COGS'))->toBe(10000);

    // Calling the service directly on an already-booked order is a no-op too.
    app(\App\Services\Admin\Accounting\SalesPostingService::class)->completeOrder($order, now());
    expect(JournalEntry::where('kind', 'SALE')->count())->toBe(3)->and(salesBal('SALES_REVENUE'))->toBe(-40000);
});

test('leaving the completed status reverses revenue and cost and puts the goods back on the shelf', function () {
    stockBought(10, 50);
    $order = complete(newOrder());

    $order->update(['status' => 'REFUNDED']);

    expect(salesBal('SALES_REVENUE'))->toBe(0)->and(salesBal('COD_RECEIVABLE'))->toBe(0)->and(salesBal('COGS'))->toBe(0)
        ->and(salesBal('INVENTORY'))->toBe(50000)
        ->and(InventoryBalance::firstWhere('product_id', $this->serum->id)->quantity)->toBe(10)
        ->and(OrderRevenue::where('order_id', $order->id)->whereNull('reversed_at')->count())->toBe(0);

    complete($order);
    expect(salesBal('SALES_REVENUE'))->toBe(-40000)->and(salesBal('COGS'))->toBe(10000);
});

test('nothing is posted before the start date or when posting was never switched on', function () {
    stockBought(10, 50);
    app(AccountingSettings::class)->set(AccountingSettings::SALES_POSTING_FROM, '2026-12-20');
    complete(newOrder());
    expect(OrderRevenue::count())->toBe(0);

    app(AccountingSettings::class)->set(AccountingSettings::SALES_POSTING_FROM, null);
    complete(newOrder());
    expect(OrderRevenue::count())->toBe(0)->and(JournalEntry::where('kind', 'SALE')->count())->toBe(0);
});

test('goods bought for one order are charged to it and keep stock untouched', function () {
    $order = newOrder();
    stockBought(2, 80, [], ['allocation' => 'ORDER', 'order_id' => $order->id]);

    expect(InventoryBalance::where('product_id', $this->serum->id)->exists())->toBeFalse();
    complete($order);

    expect(salesBal('COGS'))->toBe(16000)->and(salesBal('INVENTORY'))->toBe(0)
        ->and(OrderCost::first()->source)->toBe('ORDER_PURCHASE');
});

test('an order with no cost yet is booked as revenue and flagged, then costed once the purchase arrives', function () {
    $order = complete(newOrder());

    expect(salesBal('SALES_REVENUE'))->toBe(-40000)->and(salesBal('COGS'))->toBe(0)->and(OrderCost::count())->toBe(0);

    $this->getJson('/api/admin/accounting/sales/orders?from=2026-12-01&to=2026-12-31&only_missing=1')
        ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.cost_complete', false);

    // The goods are bought later, for that very order.
    stockBought(2, 80, [], ['allocation' => 'ORDER', 'order_id' => $order->id]);

    expect(salesBal('COGS'))->toBe(16000)->and(OrderCost::count())->toBe(1);

    $this->postJson('/api/admin/accounting/sales/settle-costs')->assertOk();
    expect(salesBal('COGS'))->toBe(16000)->and(OrderCost::count())->toBe(1);
});

test('stock bought after the sale is picked up by settling costs', function () {
    complete(newOrder());
    stockBought(10, 50);
    expect(salesBal('COGS'))->toBe(0);

    $this->postJson('/api/admin/accounting/sales/settle-costs')->assertOk()->assertJsonPath('data.costed', 1);
    expect(salesBal('COGS'))->toBe(10000)->and(salesBal('INVENTORY'))->toBe(40000);
});

test('a delivered parcel books the courier fee once', function () {
    stockBought(10, 50);
    $order = newOrder();
    $shipment = Shipment::create(['order_id' => $order->id, 'provider' => 'aramex', 'weight' => 1, 'pieces' => 1, 'city' => 'Cairo', 'address' => 'x', 'phone' => '01000000000', 'status' => ShipmentStatusEnum::CREATED, 'cost' => 38.5, 'cost_currency' => 'EGP']);

    $shipment->update(['status' => ShipmentStatusEnum::IN_TRANSIT]);
    expect(salesBal('SHIPPING_EXPENSE'))->toBe(0);

    $shipment->update(['status' => ShipmentStatusEnum::DELIVERED]);
    $shipment->update(['status' => ShipmentStatusEnum::DELIVERED, 'tracked_at' => now()]);
    complete($order);

    expect(salesBal('SHIPPING_EXPENSE'))->toBe(3850)->and(salesBal('COURIER_PAYABLE'))->toBe(-3850);
});

test('a courier fee in another currency is not posted', function () {
    $order = newOrder();
    Shipment::create(['order_id' => $order->id, 'provider' => 'aramex', 'weight' => 1, 'pieces' => 1, 'city' => 'Cairo', 'address' => 'x', 'phone' => '01000000000', 'status' => ShipmentStatusEnum::DELIVERED, 'cost' => 10, 'cost_currency' => 'USD']);
    complete($order);

    expect(salesBal('SHIPPING_EXPENSE'))->toBe(0);
});

test('an approved commission is an expense, undone if the order is refunded, and a payout settles it', function () {
    stockBought(10, 50);
    $collaborator = Collaborator::factory()->create();
    $order = newOrder();
    $commission = CollaboratorCommission::factory()->create(['collaborator_id' => $collaborator->id, 'order_id' => $order->id, 'amount' => 25, 'status' => 'PENDING']);

    $commission->update(['status' => 'APPROVED', 'approved_at' => now()]);
    expect(salesBal('COMMISSION_EXPENSE'))->toBe(2500)->and(salesBal('COMMISSIONS_PAYABLE'))->toBe(-2500);

    $commission->update(['status' => 'CANCELLED', 'approved_at' => null]);
    expect(salesBal('COMMISSION_EXPENSE'))->toBe(0)->and(salesBal('COMMISSIONS_PAYABLE'))->toBe(0);

    $commission->update(['status' => 'APPROVED', 'approved_at' => now()]);
    expect(salesBal('COMMISSION_EXPENSE'))->toBe(2500);

    CollaboratorPayout::factory()->create(['collaborator_id' => $collaborator->id, 'amount' => 25, 'paid_at' => now()]);
    expect(salesBal('COMMISSIONS_PAYABLE'))->toBe(0)->and(salesBal('BANK'))->toBe(-2500);
});

test('a closed month never breaks the order, and late costs are posted on the first open day', function () {
    $order = complete(newOrder());
    FiscalPeriod::create(['year' => 2026, 'month' => 12, 'status' => 'CLOSED', 'closed_at' => now()]);

    // Completing another order while the month is closed leaves the order alone and posts nothing.
    $other = complete(newOrder());
    expect($other->status)->toBe('COMPLETED')->and(OrderRevenue::where('order_id', $other->id)->exists())->toBeFalse();

    // Stock arrives in January: the December sale is costed, but the entry cannot go back into December.
    $this->travelTo(now()->setDate(2027, 1, 5));
    stockBought(10, 50, ['purchase_date' => '2027-01-05']);
    $this->postJson('/api/admin/accounting/sales/settle-costs')->assertOk();

    $cogs = JournalEntry::where('kind', 'COGS')->first();
    expect($cogs->entry_date->toDateString())->toBe('2027-01-05')->and(OrderRevenue::where('order_id', $order->id)->first()->entry_date->toDateString())->toBe('2026-12-15');
});

test('backfill posts past orders from a day, is repeatable and a dry run changes nothing', function () {
    stockBought(10, 50);
    app(AccountingSettings::class)->set(AccountingSettings::SALES_POSTING_FROM, null);

    $old = newOrder('CASH_ON_DELIVERY', 'COMPLETED');
    $old->forceFill(['updated_at' => '2026-12-05 10:00:00'])->saveQuietly();
    $tooOld = newOrder('CASH_ON_DELIVERY', 'COMPLETED');
    $tooOld->forceFill(['updated_at' => '2026-11-20 10:00:00'])->saveQuietly();

    $dry = app(SalesBackfillService::class)->run('2026-12-01', true);
    expect($dry['orders'])->toBe(1)->and(OrderRevenue::count())->toBe(0)->and(app(AccountingSettings::class)->salesPostingFrom())->toBeNull();

    $run = app(SalesBackfillService::class)->run('2026-12-01');
    expect($run['orders'])->toBe(1)->and(OrderRevenue::count())->toBe(1)
        ->and(OrderRevenue::first()->entry_date->toDateString())->toBe('2026-12-05')
        ->and(app(AccountingSettings::class)->salesPostingFrom())->toBe('2026-12-01');

    $again = app(SalesBackfillService::class)->run('2026-12-01');
    expect($again['orders'])->toBe(0)->and(OrderRevenue::count())->toBe(1)->and(salesBal('SALES_REVENUE'))->toBe(-40000);
});

test('profit per order and per product add up, and the books stay balanced', function () {
    stockBought(10, 50);
    $order = newOrder();
    CollaboratorCommission::factory()->create(['order_id' => $order->id, 'amount' => 10, 'status' => 'PENDING']);
    Shipment::create(['order_id' => $order->id, 'provider' => 'aramex', 'weight' => 1, 'pieces' => 1, 'city' => 'Cairo', 'address' => 'x', 'phone' => '01000000000', 'status' => ShipmentStatusEnum::CREATED, 'cost' => 30, 'cost_currency' => 'EGP']);
    CollaboratorCommission::where('order_id', $order->id)->first()->update(['status' => 'APPROVED', 'approved_at' => now()]);
    complete($order);

    // Revenue 350 (400 - 50 + 50 shipping... 400 sales - 50 discount + 50 shipping), cost 100, courier 30, commission 10.
    $this->getJson('/api/admin/accounting/sales/summary?from=2026-12-01&to=2026-12-31')->assertOk()
        ->assertJsonPath('data.orders_count', 1)
        ->assertJsonPath('data.net_revenue', 400)
        ->assertJsonPath('data.cogs', 100)
        ->assertJsonPath('data.shipping_cost', 30)
        ->assertJsonPath('data.commission', 10)
        ->assertJsonPath('data.profit', 260)
        ->assertJsonPath('data.orders_missing_cost', 0);

    $this->getJson('/api/admin/accounting/sales/products?from=2026-12-01&to=2026-12-31')->assertOk()
        ->assertJsonPath('data.rows.0.revenue', 400)->assertJsonPath('data.rows.0.cost', 100)->assertJsonPath('data.rows.0.profit', 300);

    $this->getJson('/api/admin/accounting/reports/trial-balance?as_of=2026-12-31')->assertOk()
        ->assertJsonPath('data.total_debit', fn ($v) => $v > 0)
        ->assertJson(fn ($json) => $json->where('data.total_debit', $this->getJson('/api/admin/accounting/reports/trial-balance?as_of=2026-12-31')->json('data.total_credit'))->etc());
});

test('settings can be read and changed, and only cash accounts are accepted', function () {
    $this->putJson('/api/admin/accounting/settings', ['sales_posting_from' => '2026-12-05', 'online_payment_account_id' => salesAcct('WALLET')])
        ->assertOk()->assertJsonPath('data.sales_posting_from', '2026-12-05')->assertJsonPath('data.online_payment_account_id', salesAcct('WALLET'));

    $this->putJson('/api/admin/accounting/settings', ['payout_account_id' => salesAcct('INVENTORY')])->assertUnprocessable();

    stockBought(10, 50);
    app(AccountingSettings::class)->set(AccountingSettings::SALES_POSTING_FROM, '2026-12-01');
    complete(newOrder('ONLINE'));
    expect(salesBal('WALLET'))->toBe(40000)->and(salesBal('BANK'))->toBe(0);
});

test('the profit reports export', function () {
    stockBought(10, 50);
    complete(newOrder());

    foreach (['sales-profit', 'product-profit'] as $report) {
        $this->getJson("/api/admin/accounting/reports/{$report}?from=2026-12-01&to=2026-12-31")->assertOk();
        $this->get("/api/admin/accounting/reports/{$report}?from=2026-12-01&to=2026-12-31&format=xlsx")->assertOk();
    }
});
