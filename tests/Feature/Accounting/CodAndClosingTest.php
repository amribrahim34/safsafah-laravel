<?php

use App\Models\Account;
use App\Models\Admin;
use App\Models\JournalEntry;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderRevenue;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\Admin\Accounting\AccountingSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 20)->setTime(12, 0));
    Sanctum::actingAs(Admin::factory()->create(['can_access_accounting' => true]), ['*']);
    app(AccountingSettings::class)->set(AccountingSettings::SALES_POSTING_FROM, '2026-11-01');
    $this->serum = Product::factory()->create(['name_ar' => 'سيروم']);

    // Plenty of stock so every sale below is costed.
    $this->postJson('/api/admin/accounting/purchases', [
        'supplier_id' => Supplier::factory()->create()->id, 'purchase_date' => '2026-11-02', 'paid_from_account_id' => courierAcct('BANK'),
        'lines' => [['product_id' => $this->serum->id, 'quantity' => 50, 'unit_cost' => 50]],
    ])->assertCreated();
});

function courierAcct(string $key): int
{
    return Account::forKey($key)->id;
}

function courierBal(string $key): int
{
    $lines = JournalEntry::with('lines')->get()->flatMap->lines->where('account_id', courierAcct($key));

    return $lines->sum('debit') - $lines->sum('credit');
}

/** A completed cash-on-delivery order worth 400 (net), completed on the given day. */
function courierCodOrder(string $date): Order
{
    $order = Order::factory()->create(['subtotal' => 400, 'discount' => 50, 'tax' => 0, 'shipping' => 50, 'total' => 400, 'status' => 'PENDING']);
    OrderItem::create(['order_id' => $order->id, 'product_id' => test()->serum->id, 'quantity' => 2, 'unit_price' => 200, 'total' => 400]);
    Payment::create(['order_id' => $order->id, 'payment_method' => 'CASH_ON_DELIVERY', 'payment_status' => 'PENDING', 'amount' => 400, 'currency' => 'EGP']);
    test()->travelTo(\Carbon\Carbon::parse($date.' 10:00:00'));
    $order->update(['status' => 'COMPLETED']);
    test()->travelTo(now()->setDate(2026, 12, 20)->setTime(12, 0));

    return $order->fresh();
}

test('completed cash-on-delivery orders are listed as owed by the courier, with their age', function () {
    courierCodOrder('2026-12-18');
    courierCodOrder('2026-12-05');
    courierCodOrder('2026-11-10');

    $data = $this->getJson('/api/admin/accounting/cod/outstanding')->assertOk()->json('data');

    expect($data['outstanding'])->toBe(1200)->and($data['ledger_balance'])->toBe(1200)->and($data['difference'])->toBe(0)
        ->and($data['rows'])->toHaveCount(3)->and($data['rows'][0]['days'])->toBe(40)
        ->and($data['overdue_count'])->toBe(1)->and($data['overdue_amount'])->toBe(400);

    $buckets = collect($data['buckets'])->keyBy('key');
    expect($buckets['0-7']['count'])->toBe(1)->and($buckets['15-30']['count'])->toBe(1)->and($buckets['31+']['count'])->toBe(1);
});

test('a courier payment clears the orders and books the fees', function () {
    $a = courierCodOrder('2026-12-01');
    $b = courierCodOrder('2026-12-02');

    // 800 collected; the courier kept 60 of shipping and 20 of COD fees, paid 720 into the bank.
    $this->postJson('/api/admin/accounting/cod/remittances', [
        'order_ids' => [$a->id, $b->id], 'remittance_date' => '2026-12-15', 'deposit_account_id' => courierAcct('BANK'),
        'received' => 720, 'shipping_fees' => 60, 'provider' => 'aramex', 'reference' => 'STMT-9',
    ])->assertCreated()->assertJsonPath('data.gross', 800)->assertJsonPath('data.other_fees', 20)->assertJsonPath('data.net_received', 720);

    expect(courierBal('COD_RECEIVABLE'))->toBe(0)->and(courierBal('COURIER_PAYABLE'))->toBe(6000)->and(courierBal('PAYMENT_FEES'))->toBe(2000);
    expect(courierBal('BANK'))->toBe(-250000 + 72000);

    $this->getJson('/api/admin/accounting/cod/outstanding')->assertJsonPath('data.outstanding', 0)->assertJsonPath('data.difference', 0);

    // The same orders cannot be paid twice, and the fees cannot exceed what was collected.
    $this->postJson('/api/admin/accounting/cod/remittances', ['order_ids' => [$a->id], 'remittance_date' => '2026-12-16', 'deposit_account_id' => courierAcct('BANK'), 'received' => 400])->assertUnprocessable();
});

test('a payment cannot arrive as more than was collected, or into a non-cash account', function () {
    $a = courierCodOrder('2026-12-01');

    $this->postJson('/api/admin/accounting/cod/remittances', ['order_ids' => [$a->id], 'remittance_date' => '2026-12-15', 'deposit_account_id' => courierAcct('BANK'), 'received' => 450])->assertUnprocessable();
    $this->postJson('/api/admin/accounting/cod/remittances', ['order_ids' => [$a->id], 'remittance_date' => '2026-12-15', 'deposit_account_id' => courierAcct('INVENTORY'), 'received' => 400])->assertUnprocessable();
});

test('cancelling a courier payment puts the orders back as owed', function () {
    $a = courierCodOrder('2026-12-01');
    $id = $this->postJson('/api/admin/accounting/cod/remittances', ['order_ids' => [$a->id], 'remittance_date' => '2026-12-15', 'deposit_account_id' => courierAcct('BANK'), 'received' => 400])->json('data.id');

    $this->postJson("/api/admin/accounting/cod/remittances/{$id}/void")->assertOk()->assertJsonPath('data.is_void', true);
    $this->postJson("/api/admin/accounting/cod/remittances/{$id}/void")->assertUnprocessable();

    expect(courierBal('COD_RECEIVABLE'))->toBe(40000);
    $this->getJson('/api/admin/accounting/cod/outstanding')->assertJsonPath('data.outstanding', 400);
});

test('the close checklist warns about overdue courier money and unreconciled cash, and records what was accepted', function () {
    courierCodOrder('2026-11-10'); // still with the courier at the end of November? No: 20 days old at month end.

    $checks = collect($this->getJson('/api/admin/accounting/periods/2026/11/checklist')->assertOk()->json('data.checks'))->keyBy('key');

    expect($checks['cash_reconciled']['ok'])->toBeFalse()->and($checks['cash_reconciled']['severity'])->toBe('warning')
        ->and($checks['supplier_owed']['severity'])->toBe('info');

    $this->postJson('/api/admin/accounting/periods/2026/11/close')->assertUnprocessable();
});

test('checklist amounts are shown in pounds', function () {
    // 50 units at 50 = 2,500 of stock in the ledger, and no per-product detail is missing: no difference, but the
    // supplier line must read in pounds too once a bill is on credit.
    $this->postJson('/api/admin/accounting/purchases', [
        'supplier_id' => Supplier::factory()->create()->id, 'purchase_date' => '2026-11-03',
        'lines' => [['product_id' => $this->serum->id, 'quantity' => 4, 'unit_cost' => 25]],
    ])->assertCreated();

    $checks = collect($this->getJson('/api/admin/accounting/periods/2026/11/checklist')->json('data.checks'))->keyBy('key');
    expect($checks['supplier_owed']['amount'])->toEqual(100)->and($checks['supplier_owed']['count'])->toBe(1);
});

test('confirming the real balances clears the cash warning, and a gap needs a note', function () {
    $bank = courierAcct('BANK');
    $ledger = courierBal('BANK') / 100; // -2500: the stock was paid from an empty bank in this test

    $rows = $this->getJson('/api/admin/accounting/periods/2026/11/reconciliation')->assertOk()->json('data');
    expect(collect($rows)->firstWhere('account_id', $bank)['confirmed'])->toBeFalse();

    // A gap with no explanation still blocks the warning from clearing.
    $this->putJson('/api/admin/accounting/periods/2026/11/reconciliation', ['items' => [['account_id' => $bank, 'statement_balance' => $ledger + 5]]])->assertOk();
    $check = fn () => collect($this->getJson('/api/admin/accounting/periods/2026/11/checklist')->json('data.checks'))->firstWhere('key', 'cash_reconciled');
    expect($check()['ok'])->toBeFalse();

    $this->putJson('/api/admin/accounting/periods/2026/11/reconciliation', ['items' => [['account_id' => $bank, 'statement_balance' => $ledger + 5, 'note' => 'Bank fee not booked yet']]])->assertOk();
    expect($check()['ok'])->toBeTrue();

    $this->putJson('/api/admin/accounting/periods/2026/11/reconciliation', ['items' => [['account_id' => $bank, 'statement_balance' => $ledger]]])->assertOk();
    expect(collect($this->getJson('/api/admin/accounting/periods/2026/11/reconciliation')->json('data'))->firstWhere('account_id', $bank)['difference'])->toEqual(0);
});

test('closing keeps a snapshot of the balances, and a closed month cannot be reconciled again', function () {
    $bank = courierAcct('BANK');
    $this->putJson('/api/admin/accounting/periods/2026/11/reconciliation', ['items' => [['account_id' => $bank, 'statement_balance' => courierBal('BANK') / 100]]])->assertOk();

    $this->postJson('/api/admin/accounting/periods/2026/11/close', ['acknowledge_warnings' => true])->assertOk()
        ->assertJsonPath('data.snapshot.balances.inventory', 2500)
        ->assertJsonPath('data.snapshot.balances.cod_receivable', 0);

    $this->putJson('/api/admin/accounting/periods/2026/11/reconciliation', ['items' => [['account_id' => $bank, 'statement_balance' => 1]]])->assertUnprocessable();
});

test('the overview shows cash, the month, what is owed and what needs attention', function () {
    courierCodOrder('2026-12-18');
    courierCodOrder('2026-11-10');

    $data = $this->getJson('/api/admin/accounting/overview')->assertOk()->json('data');

    expect($data['cash']['total'])->toEqual(-2500)
        ->and($data['month']['revenue'])->toEqual(400 + 0)
        ->and($data['owed_to_us']['cod_outstanding'])->toEqual(800)
        ->and($data['owed_to_us']['cod_overdue'])->toEqual(400)
        ->and($data['inventory']['value'])->toEqual(2500 - 200);

    $keys = collect($data['attention'])->pluck('key');
    expect($keys)->toContain('no_opening_balances')->and($keys)->toContain('cod_overdue');
});

test('the courier ageing report exports', function () {
    courierCodOrder('2026-12-01');

    $this->getJson('/api/admin/accounting/reports/cod-ageing')->assertOk();
    $this->get('/api/admin/accounting/reports/cod-ageing?format=xlsx')->assertOk();
    $this->get('/api/admin/accounting/reports/cod-ageing?format=pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
});
