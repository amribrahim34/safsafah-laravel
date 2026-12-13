<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** A promo code that cannot be used. The message is written for the shopper. */
class PromoCodeException extends RuntimeException
{
    /** The shopper's mistake, not a server fault: keep it out of the error log. */
    public function report(): void {}

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'errors' => ['code' => [$this->getMessage()]],
        ], 422);
    }
}
