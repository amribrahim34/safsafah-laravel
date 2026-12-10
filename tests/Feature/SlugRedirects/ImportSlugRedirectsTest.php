<?php

use App\Models\Product;
use App\Models\SlugRedirect;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['scout.driver' => 'null']);
});

function importProduct(string $en, string $ar = 'منتج-تجريبي'): Product
{
    return Product::factory()->create(['slug_en' => $en, 'slug_ar' => $ar]);
}

function redirectCsv(array $rows): string
{
    $path = tempnam(sys_get_temp_dir(), 'redir');
    $fh = fopen($path, 'w');
    fputcsv($fh, ['locale', 'old_slug', 'new_slug', 'product_id'], ',', '"', '');
    foreach ($rows as $row) {
        fputcsv($fh, $row, ',', '"', '');
    }
    fclose($fh);

    return $path;
}

test('import command adds redirects, skips unsafe rows and is idempotent', function () {
    $product = importProduct('current-en', 'الحالي');
    $liveOther = importProduct('live-other', 'حي-اخر');

    $path = redirectCsv([
        ['en', 'retired-en', 'current-en', $product->id],
        ['ar', 'قديم-عربي', 'الحالي', $product->id],
        ['en', 'current-en', 'current-en', $product->id],   // already the live slug
        ['en', 'live-other', 'current-en', $product->id],   // belongs to another live product
        ['en', 'ghost', 'x', 999999],                       // product does not exist
    ]);

    $this->artisan('slugs:import-redirects', ['path' => $path, '--dry-run' => true])->assertSuccessful();
    expect(SlugRedirect::count())->toBe(0);

    $this->artisan('slugs:import-redirects', ['path' => $path])->assertSuccessful();

    expect(SlugRedirect::where('entity_id', $product->id)->pluck('old_slug')->sort()->values()->all())
        ->toBe(collect(['retired-en', 'قديم-عربي'])->sort()->values()->all())
        ->and(SlugRedirect::where('old_slug', 'live-other')->exists())->toBeFalse();

    $this->artisan('slugs:import-redirects', ['path' => $path])->assertSuccessful();
    expect(SlugRedirect::count())->toBe(2);

    $this->getJson('/api/products/retired-en')->assertOk()->assertJsonPath('data.id', $product->id);
    $this->getJson('/api/products/live-other')->assertOk()->assertJsonPath('data.id', $liveOther->id);

    @unlink($path);
});

test('import command rejects a file without the required columns', function () {
    $path = tempnam(sys_get_temp_dir(), 'bad');
    file_put_contents($path, "foo,bar\n1,2\n");

    $this->artisan('slugs:import-redirects', ['path' => $path])->assertFailed();

    @unlink($path);
});

test('the shipped redirect CSV is importable', function () {
    $this->artisan('slugs:import-redirects', ['--dry-run' => true])->assertSuccessful();
});
