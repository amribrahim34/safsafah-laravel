<?php

namespace App\Services\Shipping\Data;

final class RateQuote
{
    public function __construct(
        public readonly float $amount,
        public readonly string $currency,
    ) {}
}
