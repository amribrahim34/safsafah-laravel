<?php

use App\Models\ActiveIngredient;
use App\Models\Admin;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Review;
use App\Models\SkinConcern;
use App\Models\SkinType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['scout.driver' => 'null']);
});

test('active ingredient and skin concern migrations backfill unique slugs on existing rows', function () {
    $ingredientMigration = require database_path('migrations/2026_12_06_000001_add_seo_landing_fields_to_active_ingredients_table.php');
    $concernMigration = require database_path('migrations/2026_12_06_000002_add_seo_landing_fields_to_skin_concerns_table.php');

    $ingredientMigration->down();
    $concernMigration->down();

    $ing1 = DB::table('active_ingredients')->insertGetId([
        'name_en' => 'Niacinamide',
        'name_ar' => 'نياسيناميد',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $ing2 = DB::table('active_ingredients')->insertGetId([
        'name_en' => 'Niacinamide',
        'name_ar' => 'نياسيناميد',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $con1 = DB::table('skin_concerns')->insertGetId([
        'name_en' => 'Dark Spots',
        'name_ar' => 'التصبغات',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $con2 = DB::table('skin_concerns')->insertGetId([
        'name_en' => 'Dark Spots',
        'name_ar' => 'التصبغات',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $ingredientMigration->up();
    $concernMigration->up();

    expect(DB::table('active_ingredients')->where('id', $ing1)->value('slug_en'))->toBe('niacinamide')
        ->and(DB::table('active_ingredients')->where('id', $ing1)->value('slug_ar'))->toBe('نياسيناميد')
        ->and(DB::table('active_ingredients')->where('id', $ing2)->value('slug_en'))->toBe('niacinamide-2')
        ->and(DB::table('active_ingredients')->where('id', $ing2)->value('slug_ar'))->toBe('نياسيناميد-2')
        ->and(DB::table('skin_concerns')->where('id', $con1)->value('slug_en'))->toBe('dark-spots')
        ->and(DB::table('skin_concerns')->where('id', $con1)->value('slug_ar'))->toBe('التصبغات')
        ->and(DB::table('skin_concerns')->where('id', $con2)->value('slug_en'))->toBe('dark-spots-2')
        ->and(DB::table('skin_concerns')->where('id', $con2)->value('slug_ar'))->toBe('التصبغات-2');
});

test('scopeIndexable and is_indexable enforce active flag, >= 3 products, and editorial intro', function () {
    $products = Product::factory()->count(3)->create();

    $indexableIngredient = ActiveIngredient::factory()->create([
        'slug_en' => 'hyaluronic-acid',
        'hero_intro_en' => 'Deeply hydrates skin barrier.',
        'is_active' => true,
    ]);
    $indexableIngredient->products()->attach($products->pluck('id'));

    $thinIngredient = ActiveIngredient::factory()->create([
        'slug_en' => 'thin-ingredient',
        'hero_intro_en' => 'Only two products.',
        'is_active' => true,
    ]);
    $thinIngredient->products()->attach($products->take(2)->pluck('id'));

    $noEditorialIngredient = ActiveIngredient::factory()->create([
        'slug_en' => 'no-editorial',
        'hero_intro_en' => null,
        'hero_intro_ar' => null,
        'is_active' => true,
    ]);
    $noEditorialIngredient->products()->attach($products->pluck('id'));

    $inactiveIngredient = ActiveIngredient::factory()->create([
        'slug_en' => 'inactive-ingredient',
        'hero_intro_en' => 'Inactive.',
        'is_active' => false,
    ]);
    $inactiveIngredient->products()->attach($products->pluck('id'));

    $indexableIds = ActiveIngredient::indexable()->pluck('id')->all();

    expect($indexableIds)->toContain($indexableIngredient->id)
        ->toContain($noEditorialIngredient->id)
        ->not->toContain($thinIngredient->id)
        ->not->toContain($inactiveIngredient->id)
        ->and($indexableIngredient->fresh()->is_indexable)->toBeTrue()
        ->and($thinIngredient->fresh()->is_indexable)->toBeFalse()
        ->and($noEditorialIngredient->fresh()->is_indexable)->toBeFalse()
        ->and($inactiveIngredient->fresh()->is_indexable)->toBeFalse();

    $indexableConcern = SkinConcern::factory()->create([
        'hero_intro_ar' => 'مقدمة عن حب الشباب',
        'is_active' => true,
    ]);
    $indexableConcern->products()->attach($products->pluck('id'));

    expect(SkinConcern::indexable()->pluck('id')->all())->toContain($indexableConcern->id)
        ->and($indexableConcern->fresh()->is_indexable)->toBeTrue();
});

test('ProductResource includes ingredient and concern slugs and indexability flags', function () {
    $products = Product::factory()->count(3)->create();

    $indexableIngredient = ActiveIngredient::factory()->create([
        'name_en' => 'Salicylic Acid',
        'name_ar' => 'حمض الساليسيليك',
        'slug_en' => 'salicylic-acid',
        'slug_ar' => 'حمض-الساليسيليك',
        'hero_intro_en' => 'Beta hydroxy acid for pores.',
        'is_active' => true,
    ]);
    $indexableIngredient->products()->attach($products->pluck('id'));

    $thinConcern = SkinConcern::factory()->create([
        'name_en' => 'Acne',
        'name_ar' => 'حب الشباب',
        'slug_en' => 'acne',
        'slug_ar' => 'حب-الشباب',
        'hero_intro_en' => 'Breakout care.',
        'is_active' => true,
    ]);
    $thinConcern->products()->attach($products->first()->id);

    $product = $products->first();

    $this->getJson("/api/products/{$product->slug_en}")
        ->assertOk()
        ->assertJsonPath('data.activeIngredients.0.slugEn', 'salicylic-acid')
        ->assertJsonPath('data.activeIngredients.0.slugAr', 'حمض-الساليسيليك')
        ->assertJsonPath('data.activeIngredients.0.nameEn', 'Salicylic Acid')
        ->assertJsonPath('data.activeIngredients.0.nameAr', 'حمض الساليسيليك')
        ->assertJsonPath('data.activeIngredients.0.isIndexable', true)
        ->assertJsonPath('data.skinConcerns.0.slugEn', 'acne')
        ->assertJsonPath('data.skinConcerns.0.slugAr', 'حب-الشباب')
        ->assertJsonPath('data.skinConcerns.0.isIndexable', false);
});

test('public active-ingredients and skin-concerns index endpoints return active items with counts and indexability', function () {
    $products = Product::factory()->count(3)->create();

    $activeIndexable = ActiveIngredient::factory()->create([
        'name_en' => 'Vitamin C',
        'name_ar' => 'فيتامين سي',
        'slug_en' => 'vitamin-c',
        'slug_ar' => 'فيتامين-سي',
        'hero_intro_en' => 'Antioxidant brightening active.',
        'is_active' => true,
    ]);
    $activeIndexable->products()->attach($products->pluck('id'));

    $activeThin = ActiveIngredient::factory()->create([
        'name_en' => 'Azelaic Acid',
        'name_ar' => 'حمض الأزيليك',
        'slug_en' => 'azelaic-acid',
        'slug_ar' => 'حمض-الأزيليك',
        'hero_intro_en' => 'Gentle redness care.',
        'is_active' => true,
    ]);
    $activeThin->products()->attach($products->first()->id);

    ActiveIngredient::factory()->create([
        'name_en' => 'Hidden Ingredient',
        'slug_en' => 'hidden-ingredient',
        'is_active' => false,
    ]);

    $this->getJson('/api/active-ingredients')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.slugEn', 'vitamin-c')
        ->assertJsonPath('data.0.slugAr', 'فيتامين-سي')
        ->assertJsonPath('data.0.productsCount', 3)
        ->assertJsonPath('data.0.isIndexable', true)
        ->assertJsonPath('data.1.slugEn', 'azelaic-acid')
        ->assertJsonPath('data.1.productsCount', 1)
        ->assertJsonPath('data.1.isIndexable', false);

    $concern = SkinConcern::factory()->create([
        'name_en' => 'Hyperpigmentation',
        'name_ar' => 'فرط التصبغ',
        'slug_en' => 'hyperpigmentation',
        'slug_ar' => 'فرط-التصبغ',
        'hero_intro_en' => 'Even out dark spots.',
        'is_active' => true,
    ]);
    $concern->products()->attach($products->pluck('id'));

    SkinConcern::factory()->create([
        'name_en' => 'Inactive Concern',
        'is_active' => false,
    ]);

    $this->getJson('/api/skin-concerns')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.slugEn', 'hyperpigmentation')
        ->assertJsonPath('data.0.slugAr', 'فرط-التصبغ')
        ->assertJsonPath('data.0.productsCount', 3)
        ->assertJsonPath('data.0.isIndexable', true);
});

test('public landing page detail endpoints resolve slug_en or slug_ar, hydrate cards, filter, sort, and 404 inactive/missing slugs', function () {
    $brand = Brand::factory()->create(['name_en' => 'COSRX', 'slug' => 'cosrx']);
    $parentCategory = Category::factory()->create(['name_en' => 'Skincare', 'slug' => 'skincare']);
    $serumCategory = Category::factory()->create(['name_en' => 'Serums', 'slug' => 'serums', 'parent_id' => $parentCategory->id]);
    $cleanserCategory = Category::factory()->create(['name_en' => 'Cleansers', 'slug' => 'cleansers']);

    $oilySkin = SkinType::factory()->create(['name_en' => 'Oily', 'name_ar' => 'دهنية']);
    $drySkin = SkinType::factory()->create(['name_en' => 'Dry', 'name_ar' => 'جافة']);

    $p1 = Product::factory()->create(['brand_id' => $brand->id, 'name_en' => 'Budget Niacinamide', 'price' => 250]);
    $p1->categories()->attach($serumCategory->id);
    $p1->skinTypes()->attach($oilySkin->id);

    $p2 = Product::factory()->create([
        'brand_id' => $brand->id,
        'name_en' => 'Premium Niacinamide',
        'price' => 900,
        'discount' => 150,
        'discount_starts_at' => now()->subDay(),
        'discount_ends_at' => now()->addDay(),
    ]);
    $p2->categories()->attach($serumCategory->id);
    $p2->skinTypes()->attach($oilySkin->id);

    $p3 = Product::factory()->create(['brand_id' => $brand->id, 'name_en' => 'Gentle Cleanser', 'price' => 450]);
    $p3->categories()->attach($cleanserCategory->id);
    $p3->skinTypes()->attach($drySkin->id);

    $user = User::factory()->create();
    Review::create(['product_id' => $p2->id, 'user_id' => $user->id, 'rating' => 5, 'comment' => 'Great']);
    Review::create(['product_id' => $p1->id, 'user_id' => $user->id, 'rating' => 3, 'comment' => 'Good']);

    $pairedIndexable = ActiveIngredient::factory()->create([
        'name_en' => 'Zinc PCA',
        'name_ar' => 'زنك بي سي إيه',
        'slug_en' => 'zinc-pca',
        'slug_ar' => 'زنك',
        'hero_intro_en' => 'Balances sebum.',
        'is_active' => true,
    ]);
    $pairedIndexable->products()->attach([$p1->id, $p2->id, $p3->id]);

    $avoidIngredient = ActiveIngredient::factory()->create([
        'name_en' => 'Pure L-Ascorbic Acid',
        'name_ar' => 'حمض الأسكوربيك',
        'slug_en' => 'pure-l-ascorbic-acid',
        'slug_ar' => 'حمض-الأسكوربيك',
        'is_active' => true,
    ]);

    $niacinamide = ActiveIngredient::factory()->create([
        'name_en' => 'Niacinamide',
        'name_ar' => 'نياسيناميد',
        'slug_en' => 'niacinamide',
        'slug_ar' => 'نياسيناميد',
        'seo_title_en' => 'Niacinamide Skincare in Egypt | Safsafah',
        'seo_title_ar' => 'نياسيناميد للعناية بالبشرة في مصر | صفصافة',
        'meta_description_en' => 'Shop best niacinamide serums in EGP.',
        'meta_description_ar' => 'تسوق أفضل سيروم نياسيناميد.',
        'hero_intro_en' => 'Niacinamide strengthens the skin barrier and reduces enlarged pores.',
        'hero_intro_ar' => 'النياسيناميد يقوي حاجز البشرة ويقلل المسام.',
        'how_it_works_en' => 'Supports ceramide synthesis.',
        'how_it_works_ar' => 'يدعم إنتاج السيراميد.',
        'usage_tips_en' => 'Apply morning and night.',
        'usage_tips_ar' => 'يستخدم صباحاً ومساءً.',
        'pairs_well_with' => [
            ['ingredient_id' => $pairedIndexable->id, 'reason_en' => 'Controls oil', 'reason_ar' => 'يتحكم في الدهون'],
        ],
        'avoid_mixing_with' => [
            ['ingredient_id' => $avoidIngredient->id, 'name_en' => 'Pure Vitamin C', 'name_ar' => 'فيتامين سي النقي', 'reason_en' => 'May flush sensitive skin', 'reason_ar' => 'قد يسبب احمرار'],
            ['ingredient_id' => null, 'name_en' => 'High-pH Scrubs', 'name_ar' => 'مقشرات قلوية', 'reason_en' => 'Disrupts barrier', 'reason_ar' => 'تؤثر على الحاجز'],
        ],
        'featured_products' => [
            ['product_id' => $p1->id, 'badge_en' => 'Best Budget Pick', 'badge_ar' => 'أفضل سعر'],
        ],
        'routine_steps' => [
            ['step_number' => 2, 'step_label_en' => 'Treat', 'step_label_ar' => 'العلاج', 'product_id' => $p2->id],
            ['step_number' => 1, 'step_label_en' => 'Cleanse', 'step_label_ar' => 'التنظيف', 'product_id' => $p3->id],
        ],
        'faqs_en' => [['question' => 'Can I use it daily?', 'answer' => 'Yes, AM and PM.']],
        'faqs_ar' => [['question' => 'هل يستخدم يومياً؟', 'answer' => 'نعم صباحاً ومساءً.']],
        'is_active' => true,
    ]);
    $niacinamide->products()->attach([$p1->id, $p2->id, $p3->id]);

    // Lookup by slug_en
    $enRes = $this->getJson('/api/active-ingredients/niacinamide?sort=price_asc&limit=2');
    $enRes->assertOk()
        ->assertJsonPath('data.activeIngredient.slugEn', 'niacinamide')
        ->assertJsonPath('data.activeIngredient.slugAr', 'نياسيناميد')
        ->assertJsonPath('data.activeIngredient.isIndexable', true)
        ->assertJsonPath('data.activeIngredient.featuredProducts.0.badgeEn', 'Best Budget Pick')
        ->assertJsonPath('data.activeIngredient.featuredProducts.0.product.id', $p1->id)
        ->assertJsonPath('data.activeIngredient.routineSteps.0.stepNumber', 1)
        ->assertJsonPath('data.activeIngredient.routineSteps.0.product.id', $p3->id)
        ->assertJsonPath('data.activeIngredient.routineSteps.1.stepNumber', 2)
        ->assertJsonPath('data.activeIngredient.routineSteps.1.product.id', $p2->id)
        ->assertJsonPath('data.activeIngredient.pairsWellWith.0.ingredient.slugEn', 'zinc-pca')
        ->assertJsonPath('data.activeIngredient.pairsWellWith.0.ingredient.isIndexable', true)
        ->assertJsonPath('data.activeIngredient.avoidMixingWith.0.ingredient.isIndexable', false)
        ->assertJsonPath('data.activeIngredient.avoidMixingWith.1.ingredient', null)
        ->assertJsonPath('data.activeIngredient.avoidMixingWith.1.nameEn', 'High-pH Scrubs')
        ->assertJsonPath('data.total', 3)
        ->assertJsonCount(2, 'data.products.data')
        ->assertJsonPath('data.products.data.0.id', $p1->id) // 250 EGP
        ->assertJsonPath('data.products.data.1.id', $p3->id); // 450 EGP (p2 is 750 effective EGP)

    // Lookup by slug_ar with filters (parent category slug + skin_type + price range)
    $arRes = $this->getJson('/api/active-ingredients/'.urlencode('نياسيناميد').'?category=skincare&skin_type=Oily&min_price=300&max_price=1000&sort=rating');
    $arRes->assertOk()
        ->assertJsonPath('data.activeIngredient.slugEn', 'niacinamide')
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.products.data.0.id', $p2->id)
        ->assertJsonPath('data.products.data.0.finalPrice', 750);

    // Skin concern lookup by slug_ar and slug_en
    $concern = SkinConcern::factory()->create([
        'name_en' => 'Large Pores',
        'name_ar' => 'المسام الواسعة',
        'slug_en' => 'large-pores',
        'slug_ar' => 'المسام-الواسعة',
        'hero_intro_en' => 'Minimize appearance of pores.',
        'is_active' => true,
    ]);
    $concern->products()->attach([$p1->id, $p2->id, $p3->id]);

    $this->getJson('/api/skin-concerns/'.urlencode('المسام-الواسعة').'?sort=price_desc')
        ->assertOk()
        ->assertJsonPath('data.skinConcern.slugEn', 'large-pores')
        ->assertJsonPath('data.skinConcern.isIndexable', true)
        ->assertJsonPath('data.products.data.0.id', $p2->id);

    // Inactive or missing slug -> 404 JSON
    $inactive = ActiveIngredient::factory()->create(['slug_en' => 'draft-item', 'is_active' => false]);
    $this->getJson("/api/active-ingredients/{$inactive->slug_en}")->assertNotFound();
    $this->getJson('/api/active-ingredients/does-not-exist')->assertNotFound();
    $this->getJson('/api/skin-concerns/does-not-exist')->assertNotFound();
});

test('admin CRUD for ingredients and concerns syncs products, auto-generates unique slugs, filters list, and invalidates cache', function () {
    $admin = Admin::factory()->create();
    Sanctum::actingAs($admin, ['*']);

    $products = Product::factory()->count(3)->create();

    // Create first ingredient without slugs -> auto-generated
    $createRes = $this->postJson('/api/admin/active-ingredients', [
        'name_en' => 'Salicylic Acid',
        'name_ar' => 'حمض الساليسيليك',
        'seo_title_en' => 'Salicylic Acid SEO',
        'hero_intro_en' => 'Exfoliates inside pores.',
        'featured_products' => [
            ['product_id' => $products[0]->id, 'badge_en' => 'Top Pick', 'badge_ar' => 'الأفضل'],
        ],
        'faqs_en' => [
            ['question' => 'Is it BHA?', 'answer' => 'Yes.'],
        ],
        'product_ids' => $products->pluck('id')->all(),
        'is_active' => true,
    ]);

    $createRes->assertStatus(201)
        ->assertJsonPath('data.slug_en', 'salicylic-acid')
        ->assertJsonPath('data.slug_ar', 'حمض-الساليسيليك')
        ->assertJsonPath('data.products_count', 3)
        ->assertJsonPath('data.is_indexable', true)
        ->assertJsonCount(3, 'data.product_ids');

    $firstId = $createRes->json('data.id');

    // Warm public cache
    $this->getJson('/api/active-ingredients')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    // Create duplicate name without slug -> auto-deduplicates with -2
    $secondRes = $this->postJson('/api/admin/active-ingredients', [
        'name_en' => 'Salicylic Acid',
        'name_ar' => 'حمض الساليسيليك',
        'is_active' => false,
    ]);

    $secondRes->assertStatus(201)
        ->assertJsonPath('data.slug_en', 'salicylic-acid-2')
        ->assertJsonPath('data.slug_ar', 'حمض-الساليسيليك-2')
        ->assertJsonPath('data.is_active', false)
        ->assertJsonPath('data.is_indexable', false);

    $secondId = $secondRes->json('data.id');

    // Duplicate explicit slug is rejected with 422
    $this->putJson("/api/admin/active-ingredients/{$secondId}", [
        'slug_en' => 'salicylic-acid',
    ])->assertStatus(422);

    // Filter admin list by is_active and search
    $this->getJson('/api/admin/active-ingredients?is_active=1&search=salicylic')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $firstId)
        ->assertJsonPath('data.0.products_count', 3)
        ->assertJsonPath('data.0.is_indexable', true);

    // Update second ingredient to active + sync 3 products -> cache invalidated & public list reflects it
    $this->putJson("/api/admin/active-ingredients/{$secondId}", [
        'slug_en' => 'bha-salicylic',
        'hero_intro_en' => 'Clarifying BHA.',
        'is_active' => true,
        'product_ids' => $products->pluck('id')->all(),
    ])->assertOk()
        ->assertJsonPath('data.slug_en', 'bha-salicylic')
        ->assertJsonPath('data.is_indexable', true);

    $this->getJson('/api/active-ingredients')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    // Skin concern CRUD + product sync
    $concernRes = $this->postJson('/api/admin/skin-concerns', [
        'name_en' => 'Dryness & Dehydration',
        'name_ar' => 'الجفاف',
        'hero_intro_en' => 'Hydration guide.',
        'product_ids' => [$products[0]->id, $products[1]->id],
    ]);

    $concernRes->assertStatus(201)
        ->assertJsonPath('data.slug_en', 'dryness-dehydration')
        ->assertJsonPath('data.slug_ar', 'الجفاف')
        ->assertJsonPath('data.products_count', 2)
        ->assertJsonPath('data.is_indexable', false);

    $concernId = $concernRes->json('data.id');

    $this->patchJson("/api/admin/skin-concerns/{$concernId}", [
        'product_ids' => $products->pluck('id')->all(),
    ])->assertOk()
        ->assertJsonPath('data.products_count', 3)
        ->assertJsonPath('data.is_indexable', true);

    $this->getJson('/api/admin/skin-concerns?is_active=true')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.is_indexable', true);

    // Invalid nested product_id / ingredient_id returns 422
    $this->postJson('/api/admin/active-ingredients', [
        'name_en' => 'Broken',
        'name_ar' => 'تالف',
        'featured_products' => [
            ['product_id' => 999999, 'badge_en' => 'Pick', 'badge_ar' => 'مختار'],
        ],
    ])->assertStatus(422);

    // Delete invalidates public cache
    $this->deleteJson("/api/admin/active-ingredients/{$secondId}")->assertNoContent();
    $this->getJson('/api/active-ingredients')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->deleteJson("/api/admin/skin-concerns/{$concernId}")->assertNoContent();
    $this->getJson('/api/skin-concerns')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

test('admin ingredient and concern routes reject unauthenticated and non-admin users', function () {
    $this->getJson('/api/admin/active-ingredients')->assertUnauthorized();
    $this->postJson('/api/admin/skin-concerns', ['name_en' => 'Test', 'name_ar' => 'اختبار'])->assertUnauthorized();

    $user = User::factory()->create();
    Sanctum::actingAs($user, ['*']);

    $this->getJson('/api/admin/active-ingredients')->assertForbidden();
    $this->getJson('/api/admin/skin-concerns')->assertForbidden();
});

test('admin skin concern returns its attached products so the editor need not load them one by one', function () {
    Sanctum::actingAs(Admin::factory()->create(), ['*']);
    $product = Product::factory()->create(['brand_id' => Brand::factory()->create()->id]);

    $id = $this->postJson('/api/admin/skin-concerns', [
        'name_en' => 'Acne',
        'name_ar' => 'حب الشباب',
        'product_ids' => [$product->id],
    ])->assertStatus(201)->json('data.id');

    $this->getJson("/api/admin/skin-concerns/{$id}")
        ->assertOk()
        ->assertJsonPath('data.products.0.id', $product->id)
        ->assertJsonPath('data.products.0.name_en', $product->name_en)
        ->assertJsonPath('data.products.0.brand.id', $product->brand_id);
});
