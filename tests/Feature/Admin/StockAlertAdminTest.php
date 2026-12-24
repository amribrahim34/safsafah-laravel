<?php

use App\Models\Admin;
use App\Models\Product;
use App\Models\StockAlert;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function asStockAlertAdmin(): void
{
    Sanctum::actingAs(Admin::factory()->create());
}

it('ranks products by people waiting', function () {
    asStockAlertAdmin();
    [$one, $two] = Product::factory()->count(2)->create(['is_available' => false]);
    StockAlert::create(['product_id' => $one->id, 'email' => 'a@gmail.com']);
    StockAlert::create(['product_id' => $two->id, 'email' => 'b@gmail.com']);
    StockAlert::create(['product_id' => $two->id, 'email' => 'c@gmail.com']);
    StockAlert::create(['product_id' => $two->id, 'email' => 'd@gmail.com', 'notified_at' => now()]);

    $this->getJson('/api/admin/stock-alerts')->assertOk()
        ->assertJsonPath('data.0.product.id', $two->id)
        ->assertJsonPath('data.0.product.is_available', false)
        ->assertJsonPath('data.0.waiting_count', 2)
        ->assertJsonPath('data.0.total_count', 3)
        ->assertJsonPath('data.1.product.id', $one->id)
        ->assertJsonPath('meta.total', 2);
});

it('lists a product requests with their status, falling back to the account mobile', function () {
    asStockAlertAdmin();
    $product = Product::factory()->create(['is_available' => false]);
    $user = User::factory()->create(['name' => 'Mona', 'mobile' => '01012345678']);
    StockAlert::create(['product_id' => $product->id, 'user_id' => $user->id]);
    StockAlert::create(['product_id' => $product->id, 'email' => 'n@gmail.com', 'notified_at' => now()]);

    $rows = collect($this->getJson("/api/admin/stock-alerts/{$product->id}")->assertOk()->json('data'))->keyBy('status');

    expect($rows['waiting']['customer_name'])->toBe('Mona')
        ->and($rows['waiting']['mobile'])->toBe('01012345678')
        ->and($rows['notified']['email'])->toBe('n@gmail.com');
});

it('marks a request as contacted', function () {
    asStockAlertAdmin();
    $alert = StockAlert::create(['product_id' => Product::factory()->create()->id, 'mobile' => '01012345678', 'notified_at' => now()]);

    $this->patchJson("/api/admin/stock-alerts/{$alert->id}/contacted")->assertOk()->assertJsonPath('data.status', 'contacted');

    expect($alert->fresh()->contacted_at)->not->toBeNull();
});

it('is for admins only', function () {
    $this->getJson('/api/admin/stock-alerts')->assertUnauthorized();
    Sanctum::actingAs(User::factory()->create());
    $this->getJson('/api/admin/stock-alerts')->assertForbidden();
});
