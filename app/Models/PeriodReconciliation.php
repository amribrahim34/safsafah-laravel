<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PeriodReconciliation extends Model
{
    protected $fillable = ['year', 'month', 'account_id', 'statement_balance', 'ledger_balance', 'difference', 'note', 'reconciled_by_admin_id'];

    protected $casts = ['statement_balance' => 'integer', 'ledger_balance' => 'integer', 'difference' => 'integer'];

    public function account()
    {
        return $this->belongsTo(Account::class);
    }
}
