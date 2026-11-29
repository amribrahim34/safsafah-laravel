<?php

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['scout.driver' => 'null']);
});

test('category and brand migrations backfill unique slugs with deduplication on existing rows', function () {
    $categoriesMigration = require database_path('migrations/2026_11_29_000001_add_seo_fields_to_categories_table.php');
    $brandsMigration = require database_path('migrations/2026_11_29_000002_add_seo_fields_to_brands_table.php');

    // Roll back SEO columns to simulate pre-migration rows
    $categoriesMigration->down();
    $brandsMigration->down();

    $cat1 = DB::table('categories')->insertGetId([
        'name_ar' => 'تنظيف',
        'name_en' => 'Skin Care',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $cat2 = DB::table('categories')->insertGetId([
        'name_ar' => 'تنظيف 2',
        'name_en' => 'Skin Care',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $catNoEnglish = DB::table('categories')->insertGetId([
        'name_ar' => 'عربي فقط',
        'name_en' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $brand1 = DB::table('brands')->insertGetId([
        'name_ar' => 'لوريال',
        'name_en' => "L'Oréal",
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $brand2 = DB::table('brands')->insertGetId([
        'name_ar' => 'لوريال 2',
        'name_en' => "L'Oréal",
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $categoriesMigration->up();
    $brandsMigration->up();

    expect(DB::table('categories')->where('id', $cat1)->value('slug'))->toBe('skin-care')
        ->and(DB::table('categories')->where('id', $cat2)->value('slug'))->toBe('skin-care-2')
        ->and(DB::table('categories')->where('id', $catNoEnglish)->value('slug'))->toBeNull()
        ->and(DB::table('brands')->where('id', $brand1)->value('slug'))->toBe('loreal')
        ->and(DB::table('brands')->where('id', $brand2)->value('slug'))->toBe('loreal-2');
});

test('GET /api/categories returns full category tree with subtree product counts and bilingual fields', function () {
    $skincare = Category::factory()->create([
        'name_ar' => 'العناية بالبشرة',
        'name_en' => 'Skincare',
        'slug' => 'skincare',
        'description_ar' => 'وصف البشرة بالعربي',
        'description_en' => 'Skincare intro in English.',
        'meta_title_ar' => 'عنوان البشرة',
        'meta_title_en' => 'Skincare Title',
        'meta_description_ar' => 'ميتا البشرة',
        'meta_description_en' => 'Skincare Meta',
        'image' => 'categories/skincare.png',
    ]);

    $cleansing = Category::factory()->create([
        'name_ar' => 'تنظيف',
        'name_en' => 'Cleansing',
        'slug' => 'cleansing',
        'parent_id' => $skincare->id,
    ]);

    $hydration = Category::factory()->create([
        'name_ar' => 'ترطيب',
        'name_en' => 'Hydration',
        'slug' => 'hydration',
        'parent_id' => $skincare->id,
    ]);

    $haircare = Category::factory()->create([
        'name_ar' => 'العناية بالشعر',
        'name_en' => 'Haircare',
        'slug' => 'haircare',
    ]);

    $brand = Brand::factory()->create(['name_en' => 'COSRX', 'slug' => 'cosrx']);

    // Product 1 is attached to both child categories -> must count once under Skincare!
    $product1 = Product::factory()->create(['brand_id' => $brand->id]);
    $product1->categories()->attach([$cleansing->id, $hydration->id]);

    $product2 = Product::factory()->create(['brand_id' => $brand->id]);
    $product2->categories()->attach([$cleansing->id]);

    $response = $this->getJson('/api/categories');
    $response->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.slug', 'skincare')
        ->assertJsonPath('data.0.nameAr', 'العناية بالبشرة')
        ->assertJsonPath('data.0.nameEn', 'Skincare')
        ->assertJsonPath('data.0.descriptionAr', 'وصف البشرة بالعربي')
        ->assertJsonPath('data.0.descriptionEn', 'Skincare intro in English.')
        ->assertJsonPath('data.0.metaTitleAr', 'عنوان البشرة')
        ->assertJsonPath('data.0.metaTitleEn', 'Skincare Title')
        ->assertJsonPath('data.0.metaDescriptionAr', 'ميتا البشرة')
        ->assertJsonPath('data.0.metaDescriptionEn', 'Skincare Meta')
        ->assertJsonPath('data.0.image', $skincare->image_url)
        ->assertJsonPath('data.0.productsCount', 2)
        ->assertJsonCount(2, 'data.0.children')
        ->assertJsonPath('data.0.children.0.slug', 'cleansing')
        ->assertJsonPath('data.0.children.0.productsCount', 2)
        ->assertJsonPath('data.0.children.1.slug', 'hydration')
        ->assertJsonPath('data.0.children.1.productsCount', 1)
        ->assertJsonPath('data.1.slug', 'haircare')
        ->assertJsonPath('data.1.productsCount', 0)
        ->assertJsonPath('data.1.children', []);
});

test('GET /api/categories/{slug} returns category, children, siblings, paginated ProductResource products, and total', function () {
    $skincare = Category::factory()->create(['name_en' => 'Skincare', 'slug' => 'skincare']);
    $haircare = Category::factory()->create(['name_en' => 'Haircare', 'slug' => 'haircare']);
    $cleansing = Category::factory()->create(['name_en' => 'Cleansing', 'slug' => 'cleansing', 'parent_id' => $skincare->id]);
    $hydration = Category::factory()->create(['name_en' => 'Hydration', 'slug' => 'hydration', 'parent_id' => $skincare->id]);
    $gelCleansers = Category::factory()->create(['name_en' => 'Gel Cleansers', 'slug' => 'gel-cleansers', 'parent_id' => $cleansing->id]);

    $brand = Brand::factory()->create(['name_en' => 'Anua', 'slug' => 'anua']);

    $p1 = Product::factory()->create(['brand_id' => $brand->id, 'name_en' => 'Gel Cleanser 1']);
    $p1->categories()->attach($gelCleansers->id);

    $p2 = Product::factory()->create(['brand_id' => $brand->id, 'name_en' => 'Foam Cleanser 2']);
    $p2->categories()->attach($cleansing->id);

    $p3 = Product::factory()->create(['brand_id' => $brand->id, 'name_en' => 'Hydration Toner']);
    $p3->categories()->attach($hydration->id);

    // Parent category page includes descendant products across cleansing, gel-cleansers, and hydration
    $parentResponse = $this->getJson('/api/categories/skincare?limit=2&page=1');
    $parentResponse->assertOk()
        ->assertJsonPath('data.category.slug', 'skincare')
        ->assertJsonPath('data.category.productsCount', 3)
        ->assertJsonCount(2, 'data.children')
        ->assertJsonCount(1, 'data.siblings')
        ->assertJsonPath('data.siblings.0.slug', 'haircare')
        ->assertJsonCount(2, 'data.products.data')
        ->assertJsonPath('data.products.meta.total', 3)
        ->assertJsonPath('data.products.meta.per_page', 2)
        ->assertJsonPath('data.total', 3)
        ->assertJsonStructure([
            'data' => [
                'category' => [
                    'id',
                    'nameAr',
                    'nameEn',
                    'slug',
                    'descriptionAr',
                    'descriptionEn',
                    'metaTitleAr',
                    'metaTitleEn',
                    'metaDescriptionAr',
                    'metaDescriptionEn',
                    'image',
                    'productsCount',
                ],
                'children',
                'siblings',
                'products' => [
                    'data' => [
                        '*' => [
                            'id',
                            'nameAr',
                            'nameEn',
                            'slugAr',
                            'slugEn',
                            'descriptionAr',
                            'descriptionEn',
                            'categories',
                            'brand',
                            'activeIngredients',
                            'skinTypes',
                            'skinConcerns',
                            'brandId',
                            'price',
                            'originalPrice',
                            'discount',
                            'discountPercentage',
                            'finalPrice',
                            'image',
                            'sku',
                            'rating',
                            'isInWishlist',
                            'isRecommended',
                            'ratingCount',
                        ],
                    ],
                    'links',
                    'meta',
                ],
                'total',
            ],
        ]);

    expect($parentResponse->json('data'))->not->toHaveKey('breadcrumb');

    // Child category page returns its own children and sibling excluding itself
    $childResponse = $this->getJson('/api/categories/cleansing');
    $childResponse->assertOk()
        ->assertJsonPath('data.category.slug', 'cleansing')
        ->assertJsonPath('data.category.productsCount', 2)
        ->assertJsonCount(1, 'data.children')
        ->assertJsonPath('data.children.0.slug', 'gel-cleansers')
        ->assertJsonCount(1, 'data.siblings')
        ->assertJsonPath('data.siblings.0.slug', 'hydration')
        ->assertJsonPath('data.total', 2);
});

test('GET /api/brands and GET /api/brands/{slug} return brands and paginated products', function () {
    $cosrx = Brand::factory()->create([
        'name_ar' => 'كوزركس',
        'name_en' => 'COSRX',
        'slug' => 'cosrx',
        'description_ar' => 'وصف كوزركس',
        'description_en' => 'COSRX description.',
        'meta_title_ar' => 'عنوان كوزركس',
        'meta_title_en' => 'COSRX Title',
        'meta_description_ar' => 'ميتا كوزركس',
        'meta_description_en' => 'COSRX Meta',
        'logo' => 'brands/cosrx.png',
    ]);
    $emptyBrand = Brand::factory()->create([
        'name_ar' => 'فارغ',
        'name_en' => 'Empty Brand',
        'slug' => 'empty-brand',
    ]);

    $cat = Category::factory()->create(['name_en' => 'Serums', 'slug' => 'serums']);
    $products = Product::factory()->count(3)->create(['brand_id' => $cosrx->id]);
    foreach ($products as $product) {
        $product->categories()->attach($cat->id);
    }

    // GET /api/brands returns all brands including empty ones
    $listResponse = $this->getJson('/api/brands');
    $listResponse->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.slug', 'cosrx')
        ->assertJsonPath('data.0.nameAr', 'كوزركس')
        ->assertJsonPath('data.0.nameEn', 'COSRX')
        ->assertJsonPath('data.0.logo', $cosrx->logo_url)
        ->assertJsonPath('data.0.productsCount', 3)
        ->assertJsonPath('data.0.descriptionAr', 'وصف كوزركس')
        ->assertJsonPath('data.0.descriptionEn', 'COSRX description.')
        ->assertJsonPath('data.1.slug', 'empty-brand')
        ->assertJsonPath('data.1.productsCount', 0);

    // GET /api/brands/{slug} paginates products with Website/ProductResource
    $showResponse = $this->getJson('/api/brands/cosrx?limit=2&page=2');

    $showResponse->assertOk()
        ->assertJsonPath('data.brand.slug', 'cosrx')
        ->assertJsonPath('data.brand.descriptionAr', 'وصف كوزركس')
        ->assertJsonPath('data.brand.descriptionEn', 'COSRX description.')
        ->assertJsonPath('data.brand.metaTitleAr', 'عنوان كوزركس')
        ->assertJsonPath('data.brand.metaTitleEn', 'COSRX Title')
        ->assertJsonPath('data.brand.metaDescriptionAr', 'ميتا كوزركس')
        ->assertJsonPath('data.brand.metaDescriptionEn', 'COSRX Meta')
        ->assertJsonPath('data.brand.productsCount', 3)
        ->assertJsonCount(1, 'data.products.data')
        ->assertJsonPath('data.products.meta.current_page', 2)
        ->assertJsonPath('data.products.meta.total', 3)
        ->assertJsonPath('data.total', 3)
        ->assertJsonPath('data.products.data.0.brand.slug', 'cosrx');

    expect($showResponse->json('data'))->not->toHaveKey('breadcrumb');
});

test('unknown category or brand slug always returns 404 JSON', function () {
    $this->getJson('/api/categories/non-existent-slug')
        ->assertStatus(404)
        ->assertJsonStructure(['message']);

    $this->get('/api/categories/non-existent-slug')
        ->assertStatus(404)
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonStructure(['message']);

    $this->getJson('/api/brands/non-existent-slug')
        ->assertStatus(404)
        ->assertJsonStructure(['message']);

    $this->get('/api/brands/non-existent-slug')
        ->assertStatus(404)
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonStructure(['message']);
});

test('catalog filters preserve existing keys and add SEO keys, and /products?categoryIds[]=&brandIds[]= keep working', function () {
    $category = Category::factory()->create([
        'name_ar' => 'تنظيف',
        'name_en' => 'Cleansing',
        'slug' => 'cleansing',
        'description_ar' => 'وصف التنظيف',
        'description_en' => 'Cleansing description',
        'meta_title_ar' => 'عنوان التنظيف',
        'meta_title_en' => 'Cleansing Meta Title',
        'meta_description_ar' => 'ميتا التنظيف',
        'meta_description_en' => 'Cleansing Meta Description',
        'image' => 'categories/cleansing.png',
    ]);
    $brand = Brand::factory()->create([
        'name_ar' => 'سيتافيل',
        'name_en' => 'Cetaphil',
        'slug' => 'cetaphil',
        'description_ar' => 'وصف سيتافيل',
        'description_en' => 'Cetaphil description',
        'meta_title_ar' => 'عنوان سيتافيل',
        'meta_title_en' => 'Cetaphil Meta Title',
        'meta_description_ar' => 'ميتا سيتافيل',
        'meta_description_en' => 'Cetaphil Meta Description',
        'logo' => 'brands/cetaphil.png',
    ]);

    $matchingProduct = Product::factory()->create(['brand_id' => $brand->id, 'name_en' => 'Cetaphil Cleanser']);
    $matchingProduct->categories()->attach($category->id);

    $otherBrand = Brand::factory()->create(['name_en' => 'Other']);
    $otherProduct = Product::factory()->create(['brand_id' => $otherBrand->id, 'name_en' => 'Other Cleanser']);
    $otherProduct->categories()->attach($category->id);

    $this->getJson('/api/filters/categories')
        ->assertOk()
        ->assertJsonPath('data.0.id', $category->id)
        ->assertJsonPath('data.0.nameAr', 'تنظيف')
        ->assertJsonPath('data.0.nameEn', 'Cleansing')
        ->assertJsonPath('data.0.image', $category->image_url)
        ->assertJsonPath('data.0.slug', 'cleansing')
        ->assertJsonPath('data.0.descriptionAr', 'وصف التنظيف')
        ->assertJsonPath('data.0.descriptionEn', 'Cleansing description')
        ->assertJsonPath('data.0.metaTitleAr', 'عنوان التنظيف')
        ->assertJsonPath('data.0.metaTitleEn', 'Cleansing Meta Title')
        ->assertJsonPath('data.0.metaDescriptionAr', 'ميتا التنظيف')
        ->assertJsonPath('data.0.metaDescriptionEn', 'Cleansing Meta Description')
        ->assertJsonPath('data.0.productsCount', 2);

    $this->getJson('/api/filters/brands')
        ->assertOk()
        ->assertJsonFragment([
            'id' => $brand->id,
            'nameAr' => 'سيتافيل',
            'nameEn' => 'Cetaphil',
            'logo' => $brand->logo_url,
            'slug' => 'cetaphil',
            'descriptionAr' => 'وصف سيتافيل',
            'descriptionEn' => 'Cetaphil description',
            'metaTitleAr' => 'عنوان سيتافيل',
            'metaTitleEn' => 'Cetaphil Meta Title',
            'metaDescriptionAr' => 'ميتا سيتافيل',
            'metaDescriptionEn' => 'Cetaphil Meta Description',
            'productsCount' => 1,
        ]);

    $this->getJson("/api/products?categoryIds[]={$category->id}&brandIds[]={$brand->id}")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $matchingProduct->id)
        ->assertJsonPath('data.0.brand.slug', 'cetaphil')
        ->assertJsonPath('data.0.categories.0.slug', 'cleansing');
});

test('CategorySeeder and BrandSeeder populate unique slugs', function () {
    $this->seed([
        \Database\Seeders\CategorySeeder::class,
        \Database\Seeders\BrandSeeder::class,
    ]);

    $categorySlugs = Category::pluck('slug');
    $brandSlugs = Brand::pluck('slug');

    expect($categorySlugs)->not->toContain(null)
        ->and($categorySlugs->unique()->count())->toBe($categorySlugs->count())
        ->and($brandSlugs)->not->toContain(null)
        ->and($brandSlugs->unique()->count())->toBe($brandSlugs->count());
});
