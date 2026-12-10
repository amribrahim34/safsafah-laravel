<?php

use App\Models\ActiveIngredient;
use App\Models\Blog;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\SkinConcern;
use App\Models\SlugRedirect;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['scout.driver' => 'null']);
});

function productWithSlug(string $en, string $ar = 'منتج-تجريبي'): Product
{
    return Product::factory()->create(['slug_en' => $en, 'slug_ar' => $ar]);
}

test('history stores only the owner, never a destination, so it cannot chain', function () {
    expect(Schema::hasColumns('slug_redirects', ['entity_type', 'entity_id', 'old_slug']))->toBeTrue()
        ->and(Schema::hasColumn('slug_redirects', 'new_slug'))->toBeFalse()
        ->and(Schema::hasColumn('slug_redirects', 'target'))->toBeFalse();
});

test('after four renames every old slug resolves in one step to the current slug', function () {
    $product = productWithSlug('a');

    foreach (['b', 'c', 'd'] as $next) {
        $product->update(['slug_en' => $next]);
    }

    expect(SlugRedirect::where('entity_id', $product->id)->pluck('old_slug')->sort()->values()->all())
        ->toBe(['a', 'b', 'c']);

    foreach (['a', 'b', 'c', 'd'] as $slug) {
        $this->getJson("/api/products/{$slug}")
            ->assertOk()
            ->assertJsonPath('data.id', $product->id)
            ->assertJsonPath('data.slugEn', 'd');
    }

    // A fifth rename needs no rewriting of earlier rows: they all follow to the newest slug.
    $product->update(['slug_en' => 'e']);

    foreach (['a', 'b', 'c', 'd', 'e'] as $slug) {
        $this->getJson("/api/products/{$slug}")->assertOk()->assertJsonPath('data.slugEn', 'e');
    }
});

test('both language slugs are tracked and the mobile API resolves them too', function () {
    $product = productWithSlug('old-en', 'قديم');

    $product->update(['slug_en' => 'new-en', 'slug_ar' => 'جديد']);

    expect(SlugRedirect::where('old_slug', 'old-en')->value('locale'))->toBe('en')
        ->and(SlugRedirect::where('old_slug', 'قديم')->value('locale'))->toBe('ar');

    $this->getJson('/api/products/'.rawurlencode('قديم'))->assertOk()->assertJsonPath('data.slugAr', 'جديد');
    $this->getJson('/api/app/products/old-en')->assertOk()->assertJsonPath('data.slugEn', 'new-en');
});

test('renaming back to an old slug removes it from history so it cannot redirect to itself', function () {
    $product = productWithSlug('a');

    $product->update(['slug_en' => 'b']);
    $product->update(['slug_en' => 'a']);

    expect(SlugRedirect::where('old_slug', 'a')->exists())->toBeFalse()
        ->and(SlugRedirect::where('old_slug', 'b')->where('entity_id', $product->id)->exists())->toBeTrue();

    $this->getJson('/api/products/a')->assertOk()->assertJsonPath('data.slugEn', 'a');
    $this->getJson('/api/products/b')->assertOk()->assertJsonPath('data.slugEn', 'a');
});

test('saving without changing the slug writes no history', function () {
    $product = productWithSlug('stable');

    $product->update(['price' => 123]);
    $product->update(['slug_en' => 'stable']);

    expect(SlugRedirect::count())->toBe(0);
});

test('a live slug always wins over a history row', function () {
    $current = productWithSlug('taken', 'مأخوذ');
    $other = productWithSlug('other', 'اخر');

    SlugRedirect::create(['entity_type' => 'products', 'entity_id' => $other->id, 'old_slug' => 'taken']);

    $this->getJson('/api/products/taken')->assertOk()->assertJsonPath('data.id', $current->id);
});

test('unknown slugs and slugs of deleted products return 404', function () {
    $product = productWithSlug('gone');
    $product->update(['slug_en' => 'gone-2']);
    $product->delete();

    $this->getJson('/api/products/gone')->assertNotFound();
    $this->getJson('/api/products/never-existed')->assertNotFound();
});

test('a slug that merely starts with digits does not match a product id', function () {
    $product = productWithSlug('real-product');

    $this->getJson("/api/products/{$product->id}-some-old-name")->assertNotFound();
    $this->getJson("/api/products/{$product->id}")->assertOk();
});

test('the generator never hands out a slug another product retired', function () {
    $first = productWithSlug('cleanser');
    $first->update(['slug_en' => 'cleanser-new']);

    expect(unique_slug('products', 'Cleanser', null, 'slug_en'))->toBe('cleanser-2');
    // The product that owned it may take it back.
    expect(unique_slug('products', 'Cleanser', $first->id, 'slug_en'))->toBe('cleanser');
});

test('brand and category old slugs resolve to the current record', function () {
    $brand = Brand::factory()->create(['slug' => 'old-brand']);
    $brand->update(['slug' => 'new-brand']);

    $category = Category::factory()->create(['slug' => 'old-cat']);
    $category->update(['slug' => 'new-cat']);

    $this->getJson('/api/brands/old-brand')->assertOk()->assertJsonPath('data.brand.slug', 'new-brand');
    $this->getJson('/api/categories/old-cat')->assertOk()->assertJsonPath('data.category.slug', 'new-cat');
    $this->getJson('/api/brands/nope')->assertNotFound();
    $this->getJson('/api/categories/nope')->assertNotFound();
});

test('blog old slug resolves, but only for published posts', function () {
    $blog = Blog::factory()->published(now()->subHour())->create(['slug' => 'old-post']);
    $blog->update(['slug' => 'new-post']);

    $draft = Blog::factory()->draft()->create(['slug' => 'old-draft']);
    $draft->update(['slug' => 'new-draft']);

    $this->getJson('/api/blogs/old-post')->assertOk()->assertJsonPath('data.slug', 'new-post');
    $this->getJson('/api/blogs/old-draft')->assertNotFound();
});

test('ingredient and concern landing pages resolve old slugs to the current ones', function () {
    $ingredient = ActiveIngredient::factory()->create(['slug_en' => 'old-ing', 'slug_ar' => 'قديم-مكون', 'is_active' => true]);
    $ingredient->update(['slug_en' => 'new-ing']);

    $concern = SkinConcern::factory()->create(['slug_en' => 'old-concern', 'slug_ar' => 'قديم-مشكلة', 'is_active' => true]);
    $concern->update(['slug_en' => 'new-concern']);

    $this->getJson('/api/active-ingredients/old-ing')->assertOk()->assertJsonPath('data.activeIngredient.slugEn', 'new-ing');
    $this->getJson('/api/skin-concerns/old-concern')->assertOk()->assertJsonPath('data.skinConcern.slugEn', 'new-concern');

    $ingredient->update(['is_active' => false]);
    $this->getJson('/api/active-ingredients/old-ing')->assertNotFound();
});
