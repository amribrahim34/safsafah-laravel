<?php

use App\Models\Admin;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Support\ProductSeoTitle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function seoProduct(array $attributes = []): Product
{
    return Product::factory()->create(array_merge([
        'name_ar' => 'سيرافي كريم مرطب للوجه والجسم 454 مل',
        'seo_name_ar' => 'سيرافي كريم مرطب',
        'seo_name_en' => 'CeraVe Cream',
    ], $attributes));
}

test('the page title is both short names and the size, with the brand suffix when it fits', function () {
    expect(ProductSeoTitle::title(seoProduct()))->toBe('سيرافي كريم مرطب CeraVe Cream 454 مل | صفصافة');
});

test('the suffix is dropped when it would pass 60 characters', function () {
    $title = ProductSeoTitle::title(seoProduct(['seo_name_en' => 'CeraVe Moisturising Cream For Dry Skin']));

    expect($title)->toBe('سيرافي كريم مرطب CeraVe Moisturising Cream For Dry Skin 454 مل');
});

test('there is no SEO title while either short name is missing', function (string $field) {
    $product = seoProduct([$field => null]);

    expect(ProductSeoTitle::title($product))->toBeNull()
        ->and(ProductSeoTitle::finalTitle($product))->toBe('سيرافي كريم مرطب للوجه والجسم 454 مل | صفصافة')
        ->and(ProductSeoTitle::merchantTitle($product))->toBeNull();
})->with(['seo_name_ar', 'seo_name_en']);

test('sizes are read from the end of the Arabic name', function (string $name, string $size) {
    expect(ProductSeoTitle::size($name))->toBe($size);
})->with([
    ['سيروم 30 مل', '30 مل'],
    ['جل 300 جم', '300 جم'],
    ['لاصقات 24 قطعة', '24 قطعة'],
    ['باد 60 باد', '60 باد'],
    ['طقم سيروم (2 × 30 مل)', '2 × 30 مل'],
    ['فلويد SPF 50+ درجة 02', ''],
]);

test('the merchant title adds the benefit phrase before the size', function () {
    expect(ProductSeoTitle::merchantTitle(seoProduct()))->toBe('سيرافي كريم مرطب CeraVe Cream للوجه والجسم 454 مل');
});

test('the benefit phrase is still found when the short name is not the start of the full one', function () {
    $product = seoProduct([
        'name_ar' => 'كوزركس غسول يومي بحمض الساليسيليك لتنقية البشرة 150 مل',
        'seo_name_ar' => 'كوزركس غسول ساليسيليك',
        'seo_name_en' => 'COSRX Cleanser',
    ]);

    expect(ProductSeoTitle::merchantTitle($product))
        ->toBe('كوزركس غسول ساليسيليك COSRX Cleanser بحمض الساليسيليك لتنقية البشرة 150 مل');
});

test('a long merchant title loses benefit words, never the names or the size', function () {
    $product = seoProduct(['name_ar' => 'سيرافي كريم مرطب '.str_repeat('للبشرة الجافة ', 15).'454 مل']);
    $title = ProductSeoTitle::merchantTitle($product);

    expect(mb_strlen($title))->toBeLessThanOrEqual(150)
        ->and($title)->toStartWith('سيرافي كريم مرطب CeraVe Cream ')
        ->and($title)->toEndWith(' 454 مل')
        ->and($title)->toMatch('/(للبشرة|الجافة) 454 مل$/u');
});

describe('the API', function () {
    beforeEach(fn () => Sanctum::actingAs(Admin::factory()->create(), ['*']));

    function seoPayload(array $overrides = []): array
    {
        return array_merge([
            'name_ar' => 'سيرافي كريم مرطب 454 مل',
            'name_en' => 'CeraVe Cream 454ml',
            'price' => 250,
            'brand_id' => Brand::factory()->create()->id,
            'category_ids' => [Category::factory()->create()->id],
        ], $overrides);
    }

    test('the fields are saved, returned with the final title, and cleared with an empty value', function () {
        $response = $this->postJson('/api/admin/products', seoPayload([
            'seo_name_ar' => 'سيرافي كريم مرطب',
            'seo_name_en' => 'CeraVe Cream',
            'meta_description_ar' => 'وصف قصير',
        ]))->assertCreated()
            ->assertJsonPath('data.seo_name_en', 'CeraVe Cream')
            ->assertJsonPath('data.meta_description_ar', 'وصف قصير')
            ->assertJsonPath('seo.page_title_ar', 'سيرافي كريم مرطب CeraVe Cream 454 مل | صفصافة')
            ->assertJsonPath('seo.page_title_length', mb_strlen('سيرافي كريم مرطب CeraVe Cream 454 مل | صفصافة'))
            ->assertJsonPath('seo.duplicate_product_ids', []);
        $id = $response->json('data.id');

        $this->getJson("/api/products/{$id}")
            ->assertJsonPath('data.seoTitleAr', 'سيرافي كريم مرطب CeraVe Cream 454 مل | صفصافة')
            ->assertJsonPath('data.seoNameEn', 'CeraVe Cream')
            ->assertJsonPath('data.metaDescriptionAr', 'وصف قصير');

        $this->putJson("/api/admin/products/{$id}", seoPayload(['seo_name_en' => '']))
            ->assertOk()
            ->assertJsonPath('data.seo_name_en', null)
            ->assertJsonPath('data.seo_name_ar', 'سيرافي كريم مرطب');

        $this->getJson("/api/products/{$id}")->assertJsonPath('data.seoTitleAr', null);
    });

    test('a title shared with another product is reported', function () {
        $other = seoProduct(['name_ar' => 'سيرافي كريم مرطب 454 مل']);
        $product = seoProduct(['name_ar' => 'شيء آخر 454 مل']);

        $this->getJson("/api/admin/products/{$product->id}")
            ->assertJsonPath('seo.duplicate_product_ids', [$other->id]);
    });

    test('changing only an SEO field moves updated_at, which the sitemap uses as lastmod', function (string $field) {
        $product = seoProduct(['updated_at' => now()->subWeek()]);
        $product->categories()->sync([Category::factory()->create()->id]);

        $this->putJson("/api/admin/products/{$product->id}", [
            'name_ar' => $product->name_ar,
            'name_en' => $product->name_en,
            'price' => $product->price,
            'brand_id' => $product->brand_id,
            'category_ids' => $product->categories->pluck('id')->all(),
            $field => 'قيمة جديدة',
        ])->assertOk();

        expect($product->fresh()->updated_at->isToday())->toBeTrue()
            ->and($product->fresh()->slug_ar)->toBe($product->slug_ar);
    })->with(['seo_name_ar', 'seo_name_en', 'meta_description_ar']);
});
