<?php

use App\Models\Admin;
use App\Models\BeautyProfile;
use App\Models\Category;
use App\Models\Product;
use App\Models\SkinConcern;
use App\Models\SkinType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function hairSplitCatalog(): array
{
    $skinRoot = Category::factory()->create(['name_en' => 'Skin Care', 'slug' => 'skin-care', 'parent_id' => null]);
    $hairRoot = Category::factory()->create(['name_en' => 'Hair Care', 'slug' => 'hair-care', 'parent_id' => null]);
    $shampoo = Category::factory()->create(['name_en' => 'Shampoo', 'slug' => 'shampoo', 'parent_id' => $hairRoot->id]);
    $bodyRoot = Category::factory()->create(['name_en' => 'Bath & Body', 'slug' => 'bath-body', 'parent_id' => null]);

    $types = [
        'dry_skin' => SkinType::create(['name_ar' => 'بشرة جافة', 'name_en' => 'Dry Skin']),
        'all_skin' => SkinType::create(['name_ar' => 'جميع أنواع البشرة', 'name_en' => 'all skin types']),
        'all_hair' => SkinType::create(['name_ar' => 'جميع انواع الشعر', 'name_en' => 'All hair types']),
        'color' => SkinType::create(['name_ar' => 'الشعر المصبوغ', 'name_en' => 'Color-treated']),
    ];
    $concerns = [
        'acne' => SkinConcern::factory()->create(['name_ar' => 'حب الشباب', 'name_en' => 'Acne']),
        'frizz' => SkinConcern::factory()->create(['name_ar' => 'الهيشان والتقصف', 'name_en' => 'Frizz & Split Ends']),
        'removal' => SkinConcern::factory()->create(['name_ar' => 'إزالة الشعر', 'name_en' => 'Hair Removal']),
        'lashes' => SkinConcern::factory()->create(['name_ar' => 'تقوية الرموش والحواجب', 'name_en' => 'Lash & Brow Strengthening']),
    ];

    $serum = Product::factory()->create();
    $serum->categories()->sync([$skinRoot->id]);
    $serum->skinTypes()->sync([$types['dry_skin']->id]);
    $serum->skinConcerns()->sync([$concerns['acne']->id]);

    $shampooProduct = Product::factory()->create();
    $shampooProduct->categories()->sync([$shampoo->id]);
    $shampooProduct->skinTypes()->sync([$types['all_skin']->id]);
    $shampooProduct->skinConcerns()->sync([$concerns['frizz']->id, $concerns['acne']->id]);

    $lotion = Product::factory()->create();
    $lotion->categories()->sync([$bodyRoot->id]);

    return compact('types', 'concerns', 'serum', 'shampooProduct', 'lotion');
}

test('split-hair preview changes nothing', function () {
    $c = hairSplitCatalog();

    $this->artisan('catalog:split-hair')->assertSuccessful();

    expect($c['types']['all_hair']->fresh()->target)->toBe('skin')
        ->and($c['shampooProduct']->fresh()->product_type)->toBe('skin');
});

test('split-hair --apply marks hair values and product types', function () {
    $c = hairSplitCatalog();

    $this->artisan('catalog:split-hair --apply')->assertSuccessful();

    expect($c['types']['all_hair']->fresh()->target)->toBe('hair')
        ->and($c['types']['color']->fresh()->target)->toBe('hair')
        ->and($c['types']['dry_skin']->fresh()->target)->toBe('skin')
        ->and($c['concerns']['frizz']->fresh()->target)->toBe('hair')
        ->and($c['concerns']['removal']->fresh()->target)->toBe('skin')
        ->and($c['concerns']['lashes']->fresh()->target)->toBe('skin')
        ->and($c['serum']->fresh()->product_type)->toBe('skin')
        ->and($c['shampooProduct']->fresh()->product_type)->toBe('hair')
        ->and($c['lotion']->fresh()->product_type)->toBe('body');

    // Without --fix the product values stay as they were.
    expect($c['shampooProduct']->skinTypes()->pluck('skin_types.id')->all())->toBe([$c['types']['all_skin']->id]);
});

test('split-hair --apply --fix moves wrong values off products', function () {
    $c = hairSplitCatalog();

    $this->artisan('catalog:split-hair --apply --fix')->assertSuccessful();

    $shampoo = $c['shampooProduct']->fresh();
    expect($shampoo->skinTypes()->pluck('skin_types.id')->all())->toBe([$c['types']['all_hair']->id])
        ->and($shampoo->skinConcerns()->pluck('skin_concerns.id')->all())->toBe([$c['concerns']['frizz']->id])
        ->and($c['serum']->skinConcerns()->pluck('skin_concerns.id')->all())->toBe([$c['concerns']['acne']->id]);
});

test('filters and quiz options split skin and hair', function () {
    $c = hairSplitCatalog();
    $this->artisan('catalog:split-hair --apply --fix');

    $this->getJson('/api/filters/hair-types')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $c['types']['all_hair']->id);

    $this->getJson('/api/filters/skin-types?target=skin')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $c['types']['dry_skin']->id);

    $this->getJson('/api/filters/hair-concerns')->assertOk()
        ->assertJsonPath('data.0.id', $c['concerns']['frizz']->id);

    $quiz = $this->actingAs(User::factory()->create())->getJson('/api/beauty-questionnaire')->assertOk();
    expect(collect($quiz->json('data.hairTypes'))->pluck('id')->all())->toContain($c['types']['all_hair']->id)
        ->and(collect($quiz->json('data.skinTypes'))->pluck('id')->all())->not->toContain($c['types']['all_hair']->id)
        ->and(collect($quiz->json('data.hairConcerns'))->pluck('id')->all())->toBe([$c['concerns']['frizz']->id]);
});

test('product list filters by productType and splits attributes', function () {
    $c = hairSplitCatalog();
    $this->artisan('catalog:split-hair --apply --fix');

    $response = $this->getJson('/api/products?productType=hair')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $c['shampooProduct']->id)
        ->assertJsonPath('data.0.productType', 'hair');

    expect($response->json('data.0.skinTypes'))->toBe([])
        ->and(collect($response->json('data.0.hairTypes'))->pluck('id')->all())->toBe([$c['types']['all_hair']->id]);
});

test('hair quiz saves its half of the profile and keeps the skin half', function () {
    $c = hairSplitCatalog();
    $this->artisan('catalog:split-hair --apply');
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/beauty-profile', [
        'skinTypeId' => $c['types']['dry_skin']->id,
        'skinConcernIds' => [$c['concerns']['acne']->id],
    ])->assertSuccessful();

    $this->actingAs($user)->postJson('/api/beauty-profile', [
        'hairTypeId' => $c['types']['color']->id,
        'hairConcernIds' => [$c['concerns']['frizz']->id],
    ])->assertSuccessful();

    $profile = BeautyProfile::with(['skinConcerns', 'hairConcerns'])->where('user_id', $user->id)->first();
    expect($profile->skin_type_id)->toBe($c['types']['dry_skin']->id)
        ->and($profile->hair_type_id)->toBe($c['types']['color']->id)
        ->and($profile->skinConcerns->pluck('id')->all())->toBe([$c['concerns']['acne']->id])
        ->and($profile->hairConcerns->pluck('id')->all())->toBe([$c['concerns']['frizz']->id]);
});

test('admin can set target and product type', function () {
    $admin = Admin::factory()->create();
    \Laravel\Sanctum\Sanctum::actingAs($admin, ['*']);

    $this->postJson('/api/admin/skin-types', ['name_ar' => 'شعر مجعد', 'name_en' => 'Curly', 'target' => 'hair'])
        ->assertSuccessful()
        ->assertJsonPath('data.target', 'hair');

    $this->getJson('/api/admin/skin-types/select?target=hair')->assertOk()
        ->assertJsonCount(1, 'data');
    $this->getJson('/api/admin/skin-types/select?target=skin')->assertOk()
        ->assertJsonCount(0, 'data');
});
