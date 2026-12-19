<?php

use App\Models\Account;
use App\Models\Admin;
use App\Models\JournalEntry;
use App\Services\Admin\Accounting\LedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function acc(string $key): int
{
    return Account::forKey($key)->id;
}

function post(array $lines, string $date = '2026-12-10', array $extra = []): JournalEntry
{
    return app(LedgerService::class)->post(['entry_date' => $date, 'memo' => 't', 'lines' => $lines] + $extra);
}

test('the default chart of accounts is seeded with the system accounts', function () {
    foreach (['CASH', 'BANK', 'COD_RECEIVABLE', 'INVENTORY', 'SALES_REVENUE', 'COGS', 'MARKETING', 'OPENING_BALANCE_EQUITY'] as $key) {
        expect(Account::where('system_key', $key)->exists())->toBeTrue("missing {$key}");
    }

    expect(Account::where('code', '6110')->first()->parent_id)->toBe(acc('MARKETING'));
});

test('a balanced entry is posted with a sequential number', function () {
    $first = post([['account_id' => acc('CASH'), 'debit' => 10000], ['account_id' => acc('OWNER_CAPITAL'), 'credit' => 10000]]);
    $second = post([['account_id' => acc('CASH'), 'debit' => 500], ['account_id' => acc('OWNER_CAPITAL'), 'credit' => 500]]);

    expect($first->number)->toBe(1)->and($second->number)->toBe(2)->and($first->reference)->toBe('JE-000001');
});

test('an unbalanced entry is rejected and nothing is saved', function () {
    expect(fn () => post([['account_id' => acc('CASH'), 'debit' => 10000], ['account_id' => acc('OWNER_CAPITAL'), 'credit' => 9000]]))
        ->toThrow(ValidationException::class);

    expect(JournalEntry::count())->toBe(0);
});

test('a line cannot be both debit and credit and an entry needs two lines', function () {
    expect(fn () => post([['account_id' => acc('CASH'), 'debit' => 100, 'credit' => 100], ['account_id' => acc('BANK'), 'credit' => 0]]))
        ->toThrow(ValidationException::class);

    expect(fn () => post([['account_id' => acc('CASH'), 'debit' => 100]]))->toThrow(ValidationException::class);
});

test('an inactive account cannot be posted to', function () {
    Account::where('system_key', 'WALLET')->update(['is_active' => false]);

    expect(fn () => post([['account_id' => acc('WALLET'), 'debit' => 100], ['account_id' => acc('OWNER_CAPITAL'), 'credit' => 100]]))
        ->toThrow(ValidationException::class);
});

test('the same automatic event is posted only once', function () {
    $source = ['source_type' => 'order', 'source_id' => 7, 'event' => 'completed'];
    $lines = [['account_id' => acc('CASH'), 'debit' => 100], ['account_id' => acc('SALES_REVENUE'), 'credit' => 100]];

    $a = post($lines, '2026-12-10', $source);
    $b = post($lines, '2026-12-10', $source);

    expect($b->id)->toBe($a->id)->and(JournalEntry::count())->toBe(1);
});

test('a posted entry cannot be edited or deleted', function () {
    $entry = post([['account_id' => acc('CASH'), 'debit' => 100], ['account_id' => acc('OWNER_CAPITAL'), 'credit' => 100]]);

    expect(fn () => $entry->update(['memo' => 'changed']))->toThrow(LogicException::class);
    expect(fn () => $entry->delete())->toThrow(LogicException::class);
    expect(fn () => $entry->lines->first()->update(['debit' => 1]))->toThrow(LogicException::class);
});

test('reversing an entry nets the ledger to zero and can only happen once', function () {
    $entry = post([['account_id' => acc('CASH'), 'debit' => 2500], ['account_id' => acc('OWNER_CAPITAL'), 'credit' => 2500]]);
    $ledger = app(LedgerService::class);

    $reversal = $ledger->reverse($entry, '2026-12-11');

    expect($reversal->reverses_entry_id)->toBe($entry->id)->and($reversal->kind)->toBe('REVERSAL');

    $cash = JournalEntry::with('lines')->get()->flatMap->lines->where('account_id', acc('CASH'));
    expect($cash->sum('debit') - $cash->sum('credit'))->toBe(0);

    expect(fn () => $ledger->reverse($entry))->toThrow(ValidationException::class);
    expect(fn () => $ledger->reverse($reversal))->toThrow(ValidationException::class);
});

test('posting into a closed month is refused until it is reopened', function () {
    $admin = Admin::factory()->create();
    $periods = app(\App\Services\Admin\Accounting\PeriodService::class);

    $periods->close(2026, 11, $admin->id);

    $lines = [['account_id' => acc('CASH'), 'debit' => 100], ['account_id' => acc('OWNER_CAPITAL'), 'credit' => 100]];
    expect(fn () => post($lines, '2026-11-15'))->toThrow(ValidationException::class);

    post($lines, '2026-12-15'); // another month is unaffected

    $periods->reopen(2026, 11, $admin->id, 'forgot an invoice');
    expect(post($lines, '2026-11-15'))->toBeInstanceOf(JournalEntry::class);
});

test('a month cannot be closed before it has ended', function () {
    $admin = Admin::factory()->create();

    expect(fn () => app(\App\Services\Admin\Accounting\PeriodService::class)->close(now()->year, now()->month, $admin->id))
        ->toThrow(ValidationException::class);
});
