<?php

use App\Models\Category;
use App\Models\Product;
use App\Support\GiftSearch;
use Laravel\Scout\Builder;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\NullEngine;

use function Pest\Laravel\getJson;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

class RecordingSearchEngine extends NullEngine
{
    public array $ranked = [];

    public array $queries = [];

    public function search(Builder $builder)
    {
        $this->queries[] = $builder->query;

        return ['hits' => $this->ranked];
    }

    public function mapIds($results)
    {
        return collect($results['hits']);
    }
}

beforeEach(function () {
    $this->engine = new RecordingSearchEngine;
    app(EngineManager::class)->extend('recording', fn () => $this->engine);
    config(['scout.driver' => 'recording']);
});

function found(string $query): array
{
    return collect(getJson('/api/products?searchQuery='.urlencode($query))->assertOk()->json('data'))->pluck('id')->sort()->values()->all();
}

it('reads box, kit and gift words as the same request', function (string $query, ?string $rest) {
    expect(GiftSearch::rest($query))->toBe($rest);
})->with([
    ['بوكس', ''], ['البوكسات', ''], ['أطقم', ''], ['اطقم', ''], ['هدية لماما', ''], ['gift set', ''],
    ['بوكس سيرافي', 'سيرافي'], ['Snail Kit', 'Snail'], ['بوستر', null], ['سيرم', null], ['sunset cream', null],
]);

it('answers a box search from the sets category without asking the engine about "بوكس"', function () {
    $category = Category::factory()->create(['name_ar' => GiftSearch::CATEGORY_NAME_AR]);
    [$set, $other] = Product::factory()->count(2)->create();
    $booster = Product::factory()->create(['name_ar' => 'بوستر', 'name_en' => 'Booster']);
    $set->categories()->attach($category);
    $this->engine->ranked = [$booster->id];

    expect(found('بوكس'))->toBe([$set->id])
        ->and($this->engine->queries)->toBe([]);

    // The booster search itself is untouched.
    expect(found('بوستر'))->toBe([$booster->id])
        ->and($this->engine->queries)->toBe(['بوستر']);
});

it('narrows the sets by the other words', function () {
    $category = Category::factory()->create(['name_ar' => GiftSearch::CATEGORY_NAME_AR]);
    [$cosrx, $anua] = Product::factory()->count(2)->create();
    $cosrx->categories()->attach($category);
    $anua->categories()->attach($category);
    $this->engine->ranked = [$cosrx->id];

    expect(found('طقم كوزركس'))->toBe([$cosrx->id])
        ->and($this->engine->queries)->toBe(['كوزركس']);
});

it('searches as before in a store without the category', function () {
    $product = Product::factory()->create();
    $this->engine->ranked = [$product->id];

    expect(found('بوكس'))->toBe([$product->id]);
});
