<?php

namespace App\Services\Admin\Accounting;

use App\Models\Account;
use Illuminate\Support\Facades\DB;

/**
 * The few options the automatic posting needs. Stored as key/value rows so adding one never needs a migration.
 */
class AccountingSettings
{
    public const SALES_POSTING_FROM = 'sales_posting_from';
    public const ONLINE_ACCOUNT = 'online_payment_account_id';
    public const PAYOUT_ACCOUNT = 'payout_account_id';

    public function get(string $key): ?string
    {
        $value = DB::table('accounting_settings')->where('key', $key)->value('value');

        return $value === null || $value === '' ? null : (string) $value;
    }

    public function set(string $key, ?string $value): void
    {
        DB::table('accounting_settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => now(), 'created_at' => now()]);
    }

    /** The day automatic posting of sales starts; nothing earlier is posted on its own. */
    public function salesPostingFrom(): ?string
    {
        return $this->get(self::SALES_POSTING_FROM);
    }

    /** Where money from online (card/wallet) payments lands. Falls back to the bank account. */
    public function onlinePaymentAccount(): Account
    {
        return $this->cashAccount(self::ONLINE_ACCOUNT, 'BANK');
    }

    /** Where collaborator payouts are paid from. Falls back to the bank account. */
    public function payoutAccount(): Account
    {
        return $this->cashAccount(self::PAYOUT_ACCOUNT, 'BANK');
    }

    /** @return array{sales_posting_from:?string, online_payment_account_id:?int, payout_account_id:?int} */
    public function all(): array
    {
        return [
            'sales_posting_from'        => $this->salesPostingFrom(),
            'online_payment_account_id' => $this->onlinePaymentAccount()->id,
            'payout_account_id'         => $this->payoutAccount()->id,
        ];
    }

    private function cashAccount(string $key, string $fallbackKey): Account
    {
        $id = $this->get($key);
        $account = $id ? Account::query()->where('is_active', true)->where('is_cash', true)->find((int) $id) : null;

        return $account ?? Account::forKey($fallbackKey);
    }
}
