<?php

namespace App\Enums;

enum CollaboratorCommissionStatusEnum: string
{
    /** Order placed but not completed yet. */
    case PENDING   = 'PENDING';
    /** Order completed: the collaborator is owed this amount. */
    case APPROVED  = 'APPROVED';
    /** Settled by a payout. */
    case PAID      = 'PAID';
    /** Order canceled, refunded or failed. */
    case CANCELLED = 'CANCELLED';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
