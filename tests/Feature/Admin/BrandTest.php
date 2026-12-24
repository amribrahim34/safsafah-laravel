<?php

use App\Models\Admin;
use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductSupplierPrice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

test('can list brands', function () {
    $admin = Admin::factory()->create();
    Brand::factory()->count(3)->create();

    Sanctum::actingAs($admin, ['*']);
    $response = $this->getJson('/api/admin/brands');

    $response->assertStatus(200)
        ->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'name_ar',
                    'name_en',
                    'slug',
                    'description_ar',
                    'description_en',
                    'meta_title_ar',
                    'meta_title_en',
                    'meta_description_ar',
                    'meta_description_en',
                    'logo_url',
                ],
            ],
            'meta',
            'links',
        ]);
});

test('can create, show, update, and delete brand with seo fields', function () {
    $admin = Admin::factory()->create();
    Sanctum::actingAs($admin, ['*']);

    $createResponse = $this->postJson('/api/admin/brands', [
        'name_ar' => 'كوزركس',
        'name_en' => 'COSRX',
        'description_ar' => '<div>علامة كورية للعناية بالبشرة.</div>',
        'description_en' => '<p>Korean skincare brand.</p>',
        'meta_title_ar' => 'كوزركس | صفصافة',
        'meta_title_en' => 'COSRX | Safsafah',
        'meta_description_ar' => 'منتجات كوزركس الأصلية',
        'meta_description_en' => 'Authentic COSRX skincare products.',
    ]);

    $createResponse->assertStatus(201)
        ->assertJsonPath('data.slug', 'cosrx')
        ->assertJsonPath('data.description_ar', 'علامة كورية للعناية بالبشرة.')
        ->assertJsonPath('data.description_en', 'Korean skincare brand.')
        ->assertJsonPath('data.meta_title_ar', 'كوزركس | صفصافة')
        ->assertJsonPath('data.meta_title_en', 'COSRX | Safsafah')
        ->assertJsonPath('data.meta_description_ar', 'منتجات كوزركس الأصلية')
        ->assertJsonPath('data.meta_description_en', 'Authentic COSRX skincare products.');

    $brandId = $createResponse->json('data.id');

    // Second brand with same name_en gets deduplicated slug
    $duplicateResponse = $this->postJson('/api/admin/brands', [
        'name_ar' => 'كوزركس 2',
        'name_en' => 'COSRX',
    ]);
    $duplicateResponse->assertStatus(201)
        ->assertJsonPath('data.slug', 'cosrx-2');

    // Show returns SEO fields
    $this->getJson("/api/admin/brands/{$brandId}")
        ->assertOk()
        ->assertJsonPath('data.slug', 'cosrx')
        ->assertJsonPath('data.meta_title_en', 'COSRX | Safsafah');

    // Reject duplicate slug collision on update
    $secondBrandId = $duplicateResponse->json('data.id');
    $this->putJson("/api/admin/brands/{$secondBrandId}", [
        'name_ar' => 'كوزركس 2',
        'name_en' => 'COSRX',
        'slug' => 'cosrx',
    ])->assertStatus(422);

    // Update brand keeping own slug and editing SEO fields
    $this->putJson("/api/admin/brands/{$brandId}", [
        'name_ar' => 'كوزركس',
        'name_en' => 'COSRX',
        'slug' => 'cosrx-official',
        'description_en' => 'Updated plain description.',
        'meta_title_en' => 'COSRX Official',
        'meta_description_en' => 'Shop COSRX online.',
    ])->assertOk()
        ->assertJsonPath('data.slug', 'cosrx-official')
        ->assertJsonPath('data.description_en', 'Updated plain description.')
        ->assertJsonPath('data.meta_title_en', 'COSRX Official')
        ->assertJsonPath('data.meta_description_en', 'Shop COSRX online.');

    // Delete
    $this->deleteJson("/api/admin/brands/{$secondBrandId}")
        ->assertStatus(204);

    $this->assertDatabaseMissing('brands', ['id' => $secondBrandId]);
});

function brandNames($test, string $query): array
{
    Sanctum::actingAs(Admin::factory()->create(), ['*']);

    return $test->getJson("/api/admin/brands?{$query}")->assertOk()->json('data.*.name_en');
}

test('brand search matches either name and forgives common spelling differences', function (string $term, string $expected) {
    Brand::factory()->create(['name_ar' => 'ذا أورديناري', 'name_en' => 'The Ordinary', 'slug' => 'the-ordinary']);
    Brand::factory()->create(['name_ar' => 'باولا تشويس', 'name_en' => 'Paula’s Choice', 'slug' => 'paulas-choice']);
    Brand::factory()->create(['name_ar' => 'لاروش بوزيه', 'name_en' => 'La Roche-Posay', 'slug' => 'la-roche-posay']);
    Brand::factory()->create(['name_ar' => 'إيتود', 'name_en' => 'Etude', 'slug' => 'etude']);

    expect(brandNames($this, 'search='.urlencode($term)))->toBe([$expected]);
})->with([
    'arabic without hamza' => ['اورديناري', 'The Ordinary'],
    'arabic hamza below' => ['ايتود', 'Etude'],
    'ha for ta marbuta' => ['بوزية', 'La Roche-Posay'],
    'arabic without the space' => ['لا روش', 'La Roche-Posay'],
    'english any case' => ['ordinary', 'The Ordinary'],
    'straight apostrophe' => ["paula's", 'Paula’s Choice'],
    'no hyphen' => ['roche posay', 'La Roche-Posay'],
]);

test('brands can be filtered to those without products', function () {
    $stocked = Brand::factory()->create(['name_en' => 'Stocked']);
    Brand::factory()->create(['name_en' => 'Empty']);
    Product::factory()->create(['brand_id' => $stocked->id]);

    expect(brandNames($this, 'without_products=1'))->toBe(['Empty'])
        ->and(brandNames($this, 'without_products=0'))->toBe(['Stocked', 'Empty']);
});

test('brands can be sorted by how many products they have, across pages', function () {
    foreach (['None' => 0, 'Few' => 1, 'Many' => 3] as $name => $count) {
        $brand = Brand::factory()->create(['name_en' => $name]);
        Product::factory()->count($count)->create(['brand_id' => $brand->id]);
    }
    Brand::factory()->count(9)->create()->each(
        fn (Brand $brand) => Product::factory()->count(2)->create(['brand_id' => $brand->id])
    );

    Sanctum::actingAs(Admin::factory()->create(), ['*']);
    $this->getJson('/api/admin/brands?sort=products_desc')->assertOk()
        ->assertJsonPath('data.0.name_en', 'Many')
        ->assertJsonPath('data.0.products_count', 3)
        ->assertJsonPath('meta.total', 12);
    $this->getJson('/api/admin/brands?sort=products_desc&page=2')->assertOk()
        ->assertJsonPath('data.1.name_en', 'None')
        ->assertJsonPath('data.1.products_count', 0);
    $this->getJson('/api/admin/brands?sort=products_asc')->assertOk()
        ->assertJsonPath('data.0.name_en', 'None')
        ->assertJsonPath('data.1.name_en', 'Few');
    $this->getJson('/api/admin/brands?sort=nonsense')->assertStatus(422);
});

test('brands list shows how many products have suppliers and what share that is', function () {
    $brand = Brand::factory()->create(['name_en' => 'Mixed']);
    $quoted = Product::factory()->count(2)->create(['brand_id' => $brand->id]);
    Product::factory()->count(2)->create(['brand_id' => $brand->id]);
    // Two suppliers on one product, and an unavailable quote, still count that product once.
    ProductSupplierPrice::factory()->create(['product_id' => $quoted[0]->id]);
    ProductSupplierPrice::factory()->create(['product_id' => $quoted[0]->id]);
    ProductSupplierPrice::factory()->unavailable()->create(['product_id' => $quoted[1]->id]);
    Brand::factory()->create(['name_en' => 'Empty']);

    Sanctum::actingAs(Admin::factory()->create(), ['*']);
    $rows = collect($this->getJson('/api/admin/brands')->assertOk()->json('data'))->keyBy('name_en');

    expect($rows['Mixed']['products_count'])->toBe(4)
        ->and($rows['Mixed']['products_with_suppliers_count'])->toBe(2)
        ->and($rows['Mixed']['suppliers_coverage_percent'])->toEqual(50)
        ->and($rows['Empty']['products_with_suppliers_count'])->toBe(0)
        ->and($rows['Empty']['suppliers_coverage_percent'])->toEqual(0);
});

test('brands can be filtered to those whose products have no suppliers', function () {
    $none = Brand::factory()->create(['name_en' => 'NoSuppliers']);
    Product::factory()->count(2)->create(['brand_id' => $none->id]);
    $some = Brand::factory()->create(['name_en' => 'SomeSuppliers']);
    $products = Product::factory()->count(2)->create(['brand_id' => $some->id]);
    ProductSupplierPrice::factory()->create(['product_id' => $products[0]->id]);
    Brand::factory()->create(['name_en' => 'NoProducts']);

    expect(brandNames($this, 'without_suppliers=1'))->toBe(['NoSuppliers'])
        ->and(brandNames($this, 'without_suppliers=0'))->toBe(['NoSuppliers', 'SomeSuppliers', 'NoProducts']);
});

test('brands are active and indexable by default and both can be switched off', function () {
    Sanctum::actingAs(Admin::factory()->create(), ['*']);

    $id = $this->postJson('/api/admin/brands', ['name_ar' => 'أ', 'name_en' => 'Plain'])
        ->assertCreated()
        ->assertJsonPath('data.is_active', true)
        ->assertJsonPath('data.is_indexable', true)
        ->json('data.id');

    $this->putJson("/api/admin/brands/{$id}", [
        'name_ar' => 'أ', 'name_en' => 'Plain', 'is_active' => '0', 'is_indexable' => 0,
    ])->assertOk()
        ->assertJsonPath('data.is_active', false)
        ->assertJsonPath('data.is_indexable', false);

    // Leaving the flags out of an update keeps them as they are.
    $this->putJson("/api/admin/brands/{$id}", ['name_ar' => 'ب', 'name_en' => 'Plain'])
        ->assertOk()
        ->assertJsonPath('data.is_active', false)
        ->assertJsonPath('data.is_indexable', false);
});
