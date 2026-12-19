<?php

namespace App\Services\Admin\Accounting;

use App\Models\Account;
use Illuminate\Validation\ValidationException;

class AccountService
{
    public function all(?string $search = null, ?string $type = null, bool $activeOnly = false)
    {
        return Account::query()
            ->search($search)
            ->when($type, fn ($q) => $q->where('type', $type))
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->orderBy('code')
            ->get();
    }

    public function create(array $data): Account
    {
        return Account::create($data);
    }

    public function update(Account $account, array $data): Account
    {
        // The type of an account that already holds entries would silently change every report.
        if (isset($data['type']) && $data['type'] !== $account->type->value
            && ($account->isSystem() || $account->lines()->exists())) {
            throw ValidationException::withMessages(['type' => __('messages.accounting_account_type_locked')]);
        }

        if (($data['is_active'] ?? true) === false && $account->isSystem()) {
            throw ValidationException::withMessages(['is_active' => __('messages.accounting_system_account_locked')]);
        }

        $account->update($data);

        return $account->refresh();
    }

    public function delete(Account $account): void
    {
        if ($account->isSystem()) {
            throw ValidationException::withMessages(['account' => __('messages.accounting_system_account_locked')]);
        }

        if ($account->lines()->exists() || $account->children()->exists()) {
            throw ValidationException::withMessages(['account' => __('messages.accounting_account_has_history')]);
        }

        $account->delete();
    }
}
