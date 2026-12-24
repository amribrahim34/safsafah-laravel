<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockAlert;
use App\Models\User;
use App\Support\EmailAddress;
use Illuminate\Support\Facades\DB;

class StockAlertService
{
    /**
     * Keeps one waiting request per product per person: asking again updates it.
     *
     * @param  array{email?: ?string, mobile?: ?string, deviceToken?: ?string}  $data
     */
    public function subscribe(Product $product, ?User $user, array $data, string $locale): StockAlert
    {
        $email = $user
            ? (EmailAddress::isDeliverable($user->email) ? strtolower($user->email) : null)
            : $data['email'];

        return DB::transaction(function () use ($product, $user, $data, $email, $locale) {
            // Serialises a double tap on the same product.
            Product::whereKey($product->id)->lockForUpdate()->first();

            $alert = StockAlert::waiting()
                ->where('product_id', $product->id)
                ->when(
                    $user,
                    fn ($query) => $query->where('user_id', $user->id),
                    fn ($query) => $query->whereNull('user_id')->where('email', $email),
                )
                ->first() ?? new StockAlert(['product_id' => $product->id, 'user_id' => $user?->id]);

            $alert->fill(['email' => $email, 'locale' => $locale] + array_filter([
                'mobile' => $data['mobile'] ?? null,
                'device_token' => $data['deviceToken'] ?? null,
            ]))->save();

            return $alert;
        });
    }
}
