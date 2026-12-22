<?php

use App\Models\ActiveIngredient;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Services\Admin\ProductService as AdminProductService;
use App\Services\Admin\SkinConcernService;
use Laravel\Scout\Builder;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\NullEngine;
use function Pest\Laravel\getJson;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/** Behaves like Algolia where it matters here: 20 hits unless asked for more, in relevance order. */
class FakeSearchEngine extends NullEngine
{
    /** Matching ids, best match first. */
    public array $ranked = [];

    public ?string $query = null;

    public array $options = [];

    /** Last document sent to the index, by product id. */
    public array $indexed = [];

    public function update($models)
    {
        foreach ($models as $model) {
            $this->indexed[$model->getKey()] = $model->toSearchableArray();
        }
    }

    public function search(Builder $builder)
    {
        $this->query = $builder->query;
        $this->options = $builder->options;

        return ['hits' => array_slice($this->ranked, 0, $builder->limit ?? 20)];
    }

    public function mapIds($results)
    {
        return collect($results['hits']);
    }
}

beforeEach(function () {
    $this->engine = new FakeSearchEngine;
    app(EngineManager::class)->extend('fake', fn () => $this->engine);
    config(['scout.driver' => 'fake']);
});

function searchIds(string $query, string $extra = ''): array
{
    return collect(getJson('/api/products?searchQuery=' . urlencode($query) . $extra)->assertOk()->json('data'))
        ->pluck('id')->all();
}

test('search returns every match, not only the first 20', function () {
    $this->engine->ranked = Product::factory()->count(25)->create()->pluck('id')->all();

    getJson('/api/products?searchQuery=serum&limit=10&page=3')
        ->assertOk()
        ->assertJsonPath('meta.total', 25)
        ->assertJsonCount(5, 'data');
});

test('a filter keeps matches ranked below the first 20', function () {
    $products = Product::factory()->count(25)->create();
    $this->engine->ranked = $products->pluck('id')->all();
    $brandId = $products->last()->brand_id;

    expect(searchIds('serum', "&brandIds[]={$brandId}"))->toBe([$products->last()->id]);
});

test('search results keep the relevance order, not newest first', function () {
    $old = Product::factory()->create(['updated_at' => now()->subDays(3)]);
    $new = Product::factory()->create(['updated_at' => now()]);
    $middle = Product::factory()->create(['updated_at' => now()->subDay()]);
    $this->engine->ranked = [$old->id, $new->id, $middle->id];

    expect(searchIds('serum'))->toBe([$old->id, $new->id, $middle->id]);
});

test('a search with no hits returns an empty page', function () {
    Product::factory()->create();

    expect(searchIds('nothing'))->toBe([]);
});

test('browsing without a search stays newest first', function () {
    $old = Product::factory()->create(['updated_at' => now()->subDay()]);
    $new = Product::factory()->create(['updated_at' => now()]);

    expect(collect(getJson('/api/products')->json('data'))->pluck('id')->all())->toBe([$new->id, $old->id]);
});

test('arabic digits and spellings of millilitre are normalised before searching', function (string $typed, string $sent) {
    searchIds($typed);

    expect($this->engine->query)->toBe($sent);
})->with([
    ['سنتيلا ٣٠', 'سنتيلا 30'],
    ['سنتيلا ۳۰', 'سنتيلا 30'],
    ['امبول سنتيلا 30 مللي', 'امبول سنتيلا 30 مل'],
    ['سنتيلا ٣٠ملي', 'سنتيلا 30مل'],
    ['تونر 100 ملليلتر', 'تونر 100 مل'],
    ['تونر 100 مللي لتر', 'تونر 100 مل'],
    ['ملين للبشرة', 'ملين للبشرة'],
    ['كريم مليلا', 'كريم مليلا'],
]);

test('one unmatched word does not empty the results', function () {
    searchIds('امبول سنتيلا');

    expect($this->engine->options)->toMatchArray(['removeWordsIfNoResults' => 'allOptional']);
});

test('a new product is indexed with its categories and ingredients', function () {
    $category = Category::factory()->create();
    $ingredient = ActiveIngredient::factory()->create();

    $product = app(AdminProductService::class)->createProduct([
        'name_ar' => 'سيرم',
        'name_en' => 'Serum',
        'brand_id' => Brand::factory()->create()->id,
        'price' => 100,
        'category_ids' => [$category->id],
        'active_ingredients' => [$ingredient->id],
    ]);

    expect(array_column($this->engine->indexed[$product->id]['categories'], 'id'))->toBe([$category->id])
        ->and(array_column($this->engine->indexed[$product->id]['active_ingredients'], 'id'))->toBe([$ingredient->id]);
});

test('changing only the categories of a product re-indexes it', function () {
    $product = Product::factory()->create();
    $category = Category::factory()->create();

    app(AdminProductService::class)->updateProduct($product->id, ['category_ids' => [$category->id]]);

    expect(array_column($this->engine->indexed[$product->id]['categories'], 'id'))->toBe([$category->id]);
});

test('renaming a brand re-indexes its products', function () {
    $product = Product::factory()->create();

    $product->brand->update(['name_en' => 'Renamed']);

    expect($this->engine->indexed[$product->id]['brand']['name_en'])->toBe('Renamed');
});

test('renaming or deleting an ingredient re-indexes its products', function () {
    $product = Product::factory()->create();
    $ingredient = ActiveIngredient::factory()->create();
    $product->activeIngredients()->attach($ingredient);

    $ingredient->update(['name_en' => 'Renamed']);
    expect($this->engine->indexed[$product->id]['active_ingredients'][0]['name_en'])->toBe('Renamed');

    $ingredient->delete();
    expect($this->engine->indexed[$product->id]['active_ingredients'])->toBe([]);
});

test('attaching and detaching products from a concern page re-indexes them', function () {
    [$kept, $dropped] = Product::factory()->count(2)->create();
    $service = app(SkinConcernService::class);
    $concern = $service->createSkinConcern(['name_ar' => 'حبوب', 'name_en' => 'Acne', 'product_ids' => [$dropped->id]]);

    expect($this->engine->indexed[$dropped->id]['skin_concerns'])->toHaveCount(1);

    $service->updateSkinConcern($concern->id, ['product_ids' => [$kept->id]]);

    expect($this->engine->indexed[$kept->id]['skin_concerns'])->toHaveCount(1)
        ->and($this->engine->indexed[$dropped->id]['skin_concerns'])->toBe([]);
});
