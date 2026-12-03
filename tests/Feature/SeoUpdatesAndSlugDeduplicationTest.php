<?php

use App\Models\Admin;
use App\Models\Blog;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Services\Slug\SlugGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['scout.driver' => 'null']);
});

test('website and app API responses include updated_at for products, brands, categories, and posts', function () {
    $brand = Brand::factory()->create([
        'name_en' => 'SKIN1004',
        'name_ar' => 'سكين1004',
        'slug' => 'skin1004',
    ]);
    $category = Category::factory()->create([
        'name_en' => 'Ampoules',
        'name_ar' => 'أمبولات',
        'slug' => 'ampoules',
    ]);
    $product = Product::factory()->create([
        'brand_id' => $brand->id,
        'name_en' => 'Madagascar Centella Ampoule',
        'name_ar' => 'أمبول سنتيلا',
        'slug_en' => 'madagascar-centella-ampoule',
        'slug_ar' => 'أمبول-سنتيلا',
    ]);
    $product->categories()->attach($category->id);

    $blog = Blog::factory()->published(now()->subHour())->create([
        'title_en' => 'Centella Guide',
        'title_ar' => 'دليل السنتيلا',
        'slug' => 'centella-guide',
    ]);

    // Website endpoints
    $this->getJson('/api/products')
        ->assertOk()
        ->assertJsonStructure(['data' => ['*' => ['id', 'updated_at']]]);

    $this->getJson("/api/products/{$product->slug_en}")
        ->assertOk()
        ->assertJsonPath('data.updated_at', fn ($v) => is_string($v) && $v !== '');

    $this->getJson('/api/brands')
        ->assertOk()
        ->assertJsonStructure(['data' => ['*' => ['id', 'updated_at']]]);

    $this->getJson("/api/brands/{$brand->slug}")
        ->assertOk()
        ->assertJsonPath('data.brand.updated_at', fn ($v) => is_string($v) && $v !== '')
        ->assertJsonPath('data.products.data.0.updated_at', fn ($v) => is_string($v) && $v !== '');

    $this->getJson('/api/categories')
        ->assertOk()
        ->assertJsonStructure(['data' => ['*' => ['id', 'updated_at']]]);

    $this->getJson("/api/categories/{$category->slug}")
        ->assertOk()
        ->assertJsonPath('data.category.updated_at', fn ($v) => is_string($v) && $v !== '')
        ->assertJsonPath('data.products.data.0.updated_at', fn ($v) => is_string($v) && $v !== '');

    $this->getJson('/api/blogs')
        ->assertOk()
        ->assertJsonStructure(['data' => ['*' => ['id', 'updatedAt', 'updated_at']]]);

    $this->getJson("/api/blogs/{$blog->slug}")
        ->assertOk()
        ->assertJsonPath('data.updatedAt', fn ($v) => is_string($v) && $v !== '')
        ->assertJsonPath('data.updated_at', fn ($v) => is_string($v) && $v !== '');

    // App endpoints
    $this->getJson('/api/app/products')
        ->assertOk()
        ->assertJsonStructure(['data' => ['*' => ['id', 'updated_at']]]);

    $this->getJson("/api/app/products/{$product->slug_en}")
        ->assertOk()
        ->assertJsonPath('data.updated_at', fn ($v) => is_string($v) && $v !== '');

    $this->getJson('/api/app/home/brands')
        ->assertOk()
        ->assertJsonStructure(['data' => ['*' => ['id', 'updated_at']]]);

    $this->getJson('/api/app/home/categories')
        ->assertOk()
        ->assertJsonStructure(['data' => ['*' => ['id', 'updated_at']]]);

    $this->getJson('/api/app/blogs')
        ->assertOk()
        ->assertJsonStructure(['data' => ['*' => ['id', 'updatedAt', 'updated_at']]]);

    $this->getJson("/api/app/blogs/{$blog->slug}")
        ->assertOk()
        ->assertJsonPath('data.updated_at', fn ($v) => is_string($v) && $v !== '');
});

test('slug generator prevents repeated segments like ampouleskin1004 without truncating at 80 chars', function () {
    $generator = app(SlugGenerator::class);

    expect($generator->englishSlug('Ampoule/SKIN1004'))->toBe('ampoule-skin1004')
        ->and($generator->englishSlug('Ampoule SKIN1004 Ampoule SKIN1004'))->toBe('ampoule-skin1004')
        ->and($generator->englishSlug('SKIN1004 Madagascar Centella Ampoule SKIN1004'))->toBe('skin1004-madagascar-centella-ampoule')
        ->and($generator->cleanSlug('madagascar-ampoule-skin1004-ampouleskin1004'))->toBe('madagascar-ampoule-skin1004')
        ->and($generator->englishSlug('AmpouleSKIN1004 Madagascar Centella Ampoule'))->toBe('ampoule-skin1004-madagascar-centella')
        ->and($generator->arabicSlug('أمبول/skin1004 أمبول'))->toBe('أمبول-skin1004')
        ->and($generator->englishSlug('Anti-Aging and Anti-Acne Serum'))->toBe('anti-aging-and-anti-acne-serum')
        ->and($generator->englishSlug("L'Oréal Vitamin C"))->toBe('loreal-vitamin-c');

    $longTitle = 'Skin1004 Madagascar Centella Tone Brightening Capsule Ampoule Intensive Soothing Hydrating Serum 100ml For Sensitive Skin';
    $longSlug = $generator->englishSlug($longTitle);

    expect($longSlug)->toBe('skin1004-madagascar-centella-tone-brightening-capsule-ampoule-intensive-soothing-hydrating-serum-100ml-for-sensitive-skin');

    $admin = Admin::factory()->create();
    Sanctum::actingAs($admin, ['*']);

    $brand = Brand::factory()->create(['slug' => 'skin1004']);
    $category = Category::factory()->create(['slug' => 'ampoules']);

    $productRes = $this->postJson('/api/admin/products', [
        'name_ar' => 'أمبول سنتيلا أمبول',
        'name_en' => 'Ampoule SKIN1004 Ampoule SKIN1004',
        'price' => 550,
        'category_ids' => [$category->id],
        'brand_id' => $brand->id,
    ])->assertStatus(201);

    expect($productRes->json('data.slug_en'))->toBe('ampoule-skin1004')
        ->and($productRes->json('data.slug_ar'))->toBe('أمبول-سنتيلا');

    $duplicateProduct = $this->postJson('/api/admin/products', [
        'name_ar' => 'أمبول سنتيلا أمبول',
        'name_en' => 'Ampoule SKIN1004',
        'price' => 400,
        'category_ids' => [$category->id],
        'brand_id' => $brand->id,
    ])->assertStatus(201);

    expect($duplicateProduct->json('data.slug_en'))->toBe('ampoule-skin1004-2')
        ->and($duplicateProduct->json('data.slug_ar'))->toBe('أمبول-سنتيلا-2');
});
