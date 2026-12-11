<?php

namespace App\Enums;

enum OrderStatusEnum: string
{
    case PENDING    = 'PENDING';
    case CONFIRMED  = 'CONFIRMED';
    case PROCESSING = 'PROCESSING';
    case SHIPPED    = 'SHIPPED';
    case COMPLETED  = 'COMPLETED';
    case CANCELED   = 'CANCELED';
    case REFUNDED   = 'REFUNDED';
    case FAILED     = 'FAILED';
    case ON_HOLD    = 'ON_HOLD';

    public function label(): string
    {
        return match($this) {
            self::PENDING    => 'Pending',
            self::CONFIRMED  => 'Confirmed',
            self::PROCESSING => 'Processing',
            self::SHIPPED    => 'Shipped',
            self::COMPLETED  => 'Completed',
            self::CANCELED   => 'Canceled',
            self::REFUNDED   => 'Refunded',
            self::FAILED     => 'Failed',
            self::ON_HOLD    => 'On Hold',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Statuses of orders whose products still have to be bought from suppliers:
     * not yet shipped, completed, canceled, refunded, failed or put on hold.
     *
     * @return array<int, self>
     */
    public static function needingSourcing(): array
    {
        return [self::PENDING, self::CONFIRMED, self::PROCESSING];
    }

    /**
     * @return array<int, string>
     */
    public static function needingSourcingValues(): array
    {
        return array_map(fn (self $status) => $status->value, self::needingSourcing());
    }
}
