<?php

use App\Models\Box;
use App\Models\Brand;
use App\Models\Product;
use App\Models\PromoCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

beforeEach(function () {
    $brand = Brand::factory()->create();
    $product = Product::factory()->create(['brand_id' => $brand->id, 'price' => 600]);
    $this->box = Box::create(['name_ar' => 'بوكس', 'name_en' => 'Box', 'slug' => 'box', 'brand_id' => $brand->id, 'is_active' => true]);
    $this->box->items()->create(['product_id' => $product->id, 'quantity' => 1]);
    PromoCode::create(['code' => 'TEN', 'discount' => 10, 'is_percent' => true, 'active' => true, 'min_order_value' => 1000]);
    Sanctum::actingAs(User::factory()->create());
});

test('the app promo preview counts the boxes it names, one per entry', function () {
    postJson('/api/app/cart/promo-code', ['code' => 'TEN', 'boxes' => [['boxId' => $this->box->id], ['boxId' => $this->box->id]]])
        ->assertSuccessful()
        ->assertJsonPath('data.subtotal', 1200)
        ->assertJsonPath('data.discountAmount', 120);
});

test('without boxes the app promo preview works as before', function () {
    postJson('/api/app/cart/promo-code', ['code' => 'TEN'])->assertStatus(422);
});
