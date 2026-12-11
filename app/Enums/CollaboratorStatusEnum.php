<?php

namespace App\Enums;

enum CollaboratorStatusEnum: string
{
    case PENDING   = 'PENDING';
    case ACTIVE    = 'ACTIVE';
    case SUSPENDED = 'SUSPENDED';
    case REJECTED  = 'REJECTED';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
