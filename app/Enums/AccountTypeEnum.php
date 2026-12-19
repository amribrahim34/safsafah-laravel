<?php

namespace App\Enums;

enum AccountTypeEnum: string
{
    case ASSET     = 'ASSET';
    case LIABILITY = 'LIABILITY';
    case EQUITY    = 'EQUITY';
    case REVENUE   = 'REVENUE';
    case COGS      = 'COGS';
    case EXPENSE   = 'EXPENSE';

    /** Assets and costs grow with a debit; everything else grows with a credit. */
    public function isDebitNormal(): bool
    {
        return in_array($this, [self::ASSET, self::COGS, self::EXPENSE], true);
    }

    /** Revenue, COGS and expenses make up the profit & loss statement. */
    public function isProfitAndLoss(): bool
    {
        return in_array($this, [self::REVENUE, self::COGS, self::EXPENSE], true);
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
