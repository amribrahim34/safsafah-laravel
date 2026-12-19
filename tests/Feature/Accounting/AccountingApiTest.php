<?php

use App\Models\Account;
use App\Models\Admin;
use App\Models\Expense;
use App\Models\JournalEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = Admin::factory()->create(['can_access_accounting' => true]);
    Sanctum::actingAs($this->admin, ['*']);
});

function accountId(string $key): int
{
    return Account::forKey($key)->id;
}

function expensePayload(array $overrides = []): array
{
    return array_merge([
        'expense_date'         => '2026-12-10',
        'account_id'           => Account::where('code', '6110')->value('id'),
        'paid_from_account_id' => accountId('BANK'),
        'amount'               => 1250.50,
        'vendor'               => 'Meta',
        'campaign'             => 'Winter sale',
    ], $overrides);
}

test('accounting is closed to admins without the flag and to guests', function () {
    $other = Admin::factory()->create(['can_access_accounting' => false]);
    Sanctum::actingAs($other, ['*']);

    $this->getJson('/api/admin/accounting/accounts')->assertForbidden();
    $this->getJson('/api/admin/accounting/reports/trial-balance')->assertForbidden();

    $this->app['auth']->forgetGuards();
    $this->getJson('/api/admin/accounting/accounts')->assertUnauthorized();
});

test('a new admin does not get accounting by default', function () {
    expect(Admin::factory()->create()->fresh()->can_access_accounting)->toBeFalse();
});

test('the chart of accounts can be listed, extended and protected', function () {
    $this->getJson('/api/admin/accounting/accounts')->assertOk()->assertJsonFragment(['code' => '1100', 'system_key' => 'COD_RECEIVABLE']);

    $created = $this->postJson('/api/admin/accounting/accounts', [
        'code' => '6300', 'name_en' => 'Photography', 'name_ar' => 'التصوير', 'type' => 'EXPENSE',
    ])->assertCreated()->json('data.id');

    $this->postJson('/api/admin/accounting/accounts', [
        'code' => '6300', 'name_en' => 'Dup', 'name_ar' => 'x', 'type' => 'EXPENSE',
    ])->assertUnprocessable()->assertJsonValidationErrors('code');

    $this->deleteJson("/api/admin/accounting/accounts/{$created}")->assertNoContent();
    $this->deleteJson('/api/admin/accounting/accounts/'.accountId('CASH'))->assertUnprocessable();
});

test('saving an expense posts a balanced journal entry', function () {
    $response = $this->postJson('/api/admin/accounting/expenses', expensePayload())
        ->assertCreated()
        ->assertJsonPath('data.amount', 1250.5)
        ->assertJsonPath('data.is_void', false);

    $entry = JournalEntry::with('lines')->findOrFail(Expense::first()->journal_entry_id);
    expect($entry->lines)->toHaveCount(2)
        ->and($entry->lines->sum('debit'))->toBe(125050)
        ->and($entry->lines->sum('credit'))->toBe(125050)
        ->and($entry->lines->firstWhere('debit', '>', 0)->dimension)->toBe('Winter sale');
});

test('an expense must use an expense account and be paid from cash, bank, wallet or the owner', function () {
    $this->postJson('/api/admin/accounting/expenses', expensePayload(['account_id' => accountId('INVENTORY')]))->assertUnprocessable();
    $this->postJson('/api/admin/accounting/expenses', expensePayload(['account_id' => accountId('COGS')]))->assertUnprocessable();
    $this->postJson('/api/admin/accounting/expenses', expensePayload(['paid_from_account_id' => accountId('SALES_REVENUE')]))->assertUnprocessable();
    $this->postJson('/api/admin/accounting/expenses', expensePayload(['paid_from_account_id' => accountId('OWNER_CAPITAL')]))->assertCreated();
    $this->postJson('/api/admin/accounting/expenses', expensePayload(['amount' => 0]))->assertUnprocessable();

    expect(Expense::count())->toBe(1);
});

test('an expense with a receipt stores it privately and serves it back', function () {
    Storage::fake('local');

    $id = $this->postJson('/api/admin/accounting/expenses', expensePayload() + [
        'attachment' => UploadedFile::fake()->image('receipt.jpg'),
    ])->assertCreated()->assertJsonPath('data.has_attachment', true)->json('data.id');

    Storage::disk('local')->assertExists(Expense::find($id)->attachment_path);
    $this->get("/api/admin/accounting/expenses/{$id}/attachment")->assertOk();
});

test('a refused expense leaves no receipt file behind', function () {
    Storage::fake('local');
    $this->postJson('/api/admin/accounting/periods/2026/11/close')->assertOk();

    $this->postJson('/api/admin/accounting/expenses', expensePayload(['expense_date' => '2026-11-10']) + [
        'attachment' => UploadedFile::fake()->image('receipt.jpg'),
    ])->assertUnprocessable();

    expect(Storage::disk('local')->allFiles())->toBeEmpty()->and(Expense::count())->toBe(0);
});

test('voiding an expense reverses its entry and cannot be done twice', function () {
    $id = $this->postJson('/api/admin/accounting/expenses', expensePayload())->json('data.id');

    $this->postJson("/api/admin/accounting/expenses/{$id}/void")->assertOk()->assertJsonPath('data.is_void', true);
    $this->postJson("/api/admin/accounting/expenses/{$id}/void")->assertUnprocessable();

    $bank = $this->getJson('/api/admin/accounting/reports/trial-balance?as_of=2026-12-31')->json('data');
    expect($bank['total_debit'])->toEqual(0.0)->and($bank['total_credit'])->toEqual(0.0);
});

test('manual journal entries must balance and can be reversed', function () {
    $payload = [
        'entry_date' => '2026-12-05', 'memo' => 'Owner puts in cash',
        'lines' => [
            ['account_id' => accountId('CASH'), 'debit' => 5000],
            ['account_id' => accountId('OWNER_CAPITAL'), 'credit' => 4999.99],
        ],
    ];

    $this->postJson('/api/admin/accounting/journal-entries', $payload)->assertUnprocessable()->assertJsonValidationErrors('lines');

    $payload['lines'][1]['credit'] = 5000;
    $id = $this->postJson('/api/admin/accounting/journal-entries', $payload)
        ->assertCreated()->assertJsonPath('data.total', 5000)->assertJsonPath('data.reference', 'JE-000001')->json('data.id');

    $this->postJson("/api/admin/accounting/journal-entries/{$id}/reverse", ['date' => '2026-12-06'])->assertCreated();
    $this->postJson("/api/admin/accounting/journal-entries/{$id}/reverse")->assertUnprocessable();

    $this->getJson('/api/admin/accounting/journal-entries')->assertOk()->assertJsonCount(2, 'data');
    $this->getJson("/api/admin/accounting/journal-entries/{$id}")->assertOk()->assertJsonPath('data.is_reversed', true);
});

test('opening balances post once with the difference going to opening balance equity', function () {
    $payload = ['date' => '2026-12-01', 'balances' => [
        ['account_id' => accountId('CASH'), 'balance' => 3000],
        ['account_id' => accountId('BANK'), 'balance' => 20000],
        ['account_id' => accountId('INVENTORY'), 'balance' => 12000],
        ['account_id' => accountId('SUPPLIER_PAYABLE'), 'balance' => 5000],
    ]];

    $this->postJson('/api/admin/accounting/opening-balances', $payload)->assertCreated();
    $this->postJson('/api/admin/accounting/opening-balances', $payload)->assertUnprocessable();

    $sheet = $this->getJson('/api/admin/accounting/reports/balance-sheet?as_of=2026-12-31')->assertOk()->json('data');
    expect($sheet['total_assets'])->toEqual(35000.0)
        ->and($sheet['total_liabilities'])->toEqual(5000.0)
        ->and($sheet['total_equity'])->toEqual(30000.0)
        ->and($sheet['balanced'])->toBeTrue();

    $this->postJson('/api/admin/accounting/opening-balances', ['date' => '2026-12-01', 'balances' => [
        ['account_id' => accountId('SALES_REVENUE'), 'balance' => 1],
    ]])->assertUnprocessable();
});

test('reports tie out after a mixed scenario', function () {
    $this->postJson('/api/admin/accounting/opening-balances', ['date' => '2026-12-01', 'balances' => [
        ['account_id' => accountId('BANK'), 'balance' => 10000],
    ]])->assertCreated();

    $this->postJson('/api/admin/accounting/expenses', expensePayload(['amount' => 1000]))->assertCreated();                       // Meta
    $this->postJson('/api/admin/accounting/expenses', expensePayload([
        'account_id' => Account::where('code', '6120')->value('id'), 'amount' => 500, 'campaign' => 'Brand',
    ]))->assertCreated();                                                                                                          // Google
    $this->postJson('/api/admin/accounting/expenses', expensePayload([
        'account_id' => Account::where('code', '6210')->value('id'), 'amount' => 2000, 'campaign' => null, 'expense_date' => '2026-12-12',
    ]))->assertCreated();                                                                                                          // Rent

    $trial = $this->getJson('/api/admin/accounting/reports/trial-balance?as_of=2026-12-31')->json('data');
    expect($trial['balanced'])->toBeTrue()->and($trial['total_debit'])->toBe($trial['total_credit']);

    $pl = $this->getJson('/api/admin/accounting/reports/profit-and-loss?from=2026-12-01&to=2026-12-31&compare=1')->assertOk()->json('data');
    expect($pl['total_expenses'])->toEqual(3500.0)->and($pl['net_profit'])->toEqual(-3500.0)->and($pl['months'])->toBe(['2026-12'])
        ->and($pl['previous']['net_profit'])->toEqual(0.0);

    $sheet = $this->getJson('/api/admin/accounting/reports/balance-sheet?as_of=2026-12-31')->json('data');
    expect($sheet['balanced'])->toBeTrue()
        ->and($sheet['total_assets'])->toEqual(6500.0)         // 10000 bank - 3500 spent
        ->and($sheet['current_earnings'])->toEqual(-3500.0);

    $marketing = $this->getJson('/api/admin/accounting/reports/marketing?from=2026-12-01&to=2026-12-31')->json('data');
    expect($marketing['total'])->toEqual(1500.0)
        ->and(collect($marketing['by_campaign'])->pluck('total', 'campaign')->all())->toEqual(['Winter sale' => 1000, 'Brand' => 500]);

    $ledger = $this->getJson('/api/admin/accounting/reports/general-ledger?account_id='.accountId('BANK').'&from=2026-12-05&to=2026-12-31')->json('data');
    expect($ledger['opening_balance'])->toEqual(10000.0)      // opening entry dated before the range
        ->and($ledger['closing_balance'])->toEqual(6500.0)
        ->and($ledger['rows'])->toHaveCount(3);
});

test('reports can be downloaded as excel', function () {
    $this->postJson('/api/admin/accounting/expenses', expensePayload())->assertCreated();

    foreach (['trial-balance', 'profit-and-loss', 'balance-sheet', 'marketing'] as $report) {
        $this->get("/api/admin/accounting/reports/{$report}?format=xlsx&from=2026-12-01&to=2026-12-31&as_of=2026-12-31")
            ->assertOk()
            ->assertHeader('content-disposition');
    }

    $this->get('/api/admin/accounting/reports/general-ledger?format=xlsx&account_id='.accountId('BANK'))->assertOk();
});

test('closing a month locks it, records a snapshot and can be reopened with a note', function () {
    $this->postJson('/api/admin/accounting/expenses', expensePayload(['expense_date' => '2026-11-10']))->assertCreated();

    $this->getJson('/api/admin/accounting/periods/2026/11/checklist')->assertOk()->assertJsonPath('data.ready', true);

    // The bank moved but was never compared with the real balance: a warning, so closing needs to be confirmed.
    $this->postJson('/api/admin/accounting/periods/2026/11/close')->assertUnprocessable();
    $this->postJson('/api/admin/accounting/periods/2026/11/close', ['acknowledge_warnings' => true])->assertOk()
        ->assertJsonPath('data.status', 'CLOSED')->assertJsonPath('data.snapshot.net_profit', -1250.5);

    $this->postJson('/api/admin/accounting/periods/2026/11/close', ['acknowledge_warnings' => true])->assertUnprocessable();
    $this->postJson('/api/admin/accounting/expenses', expensePayload(['expense_date' => '2026-11-20']))->assertUnprocessable();

    $this->postJson('/api/admin/accounting/periods/2026/11/reopen', [])->assertUnprocessable();
    $this->postJson('/api/admin/accounting/periods/2026/11/reopen', ['note' => 'Missed a receipt'])->assertOk()->assertJsonPath('data.status', 'OPEN');
    $this->postJson('/api/admin/accounting/expenses', expensePayload(['expense_date' => '2026-11-20']))->assertCreated();

    $periods = collect($this->getJson('/api/admin/accounting/periods')->json('data'));
    expect($periods)->toHaveCount(12)->and($periods->first()['month'])->toBe(12);
});

test('the current month cannot be closed yet', function () {
    $this->postJson('/api/admin/accounting/periods/'.now()->year.'/'.now()->month.'/close')->assertUnprocessable();
});

test('reports can be downloaded as pdf, including Arabic account names', function () {
    $this->postJson('/api/admin/accounting/expenses', expensePayload())->assertCreated();

    foreach (['trial-balance', 'profit-and-loss', 'balance-sheet', 'marketing'] as $report) {
        $response = $this->get("/api/admin/accounting/reports/{$report}?format=pdf&from=2026-12-01&to=2026-12-31&as_of=2026-12-31");

        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        expect(substr($response->getContent(), 0, 4))->toBe('%PDF');
    }
});
