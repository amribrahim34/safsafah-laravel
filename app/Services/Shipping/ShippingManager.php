<?php

namespace App\Services\Shipping;

use App\Exceptions\ShippingException;
use App\Services\Shipping\Contracts\ShippingProvider;

/** Looks carriers up by key, from config/shipping.php. */
class ShippingManager
{
    public function provider(string $key): ShippingProvider
    {
        $class = config('shipping.providers')[$key] ?? null;

        if (! $class) {
            throw new ShippingException(__('shipping.unknown_provider'));
        }

        return app($class);
    }

    /** @return array<int, ShippingProvider> */
    public function all(): array
    {
        return array_map(
            fn (string $key) => $this->provider($key),
            array_keys(config('shipping.providers')),
        );
    }

    /** @return array<int, string> */
    public function keys(): array
    {
        return array_keys(config('shipping.providers'));
    }
}
