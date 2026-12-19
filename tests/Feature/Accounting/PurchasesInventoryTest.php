<?php

use App\Models\Account;
use App\Models\Admin;
use App\Models\InventoryBalance;
use App\Models\JournalEntry;
use App\Models\Order;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    Sanctum::actingAs(Admin::factory()->create(['can_access_accounting' => true]), ['*']);
    $this->supplier = Supplier::factory()->create(['name' => 'Nile Cosmetics']);
    $this->serum = Product::factory()->create(['name_ar' => 'سيروم', 'name_en' => 'Serum']);
    $this->cream = Product::factory()->create(['name_ar' => 'كريم', 'name_en' => 'Cream']);
});

function acct(string $key): int
{
    return Account::forKey($key)->id;
}

function purchasePayload(array $overrides = [], ?array $lines = null): array
{
    return array_merge([
        'supplier_id'    => test()->supplier->id,
        'purchase_date'  => '2026-12-10',
        'invoice_number' => 'INV-77',
        'lines'          => $lines ?? [['product_id' => test()->serum->id, 'quantity' => 10, 'unit_cost' => 50]],
    ], $overrides);
}

function ledgerBalance(string $key): int
{
    $lines = JournalEntry::with('lines')->get()->flatMap->lines->where('account_id', acct($key));

    return $lines->sum('debit') - $lines->sum('credit');
}

test('a purchase paid at once adds stock and posts Dr Inventory / Cr bank', function () {
    $this->postJson('/api/admin/accounting/purchases', purchasePayload(['paid_from_account_id' => acct('BANK')]))
        ->assertCreated()
        ->assertJsonPath('data.total', 500)
        ->assertJsonPath('data.status', 'PAID')
        ->assertJsonPath('data.outstanding', 0);

    $balance = InventoryBalance::firstWhere('product_id', $this->serum->id);
    expect($balance->quantity)->toBe(10)->and($balance->total_value)->toBe(50000)->and($balance->averageCost())->toBe(5000)
        ->and(ledgerBalance('INVENTORY'))->toBe(50000)
        ->and(ledgerBalance('BANK'))->toBe(-50000);
});

test('a purchase on credit sits in supplier payable until it is paid', function () {
    $id = $this->postJson('/api/admin/accounting/purchases', purchasePayload())->assertCreated()
        ->assertJsonPath('data.status', 'UNPAID')->assertJsonPath('data.outstanding', 500)->json('data.id');

    expect(ledgerBalance('SUPPLIER_PAYABLE'))->toBe(-50000);

    $this->postJson("/api/admin/accounting/purchases/{$id}/payments", ['amount' => 200, 'paid_from_account_id' => acct('CASH'), 'payment_date' => '2026-12-12'])
        ->assertCreated()->assertJsonPath('data.status', 'PARTIAL')->assertJsonPath('data.outstanding', 300);

    $this->postJson("/api/admin/accounting/purchases/{$id}/payments", ['amount' => 400, 'paid_from_account_id' => acct('CASH'), 'payment_date' => '2026-12-12'])
        ->assertUnprocessable();

    $this->postJson("/api/admin/accounting/purchases/{$id}/payments", ['amount' => 300, 'paid_from_account_id' => acct('CASH'), 'payment_date' => '2026-12-13'])
        ->assertCreated()->assertJsonPath('data.status', 'PAID');

    expect(ledgerBalance('SUPPLIER_PAYABLE'))->toBe(0)->and(ledgerBalance('CASH'))->toBe(-50000);
});

test('a bill paid at purchase time cannot take another payment', function () {
    $id = $this->postJson('/api/admin/accounting/purchases', purchasePayload(['paid_from_account_id' => acct('BANK')]))->json('data.id');

    $this->postJson("/api/admin/accounting/purchases/{$id}/payments", ['amount' => 10, 'paid_from_account_id' => acct('CASH'), 'payment_date' => '2026-12-12'])->assertUnprocessable();
});

test('stock is kept at weighted average cost across purchases', function () {
    $this->postJson('/api/admin/accounting/purchases', purchasePayload())->assertCreated();                                                       // 10 @ 50
    $this->postJson('/api/admin/accounting/purchases', purchasePayload([], [['product_id' => $this->serum->id, 'quantity' => 30, 'unit_cost' => 70]]))->assertCreated(); // 30 @ 70

    $balance = InventoryBalance::firstWhere('product_id', $this->serum->id);
    expect($balance->quantity)->toBe(40)->and($balance->total_value)->toBe(260000)->and($balance->averageCost())->toBe(6500); // (500 + 2100) / 40 = 65.00
});

test('lines bought for an order stay out of shelf stock but are in the ledger', function () {
    $order = Order::factory()->create();

    $this->postJson('/api/admin/accounting/purchases', purchasePayload([], [
        ['product_id' => $this->serum->id, 'quantity' => 2, 'unit_cost' => 40, 'allocation' => 'ORDER', 'order_id' => $order->id],
        ['product_id' => $this->cream->id, 'quantity' => 5, 'unit_cost' => 10, 'allocation' => 'STOCK'],
    ]))->assertCreated();

    expect(InventoryBalance::where('product_id', $this->serum->id)->exists())->toBeFalse()
        ->and(InventoryBalance::firstWhere('product_id', $this->cream->id)->quantity)->toBe(5);

    $summary = $this->getJson('/api/admin/accounting/inventory')->assertOk()->json('data');
    expect($summary['pool_value'])->toEqual(50)->and($summary['earmarked_value'])->toEqual(80)->and($summary['ledger_balance'])->toEqual(130)->and($summary['difference'])->toEqual(0);

    $this->postJson('/api/admin/accounting/purchases', purchasePayload([], [
        ['product_id' => $this->serum->id, 'quantity' => 1, 'unit_cost' => 40, 'allocation' => 'ORDER', 'order_id' => 999999],
    ]))->assertUnprocessable();
});

test('voiding a purchase reverses the entry and the stock, unless stock was used or it was paid', function () {
    $id = $this->postJson('/api/admin/accounting/purchases', purchasePayload())->json('data.id');
    $paymentId = $this->postJson("/api/admin/accounting/purchases/{$id}/payments", ['amount' => 100, 'paid_from_account_id' => acct('CASH'), 'payment_date' => '2026-12-12'])
        ->json('data.payments.0.id');

    $this->postJson("/api/admin/accounting/purchases/{$id}/void")->assertUnprocessable();                       // payment must go first
    $this->postJson("/api/admin/accounting/supplier-payments/{$paymentId}/void")->assertOk()->assertJsonPath('data.payments.0.is_void', true);

    $this->postJson('/api/admin/accounting/inventory/adjustments', ['product_id' => $this->serum->id, 'quantity' => -3, 'date' => '2026-12-14'])->assertCreated();
    $this->postJson("/api/admin/accounting/purchases/{$id}/void")->assertUnprocessable();                       // 3 units already written off

    $this->postJson('/api/admin/accounting/inventory/adjustments', ['product_id' => $this->serum->id, 'quantity' => 3, 'unit_cost' => 50, 'date' => '2026-12-14'])->assertCreated();
    $this->postJson("/api/admin/accounting/purchases/{$id}/void")->assertOk()->assertJsonPath('data.status', 'VOID');

    expect(InventoryBalance::firstWhere('product_id', $this->serum->id)->quantity)->toBe(0)
        ->and(ledgerBalance('INVENTORY'))->toBe(0)
        ->and(ledgerBalance('SUPPLIER_PAYABLE'))->toBe(0);
    $this->postJson("/api/admin/accounting/purchases/{$id}/void")->assertUnprocessable();
});

test('a stock count correction writes off at average cost and adds at the given cost', function () {
    $this->postJson('/api/admin/accounting/purchases', purchasePayload())->assertCreated();            // 10 @ 50

    $this->postJson('/api/admin/accounting/inventory/adjustments', ['product_id' => $this->serum->id, 'quantity' => -4, 'date' => '2026-12-14', 'memo' => 'Damaged'])->assertCreated();
    expect(ledgerBalance('INVENTORY_ADJUSTMENT'))->toBe(20000)->and(ledgerBalance('INVENTORY'))->toBe(30000)
        ->and(InventoryBalance::firstWhere('product_id', $this->serum->id)->total_value)->toBe(30000);

    $this->postJson('/api/admin/accounting/inventory/adjustments', ['product_id' => $this->serum->id, 'quantity' => -7, 'date' => '2026-12-14'])->assertUnprocessable();
    $this->postJson('/api/admin/accounting/inventory/adjustments', ['product_id' => $this->serum->id, 'quantity' => 2, 'date' => '2026-12-14'])->assertUnprocessable(); // cost needed

    // Writing off everything leaves no stray value behind.
    $this->postJson('/api/admin/accounting/inventory/adjustments', ['product_id' => $this->serum->id, 'quantity' => -6, 'date' => '2026-12-15'])->assertCreated();
    expect(InventoryBalance::firstWhere('product_id', $this->serum->id)->total_value)->toBe(0)->and(ledgerBalance('INVENTORY'))->toBe(0);
});

test('opening stock fills the subledger without touching the ledger', function () {
    $this->postJson('/api/admin/accounting/inventory/opening-stock', ['product_id' => $this->cream->id, 'quantity' => 20, 'unit_cost' => 30])->assertCreated();

    $summary = $this->getJson('/api/admin/accounting/inventory')->json('data');
    expect($summary['pool_value'])->toEqual(600)->and($summary['ledger_balance'])->toEqual(0)->and($summary['difference'])->toEqual(-600);
    expect(JournalEntry::count())->toBe(0);

    $this->getJson("/api/admin/accounting/inventory/{$this->cream->id}/movements")->assertOk()->assertJsonPath('data.0.type', 'OPENING_STOCK');
});

test('purchases need a supplier, valid lines, and a proper payer', function () {
    $this->postJson('/api/admin/accounting/purchases', purchasePayload(['supplier_id' => 9999]))->assertUnprocessable();
    $this->postJson('/api/admin/accounting/purchases', purchasePayload([], []))->assertUnprocessable();
    $this->postJson('/api/admin/accounting/purchases', purchasePayload([], [['product_id' => $this->serum->id, 'quantity' => 0, 'unit_cost' => 5]]))->assertUnprocessable();
    $this->postJson('/api/admin/accounting/purchases', purchasePayload(['paid_from_account_id' => acct('SALES_REVENUE')]))->assertUnprocessable();
    $this->postJson('/api/admin/accounting/purchases', purchasePayload(['paid_from_account_id' => acct('OWNER_CAPITAL')]))->assertCreated();

    expect(Purchase::count())->toBe(1);
});

test('a purchase into a closed month is refused and leaves no stock behind', function () {
    $this->postJson('/api/admin/accounting/periods/2026/11/close')->assertOk();

    $this->postJson('/api/admin/accounting/purchases', purchasePayload(['purchase_date' => '2026-11-20']))->assertUnprocessable();

    expect(Purchase::count())->toBe(0)->and(InventoryBalance::count())->toBe(0);
});

test('payables and inventory valuation reports tie to the ledger and export', function () {
    $this->postJson('/api/admin/accounting/purchases', purchasePayload())->assertCreated();
    $this->postJson('/api/admin/accounting/purchases', purchasePayload(['paid_from_account_id' => acct('BANK')]))->assertCreated();

    $payables = $this->getJson('/api/admin/accounting/reports/supplier-payables')->assertOk()->json('data');
    expect($payables['outstanding'])->toEqual(500)->and($payables['rows'])->toHaveCount(1)->and($payables['rows'][0]['supplier_name'])->toBe('Nile Cosmetics');

    $valuation = $this->getJson('/api/admin/accounting/reports/inventory-valuation')->json('data');
    expect($valuation['pool_value'])->toEqual(1000)->and($valuation['difference'])->toEqual(0);

    foreach (['supplier-payables', 'inventory-valuation'] as $report) {
        $this->get("/api/admin/accounting/reports/{$report}?format=xlsx")->assertOk();
        $this->get("/api/admin/accounting/reports/{$report}?format=pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
    }
});

test('a purchase receipt is stored privately', function () {
    Storage::fake('local');

    $id = $this->postJson('/api/admin/accounting/purchases', purchasePayload() + ['attachment' => \Illuminate\Http\UploadedFile::fake()->image('bill.jpg')])
        ->assertCreated()->assertJsonPath('data.has_attachment', true)->json('data.id');

    $this->get("/api/admin/accounting/purchases/{$id}/attachment")->assertOk();
});
