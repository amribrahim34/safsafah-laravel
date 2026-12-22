<?php

use App\Models\ActiveIngredient;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductMedia;
use App\Models\SkinConcern;
use App\Models\SkinType;
use App\Services\Feeds\GoogleMerchantFeedService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['scout.driver' => 'null']);

    $this->defaultFeedDir = config('feeds.google_merchant.storage_directory');
    $this->tempFeedDir = sys_get_temp_dir().'/safsafah-feeds-test-'.uniqid('', true);
    File::ensureDirectoryExists($this->tempFeedDir);

    config([
        'feeds.google_merchant.storage_directory' => $this->tempFeedDir,
        'feeds.google_merchant.frontend_url' => 'https://safsafah.com',
        'feeds.google_merchant.asset_url' => 'https://api.safsafah.com',
    ]);
});

afterEach(function () {
    Carbon::setTestNow();
    if (isset($this->tempFeedDir) && File::isDirectory($this->tempFeedDir)) {
        File::deleteDirectory($this->tempFeedDir);
    }
});

function parseFeedXml(string $xml): SimpleXMLElement
{
    $previous = libxml_use_internal_errors(true);
    libxml_clear_errors();

    $parsed = simplexml_load_string($xml);
    $errors = libxml_get_errors();

    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    expect($errors)->toBeEmpty()
        ->and($parsed)->toBeInstanceOf(SimpleXMLElement::class);

    return $parsed;
}

test('generates valid English and Arabic Google Merchant XML feeds with expected attributes and Egypt-only shipping', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-29 12:00:00', 'UTC'));

    $skincare = Category::factory()->create([
        'name_en' => 'Skincare',
        'name_ar' => 'العناية بالبشرة',
        'slug' => 'skincare',
    ]);

    $cleansing = Category::factory()->create([
        'name_en' => 'Cleansing',
        'name_ar' => 'تنظيف',
        'slug' => 'cleansing',
        'parent_id' => $skincare->id,
    ]);

    $haircare = Category::factory()->create([
        'name_en' => 'Haircare',
        'name_ar' => 'العناية بالشعر',
        'slug' => 'haircare',
    ]);

    $brand = Brand::factory()->create([
        'name_en' => 'Vichy & Co',
        'name_ar' => 'فيشي',
        'slug' => 'vichy',
    ]);

    // 1. Product with active discount, Quill HTML &nbsp; description, brand, and SKU
    $discountedProduct = Product::factory()->create([
        'sku' => 'VICHY-200',
        'brand_id' => $brand->id,
        'name_en' => 'Vichy Normaderm Gel Cleanser & Toner 200ml',
        'name_ar' => 'فيشي نورماديرم غسول جل 200 مل',
        'slug_en' => 'vichy-normaderm-gel-cleanser-200ml',
        'slug_ar' => 'فيشي-نورماديرم-غسول-جل-200-مل',
        'description_en' => '<p><strong>Deep&nbsp;cleansing&nbsp;gel</strong></p><p>With&nbsp;Salicylic&nbsp;&amp;&nbsp;Zinc.</p>',
        'description_ar' => '<p><strong>غسول&nbsp;عميق</strong></p><p>للبشرة&nbsp;الدهنية.</p>',
        'price' => 800.00,
        'discount' => 80.00,
        'discount_starts_at' => Carbon::parse('2026-06-07 15:00:00', 'UTC'),
        'discount_ends_at' => Carbon::parse('2027-01-01 01:59:59', 'UTC'),
        'image' => 'products/vichy-normaderm.png',
    ]);
    $discountedProduct->categories()->attach($cleansing->id);

    // 2. Product without a brand, without SKU (uses P{id}), empty description (falls back to title), price = 1999.99
    $noBrandUnderThreshold = Product::factory()->create([
        'sku' => null,
        'brand_id' => null,
        'name_en' => 'NO BRAND HYDRATING SERUM',
        'name_ar' => 'سيروم مرطب بدون علامة',
        'slug_en' => 'no-brand-hydrating-serum',
        'slug_ar' => 'سيروم-مرطب-بدون-علامة',
        'description_en' => '',
        'description_ar' => '   ',
        'price' => 1999.99,
        'discount' => null,
        'discount_starts_at' => null,
        'discount_ends_at' => null,
        'image' => 'products/hydrating-serum.png',
    ]);
    $noBrandUnderThreshold->categories()->attach($skincare->id);

    // 3. Product at exact free-shipping threshold (2000.00), in Haircare category, with expired discount
    $freeShippingProduct = Product::factory()->create([
        'sku' => 'HAIR-2000',
        'brand_id' => $brand->id,
        'name_en' => 'Repair Hair Mask',
        'name_ar' => 'ماسك إصلاح الشعر',
        'slug_en' => 'repair-hair-mask',
        'slug_ar' => 'ماسك-إصلاح-الشعر',
        'description_en' => '<p>Nourishing mask</p>',
        'description_ar' => '<p>ماسك مغذي</p>',
        'price' => 2000.00,
        'discount' => 200.00,
        'discount_starts_at' => Carbon::parse('2026-01-01 00:00:00', 'UTC'),
        'discount_ends_at' => Carbon::parse('2026-02-01 00:00:00', 'UTC'),
        'image' => 'products/repair-hair-mask.png',
    ]);
    $freeShippingProduct->categories()->attach($haircare->id);

    // 4. Product with no image (must be skipped)
    $noImageProduct = Product::factory()->create([
        'sku' => 'SKIP-NO-IMG',
        'name_en' => 'Missing Image Product',
        'name_ar' => 'منتج بدون صورة',
        'slug_en' => 'missing-image-product',
        'slug_ar' => 'منتج-بدون-صورة',
        'price' => 500.00,
        'image' => null,
    ]);
    $noImageProduct->categories()->attach($skincare->id);

    // 5. Product with zero price (must be skipped)
    $zeroPriceProduct = Product::factory()->create([
        'sku' => 'SKIP-ZERO-PRICE',
        'name_en' => 'Zero Price Product',
        'name_ar' => 'منتج بسعر صفر',
        'slug_en' => 'zero-price-product',
        'slug_ar' => 'منتج-بسعر-صفر',
        'price' => 0,
        'image' => 'products/zero.png',
    ]);

    Log::spy();

    // Fetch EN feed (generated on demand)
    $enResponse = $this->get('/feeds/google-merchant/en.xml');
    $enResponse->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=utf-8')
        ->assertHeaderMissing('Set-Cookie');

    expect($enResponse->headers->has('Last-Modified'))->toBeTrue();

    $enXmlString = $enResponse->getContent();
    $enXml = parseFeedXml($enXmlString);

    expect((string) $enXml['version'])->toBe('2.0')
        ->and($enXml->getNamespaces(true))->toHaveKey('g', 'http://base.google.com/ns/1.0')
        ->and($enXml->channel->item)->toHaveCount(3);

    $enItems = [];
    foreach ($enXml->channel->item as $item) {
        $g = $item->children('http://base.google.com/ns/1.0');
        $enItems[(string) $g->id] = $g;
    }

    expect(array_keys($enItems))->toBe([
        'VICHY-200',
        'P'.$noBrandUnderThreshold->id,
        'HAIR-2000',
    ]);

    // Assertions on discounted product
    $gDiscounted = $enItems['VICHY-200'];
    expect((string) $gDiscounted->title)->toBe('Vichy Normaderm Gel Cleanser & Toner 200ml')
        ->and((string) $gDiscounted->description)->toBe('Deep cleansing gel With Salicylic & Zinc.')
        ->and((string) $gDiscounted->description)->not->toContain('&nbsp;')
        ->and((string) $gDiscounted->description)->not->toContain('<p>')
        ->and((string) $gDiscounted->link)->toBe('https://safsafah.com/en/product/vichy-normaderm-gel-cleanser-200ml')
        ->and((string) $gDiscounted->image_link)->toBe('https://api.safsafah.com/storage/products/vichy-normaderm.png')
        ->and((string) $gDiscounted->availability)->toBe('in_stock')
        ->and((string) $gDiscounted->price)->toBe('800.00 EGP')
        ->and((string) $gDiscounted->sale_price)->toBe('720.00 EGP')
        ->and((string) $gDiscounted->sale_price_effective_date)->toBe('2026-06-07T18:00:00+03:00/2027-01-01T03:59:59+02:00')
        ->and((string) $gDiscounted->brand)->toBe('Vichy & Co')
        ->and((string) $gDiscounted->condition)->toBe('new')
        ->and((string) $gDiscounted->identifier_exists)->toBe('no')
        ->and(isset($gDiscounted->mpn))->toBeFalse()
        ->and((string) $gDiscounted->google_product_category)->toBe('Health & Beauty > Personal Care > Cosmetics > Skin Care > Facial Cleansers')
        ->and((string) $gDiscounted->product_type)->toBe('Skincare > Cleansing')
        ->and((string) $gDiscounted->ships_from_country)->toBe('EG')
        ->and((string) $gDiscounted->shipping->country)->toBe('EG')
        ->and((string) $gDiscounted->shipping->service)->toBe('Standard')
        ->and((string) $gDiscounted->shipping->price)->toBe('50.00 EGP')
        ->and((string) $gDiscounted->shipping->min_handling_time)->toBe('1')
        ->and((string) $gDiscounted->shipping->max_handling_time)->toBe('2')
        ->and((string) $gDiscounted->shipping->min_transit_time)->toBe('2')
        ->and((string) $gDiscounted->shipping->max_transit_time)->toBe('5');

    // Assertions on product without brand, 1999.99 shipping boundary, empty description fallback, all-caps title normalization
    $gNoBrand = $enItems['P'.$noBrandUnderThreshold->id];
    expect((string) $gNoBrand->title)->toBe('No Brand Hydrating Serum')
        ->and((string) $gNoBrand->description)->toBe('No Brand Hydrating Serum')
        ->and(isset($gNoBrand->brand))->toBeFalse()
        ->and((string) $gNoBrand->identifier_exists)->toBe('no')
        ->and((string) $gNoBrand->price)->toBe('1999.99 EGP')
        ->and((string) $gNoBrand->shipping->price)->toBe('50.00 EGP');

    // Assertions on 2000.00 free shipping threshold, Haircare mapping, expired discount omitted
    $gFreeShipping = $enItems['HAIR-2000'];
    expect((string) $gFreeShipping->price)->toBe('2000.00 EGP')
        ->and(isset($gFreeShipping->sale_price))->toBeFalse()
        ->and(isset($gFreeShipping->sale_price_effective_date))->toBeFalse()
        ->and((string) $gFreeShipping->shipping->price)->toBe('0.00 EGP')
        ->and((string) $gFreeShipping->google_product_category)->toBe('Health & Beauty > Personal Care > Hair Care');

    // Ensure XML contains only EG and only EGP
    foreach ($enItems as $g) {
        expect((string) $g->shipping->country)->toBe('EG')
            ->and((string) $g->ships_from_country)->toBe('EG')
            ->and((string) $g->price)->toEndWith(' EGP')
            ->and((string) $g->shipping->price)->toEndWith(' EGP');
    }

    expect($enXmlString)
        ->not->toMatch('/\b(USD|SAR|EUR|GBP|AED)\b/')
        ->not->toMatch('/<g:(?:country|ships_from_country)>(?!EG<\/g:)/');

    // Fetch AR feed and verify identical IDs and localized fields
    $arResponse = $this->get('/feeds/google-merchant/ar.xml');
    $arResponse->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=utf-8')
        ->assertHeaderMissing('Set-Cookie');

    $arXml = parseFeedXml($arResponse->getContent());
    expect($arXml->channel->item)->toHaveCount(3);

    $arItems = [];
    foreach ($arXml->channel->item as $item) {
        $g = $item->children('http://base.google.com/ns/1.0');
        $arItems[(string) $g->id] = $g;
    }

    expect(array_keys($arItems))->toBe(array_keys($enItems))
        ->and((string) $arItems['VICHY-200']->title)->toBe('فيشي نورماديرم غسول جل 200 مل')
        ->and((string) $arItems['VICHY-200']->description)->toBe('غسول عميق للبشرة الدهنية.')
        ->and((string) $arItems['VICHY-200']->link)->toBe('https://safsafah.com/ar/product/فيشي-نورماديرم-غسول-جل-200-مل')
        ->and((string) $arItems['VICHY-200']->brand)->toBe('فيشي')
        ->and((string) $arItems['VICHY-200']->product_type)->toBe('العناية بالبشرة > تنظيف');

    Log::shouldHaveReceived('warning')->atLeast()->twice();
});

test('shipping uses active sale price when determining free shipping threshold', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-29 12:00:00', 'UTC'));

    $product = Product::factory()->create([
        'sku' => 'SALE-BELOW-2000',
        'price' => 2200.00,
        'discount' => 300.00, // final_price = 1900.00 < 2000
        'discount_starts_at' => Carbon::parse('2026-11-01 00:00:00', 'UTC'),
        'discount_ends_at' => Carbon::parse('2026-12-31 23:59:59', 'UTC'),
        'image' => 'products/sale-below-2000.png',
    ]);

    $response = $this->get('/feeds/google-merchant/en.xml');
    $response->assertOk();

    $xml = parseFeedXml($response->getContent());
    $g = $xml->channel->item[0]->children('http://base.google.com/ns/1.0');

    expect((string) $g->price)->toBe('2200.00 EGP')
        ->and((string) $g->sale_price)->toBe('1900.00 EGP')
        ->and((string) $g->shipping->price)->toBe('50.00 EGP');
});

test('never outputs sale_price when discount is zero, negative, or exceeds price', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-29 12:00:00', 'UTC'));

    Product::factory()->create([
        'sku' => 'BAD-SALE-1',
        'price' => 500.00,
        'discount' => 0,
        'discount_starts_at' => Carbon::parse('2026-11-01 00:00:00', 'UTC'),
        'discount_ends_at' => Carbon::parse('2026-12-31 23:59:59', 'UTC'),
        'image' => 'products/p1.png',
    ]);

    Product::factory()->create([
        'sku' => 'BAD-SALE-2',
        'price' => 500.00,
        'discount' => 500.00,
        'discount_starts_at' => Carbon::parse('2026-11-01 00:00:00', 'UTC'),
        'discount_ends_at' => Carbon::parse('2026-12-31 23:59:59', 'UTC'),
        'image' => 'products/p2.png',
    ]);

    $response = $this->get('/feeds/google-merchant/en.xml');
    $response->assertOk();

    $xml = parseFeedXml($response->getContent());
    expect($xml->channel->item)->toHaveCount(2);

    foreach ($xml->channel->item as $item) {
        $g = $item->children('http://base.google.com/ns/1.0');
        expect(isset($g->sale_price))->toBeFalse()
            ->and(isset($g->sale_price_effective_date))->toBeFalse();
    }
});

test('serves cached file without re-querying products and supports If-Modified-Since 304', function () {
    Product::factory()->create([
        'sku' => 'CACHED-1',
        'price' => 300.00,
        'image' => 'products/cached.png',
    ]);

    $this->artisan('feeds:google-merchant')
        ->assertSuccessful();

    // Subsequent HTTP request reads cached XML without hitting products table
    DB::enableQueryLog();
    DB::flushQueryLog();

    $first = $this->get('/feeds/google-merchant/en.xml');
    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    $first->assertOk();
    $productQueries = collect($queries)->filter(fn ($q) => str_contains($q['query'], 'products'));
    expect($productQueries)->toBeEmpty();

    $lastModified = $first->headers->get('Last-Modified');
    expect($lastModified)->not->toBeNull();

    // Conditional request with matching If-Modified-Since returns 304 Not Modified
    $conditional = $this->get('/feeds/google-merchant/en.xml', [
        'If-Modified-Since' => $lastModified,
    ]);
    $conditional->assertStatus(304);
});

test('supports optional TSV format and rejects unsupported locales or formats', function () {
    Product::factory()->create([
        'sku' => 'TSV-1',
        'name_en' => 'TSV Cleanser',
        'slug_en' => 'tsv-cleanser',
        'price' => 450.00,
        'image' => 'products/tsv.png',
    ]);

    $tsvResponse = $this->get('/feeds/google-merchant/en.xml?format=tsv');
    $tsvResponse->assertOk()
        ->assertHeader('Content-Type', 'text/tab-separated-values; charset=utf-8');

    $lines = array_values(array_filter(explode("\n", trim($tsvResponse->getContent()))));
    expect($lines)->toHaveCount(2)
        ->and($lines[0])->toContain("id\ttitle\tdescription\tlink")
        ->and($lines[0])->toContain('shipping(country:service:price:min_handling_time:max_handling_time:min_transit_time:max_transit_time)')
        ->and($lines[1])->toContain("TSV-1\tTSV Cleanser")
        ->and($lines[1])->toContain('EG:Standard:50.00 EGP:1:2:2:5');

    $this->get('/feeds/google-merchant/fr.xml')->assertNotFound();
    $this->get('/feeds/google-merchant/en.xml?format=json')->assertStatus(400);
});

test('skips and logs products missing title or slug and validates command locale option', function () {
    $makeup = Category::factory()->create(['name_en' => 'makeup', 'slug' => 'makeup']);

    $valid = Product::factory()->create([
        'sku' => 'VALID-MAKEUP',
        'name_en' => 'Matte Lipstick',
        'slug_en' => 'matte-lipstick',
        'price' => 350.00,
        'image' => 'products/lipstick.png',
    ]);
    $valid->categories()->attach($makeup->id);

    Product::factory()->create([
        'sku' => 'NO-TITLE',
        'name_en' => '   ',
        'slug_en' => 'no-title',
        'price' => 300.00,
        'image' => 'products/no-title.png',
    ]);

    Product::factory()->create([
        'sku' => 'NO-SLUG',
        'name_en' => 'No Slug Product',
        'slug_en' => '',
        'price' => 300.00,
        'image' => 'products/no-slug.png',
    ]);

    Log::spy();

    $this->artisan('feeds:google-merchant --locale=en')
        ->assertSuccessful();

    expect(is_file("{$this->tempFeedDir}/google-merchant-en.xml"))->toBeTrue()
        ->and(is_file("{$this->tempFeedDir}/google-merchant-ar.xml"))->toBeFalse();

    $xml = parseFeedXml(file_get_contents("{$this->tempFeedDir}/google-merchant-en.xml"));
    expect($xml->channel->item)->toHaveCount(1);

    $g = $xml->channel->item[0]->children('http://base.google.com/ns/1.0');
    expect((string) $g->id)->toBe('VALID-MAKEUP')
        ->and((string) $g->google_product_category)->toBe('Health & Beauty > Personal Care > Cosmetics > Makeup');

    Log::shouldHaveReceived('warning')->twice();

    $this->artisan('feeds:google-merchant --locale=fr')
        ->assertFailed();
});

test('truncates long titles to 150 chars and descriptions to 5000 chars', function () {
    $longTitle = str_repeat('Serum ', 40); // 240 chars
    $longDescription = str_repeat('Hydration ', 600); // 6000 chars

    Product::factory()->create([
        'sku' => 'LONG-TEXT-1',
        'name_en' => $longTitle,
        'description_en' => "<p>{$longDescription}</p>",
        'price' => 150.00,
        'image' => 'products/long.png',
    ]);

    $response = $this->get('/feeds/google-merchant/en.xml');
    $response->assertOk();

    $xml = parseFeedXml($response->getContent());
    $g = $xml->channel->item[0]->children('http://base.google.com/ns/1.0');

    expect(mb_strlen((string) $g->title, 'UTF-8'))->toBeLessThanOrEqual(150)
        ->and(mb_strlen((string) $g->description, 'UTF-8'))->toBeLessThanOrEqual(5000);
});

test('artisan command is scheduled daily at 06:30 Africa/Cairo', function () {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn ($event) => str_contains((string) $event->command, 'feeds:google-merchant'));

    expect($events)->toHaveCount(1);

    $event = $events->first();
    expect($event->expression)->toBe('30 6 * * *')
        ->and($event->timezone)->toBe('Africa/Cairo');
});

test('default feed storage directory is inside public storage', function () {
    expect($this->defaultFeedDir)->toBe(storage_path('app/public/feeds'));
});

test('single-image product produces identical XML and TSV output before and after media backfill migration', function () {
    $brand = Brand::factory()->create([
        'name_en' => 'COSRX',
        'name_ar' => 'كوزركس',
    ]);
    $category = Category::factory()->create([
        'name_en' => 'Skincare',
        'name_ar' => 'العناية بالبشرة',
        'slug' => 'skincare',
    ]);

    $product = Product::factory()->create([
        'sku' => 'SINGLE-IMG-1',
        'brand_id' => $brand->id,
        'name_en' => 'Snail Mucin Essence',
        'name_ar' => 'إيسنس الحلزون',
        'slug_en' => 'snail-mucin-essence',
        'slug_ar' => 'إيسنس-الحلزون',
        'description_en' => '<p>Hydrating essence.</p>',
        'description_ar' => '<p>إيسنس مرطب.</p>',
        'price' => 950.00,
        'discount' => null,
        'discount_starts_at' => null,
        'discount_ends_at' => null,
        'image' => 'products/single.png',
    ]);
    $product->categories()->attach($category->id);

    $service = app(GoogleMerchantFeedService::class);
    $service->generate('en');

    $xmlBefore = file_get_contents($service->getFeedFilePath('en', 'xml'));
    $tsvBefore = file_get_contents($service->getFeedFilePath('en', 'tsv'));

    // Run backfill migration to create single primary product_media row
    $migration = require database_path('migrations/2026_11_30_000002_backfill_product_media_from_products_image.php');
    $migration->up();

    $service->generate('en');

    $xmlAfter = file_get_contents($service->getFeedFilePath('en', 'xml'));
    $tsvAfter = file_get_contents($service->getFeedFilePath('en', 'tsv'));

    expect($xmlAfter)->toBe($xmlBefore)
        ->and($tsvAfter)->toBe($tsvBefore);

    $xml = parseFeedXml($xmlAfter);
    $g = $xml->channel->item[0]->children('http://base.google.com/ns/1.0');
    expect((string) $g->id)->toBe('SINGLE-IMG-1')
        ->and((string) $g->image_link)->toBe('https://api.safsafah.com/storage/products/single.png')
        ->and(isset($g->additional_image_link))->toBeFalse();
});

test('multi-image product outputs up to 10 additional_image_link URLs in XML and comma-joined in TSV while excluding videos', function () {
    $product = Product::factory()->create([
        'sku' => 'MULTI-MEDIA-1',
        'name_en' => 'Multi Media Serum',
        'slug_en' => 'multi-media-serum',
        'price' => 600.00,
        'image' => 'products/10/primary.jpg',
    ]);

    ProductMedia::factory()->video()->create([
        'product_id' => $product->id,
        'path' => 'products/10/video-first.mp4',
        'sort_order' => 0,
    ]);
    ProductMedia::factory()->primary()->create([
        'product_id' => $product->id,
        'path' => 'products/10/primary.jpg',
        'sort_order' => 1,
    ]);

    // 11 secondary images + 1 more video -> only first 10 secondary images must be emitted
    for ($i = 1; $i <= 11; $i++) {
        ProductMedia::factory()->create([
            'product_id' => $product->id,
            'type' => 'image',
            'path' => "products/10/extra-{$i}.jpg",
            'sort_order' => $i + 1,
            'is_primary' => false,
        ]);
    }
    ProductMedia::factory()->video()->create([
        'product_id' => $product->id,
        'path' => 'products/10/video-last.webm',
        'sort_order' => 20,
    ]);

    // Video-only product with no primary image must still be skipped
    $videoOnly = Product::factory()->create([
        'sku' => 'VIDEO-ONLY-SKIP',
        'name_en' => 'Video Only Product',
        'slug_en' => 'video-only-product',
        'price' => 300.00,
        'image' => null,
    ]);
    ProductMedia::factory()->video()->create([
        'product_id' => $videoOnly->id,
        'path' => 'products/11/only.mp4',
        'sort_order' => 0,
    ]);

    $xmlResponse = $this->get('/feeds/google-merchant/en.xml');
    $xmlResponse->assertOk();

    $xml = parseFeedXml($xmlResponse->getContent());
    expect($xml->channel->item)->toHaveCount(1);

    $g = $xml->channel->item[0]->children('http://base.google.com/ns/1.0');
    expect((string) $g->id)->toBe('MULTI-MEDIA-1')
        ->and((string) $g->image_link)->toBe('https://api.safsafah.com/storage/products/10/primary.jpg');

    $additional = [];
    foreach ($g->additional_image_link as $node) {
        $additional[] = (string) $node;
    }

    $expectedAdditional = [];
    for ($i = 1; $i <= 10; $i++) {
        $expectedAdditional[] = "https://api.safsafah.com/storage/products/10/extra-{$i}.jpg";
    }

    expect($additional)->toBe($expectedAdditional);

    // Verify TSV output joins additional_image_link with commas and never includes videos
    $tsvResponse = $this->get('/feeds/google-merchant/en.xml?format=tsv');
    $tsvResponse->assertOk();

    $lines = array_values(array_filter(explode("\n", trim($tsvResponse->getContent()))));
    $headers = explode("\t", $lines[0]);
    $row = explode("\t", $lines[1]);

    $colIndex = array_search('additional_image_link', $headers, true);
    expect($colIndex)->not->toBeFalse()
        ->and($row[$colIndex])->toBe(implode(',', $expectedAdditional))
        ->and($tsvResponse->getContent())->not->toContain('.mp4')
        ->and($tsvResponse->getContent())->not->toContain('.webm');
});

test('strips emojis and excessive formatting and outputs localized skin concerns, ingredients, product_detail, and product_highlight', function () {
    $niacinamide = ActiveIngredient::factory()->create([
        'name_en' => 'Niacinamide 10%',
        'name_ar' => 'نياسيناميد 10%',
    ]);
    $vitaminC = ActiveIngredient::factory()->create([
        'name_en' => 'Vitamin C',
        'name_ar' => 'فيتامين سي',
    ]);
    $centella = ActiveIngredient::factory()->create([
        'name_en' => 'Centella Asiatica',
        'name_ar' => 'سنتيلا',
    ]);

    $pores = SkinConcern::factory()->create([
        'name_en' => 'Enlarged Pores',
        'name_ar' => 'المسام الواسعة',
    ]);
    $pigmentation = SkinConcern::factory()->create([
        'name_en' => 'Hyperpigmentation',
        'name_ar' => 'التصبغات',
    ]);

    $oily = SkinType::factory()->create([
        'name_en' => 'Oily Skin',
        'name_ar' => 'البشرة الدهنية',
    ]);
    $combination = SkinType::factory()->create([
        'name_en' => 'Combination Skin',
        'name_ar' => 'البشرة المختلطة',
    ]);

    $product = Product::factory()->create([
        'sku' => 'SKIN1004-AMP',
        'name_en' => '✨ SKIN1004 Brightening Ampoule 30ml ⭐',
        'name_ar' => '✨ أمبول SKIN1004 لتفتيح البشرة 30 مل ⭐',
        'slug_en' => 'skin1004-brightening-ampoule',
        'slug_ar' => 'أمبول-skin1004-لتفتيح-البشرة',
        'description_en' => '<p>✨ **Lightweight Korean ampoule**!!!</p><p>---</p><p>✅ Brightens &amp; evens skin tone 💧🌿</p>',
        'description_ar' => '<p>✨ **أمبول كوري خفيف** لتفتيح البشرة؟؟؟</p><p>===</p><p>• يعزز نضارة البشرة 💧🌿</p>',
        'price' => 950.00,
        'image' => 'products/skin1004-ampoule.jpg',
    ]);

    $product->activeIngredients()->attach([$niacinamide->id, $vitaminC->id, $centella->id]);
    $product->skinConcerns()->attach([$pores->id, $pigmentation->id]);
    $product->skinTypes()->attach([$oily->id, $combination->id]);

    // 1. Arabic XML feed
    $arXmlResponse = $this->get('/feeds/google-merchant/ar.xml');
    $arXmlResponse->assertOk();
    $arXml = parseFeedXml($arXmlResponse->getContent());
    $gAr = $arXml->channel->item[0]->children('http://base.google.com/ns/1.0');

    expect((string) $gAr->title)->toBe('أمبول SKIN1004 لتفتيح البشرة 30 مل')
        ->and((string) $gAr->description)->toBe(
            'أمبول كوري خفيف لتفتيح البشرة؟ يعزز نضارة البشرة. '
            .'مشاكل البشرة المستهدفة: المسام الواسعة، التصبغات. '
            .'مناسب لأنواع البشرة: البشرة الدهنية، البشرة المختلطة. '
            .'المكونات الرئيسية: نياسيناميد 10%، فيتامين سي، سنتيلا.'
        )
        ->and((string) $gAr->description)->not->toMatch('/[✨💧🌿⭐✅•]/u')
        ->and((string) $gAr->description)->not->toContain('**')
        ->and((string) $gAr->description)->not->toContain('===');

    $arDetails = [];
    foreach ($gAr->product_detail as $detail) {
        $d = $detail->children('http://base.google.com/ns/1.0');
        $arDetails[(string) $d->attribute_name] = [
            'section' => (string) $d->section_name,
            'value' => (string) $d->attribute_value,
        ];
    }

    expect($arDetails)->toBe([
        'المكونات الرئيسية' => [
            'section' => 'العناية بالبشرة',
            'value' => 'نياسيناميد 10%، فيتامين سي، سنتيلا',
        ],
        'مشكلة الجلد' => [
            'section' => 'العناية بالبشرة',
            'value' => 'المسام الواسعة، التصبغات',
        ],
        'نوع البشرة' => [
            'section' => 'العناية بالبشرة',
            'value' => 'البشرة الدهنية، البشرة المختلطة',
        ],
    ]);

    $arHighlights = [];
    foreach ($gAr->product_highlight as $highlight) {
        $text = (string) $highlight;
        expect(mb_strlen($text, 'UTF-8'))->toBeLessThanOrEqual(150);
        $arHighlights[] = $text;
    }

    expect($arHighlights)->toBe([
        'يحتوي على نياسيناميد 10%، فيتامين سي، سنتيلا',
        'يعالج المسام الواسعة، التصبغات',
        'مناسب لـ البشرة الدهنية، البشرة المختلطة',
    ]);

    // 2. English XML feed
    $enXmlResponse = $this->get('/feeds/google-merchant/en.xml');
    $enXmlResponse->assertOk();
    $enXml = parseFeedXml($enXmlResponse->getContent());
    $gEn = $enXml->channel->item[0]->children('http://base.google.com/ns/1.0');

    expect((string) $gEn->title)->toBe('SKIN1004 Brightening Ampoule 30ml')
        ->and((string) $gEn->description)->toBe(
            'Lightweight Korean ampoule! Brightens & evens skin tone. '
            .'Skin Concerns: Enlarged Pores, Hyperpigmentation. '
            .'Suitable for Skin Types: Oily Skin, Combination Skin. '
            .'Key Ingredients: Niacinamide 10%, Vitamin C, Centella Asiatica.'
        )
        ->and((string) $gEn->description)->not->toMatch('/[✨💧🌿⭐✅]/u')
        ->and((string) $gEn->description)->not->toContain('---');

    $enDetails = [];
    foreach ($gEn->product_detail as $detail) {
        $d = $detail->children('http://base.google.com/ns/1.0');
        $enDetails[(string) $d->attribute_name] = [
            'section' => (string) $d->section_name,
            'value' => (string) $d->attribute_value,
        ];
    }

    expect($enDetails)->toBe([
        'Key Ingredients' => [
            'section' => 'Skincare',
            'value' => 'Niacinamide 10%, Vitamin C, Centella Asiatica',
        ],
        'Skin Concerns' => [
            'section' => 'Skincare',
            'value' => 'Enlarged Pores, Hyperpigmentation',
        ],
        'Skin Type' => [
            'section' => 'Skincare',
            'value' => 'Oily Skin, Combination Skin',
        ],
    ]);

    // 3. Arabic TSV feed includes product_detail and product_highlight columns
    $arTsvResponse = $this->get('/feeds/google-merchant/ar.xml?format=tsv');
    $arTsvResponse->assertOk();
    $lines = array_values(array_filter(explode("\n", trim($arTsvResponse->getContent()))));
    $headers = explode("\t", $lines[0]);
    $row = explode("\t", $lines[1]);

    $detailCol = array_search('product_detail', $headers, true);
    $highlightCol = array_search('product_highlight', $headers, true);

    expect($detailCol)->not->toBeFalse()
        ->and($highlightCol)->not->toBeFalse()
        ->and($row[$detailCol])->toBe(
            'العناية بالبشرة:المكونات الرئيسية:نياسيناميد 10%، فيتامين سي، سنتيلا,'
            .'العناية بالبشرة:مشكلة الجلد:المسام الواسعة، التصبغات,'
            .'العناية بالبشرة:نوع البشرة:البشرة الدهنية، البشرة المختلطة'
        )
        ->and($row[$highlightCol])->toBe(
            'يحتوي على نياسيناميد 10%، فيتامين سي، سنتيلا,'
            .'يعالج المسام الواسعة، التصبغات,'
            .'مناسب لـ البشرة الدهنية، البشرة المختلطة'
        );
});

test('outputs full 3-4 level product_type path and resolves deep google_product_category from admin hierarchy', function () {
    $skincare = Category::factory()->create([
        'name_en' => 'Skincare',
        'name_ar' => 'العناية بالبشرة',
        'slug' => 'skincare',
    ]);

    $cleansing = Category::factory()->create([
        'name_en' => 'Cleansing',
        'name_ar' => 'تنظيف',
        'slug' => 'cleansing',
        'parent_id' => $skincare->id,
    ]);

    $facialCleansers = Category::factory()->create([
        'name_en' => 'Facial Cleansers',
        'name_ar' => 'غسول الوجه',
        'slug' => 'facial-cleansers',
        'parent_id' => $cleansing->id,
    ]);

    $salicylicGelCleansers = Category::factory()->create([
        'name_en' => 'Salicylic Gel Cleansers',
        'name_ar' => 'غسول جل ساليسيليك',
        'slug' => 'salicylic-gel-cleansers',
        'parent_id' => $facialCleansers->id,
    ]);

    $sunProtection = Category::factory()->create([
        'name_en' => 'Sun Protection',
        'name_ar' => 'الحماية من الشمس',
        'slug' => 'sun-protection',
    ]);

    $faceSunscreen = Category::factory()->create([
        'name_en' => 'Face Sunscreen',
        'name_ar' => 'واقي شمس للوجه',
        'slug' => 'face-sunscreen',
        'parent_id' => $sunProtection->id,
    ]);

    $tintedSpf = Category::factory()->create([
        'name_en' => 'Tinted SPF 50 Fluid',
        'name_ar' => 'سائل واقي شمس ملون SPF 50',
        'slug' => 'tinted-spf-50-fluid',
        'parent_id' => $faceSunscreen->id,
    ]);

    $cleanserProduct = Product::factory()->create([
        'sku' => 'DEEP-CAT-1',
        'name_en' => 'Deep 4-Level Cleanser',
        'name_ar' => 'غسول بعمق 4 مستويات',
        'slug_en' => 'deep-4-level-cleanser',
        'slug_ar' => 'غسول-بعمق-4-مستويات',
        'price' => 400.00,
        'image' => 'products/deep-cleanser.jpg',
    ]);
    // Attached to both parent and leaf -> should keep full 4-level path only
    $cleanserProduct->categories()->attach([$cleansing->id, $salicylicGelCleansers->id]);

    $sunscreenProduct = Product::factory()->create([
        'sku' => 'DEEP-CAT-2',
        'name_en' => 'Deep 3-Level Sunscreen',
        'name_ar' => 'واقي شمس بعمق 3 مستويات',
        'slug_en' => 'deep-3-level-sunscreen',
        'slug_ar' => 'واقي-شمس-بعمق-3-مستويات',
        'price' => 650.00,
        'image' => 'products/deep-sunscreen.jpg',
    ]);
    $sunscreenProduct->categories()->attach($tintedSpf->id);

    $enXmlResponse = $this->get('/feeds/google-merchant/en.xml');
    $enXmlResponse->assertOk();
    $enXml = parseFeedXml($enXmlResponse->getContent());

    $enItems = [];
    foreach ($enXml->channel->item as $item) {
        $g = $item->children('http://base.google.com/ns/1.0');
        $enItems[(string) $g->id] = $g;
    }

    expect((string) $enItems['DEEP-CAT-1']->product_type)
        ->toBe('Skincare > Cleansing > Facial Cleansers > Salicylic Gel Cleansers')
        ->and((string) $enItems['DEEP-CAT-1']->google_product_category)
        ->toBe('Health & Beauty > Personal Care > Cosmetics > Skin Care > Facial Cleansers')
        ->and((string) $enItems['DEEP-CAT-2']->product_type)
        ->toBe('Sun Protection > Face Sunscreen > Tinted SPF 50 Fluid')
        ->and((string) $enItems['DEEP-CAT-2']->google_product_category)
        ->toBe('Health & Beauty > Personal Care > Cosmetics > Skin Care > Sunscreen');

    $arXmlResponse = $this->get('/feeds/google-merchant/ar.xml');
    $arXmlResponse->assertOk();
    $arXml = parseFeedXml($arXmlResponse->getContent());

    $arItems = [];
    foreach ($arXml->channel->item as $item) {
        $g = $item->children('http://base.google.com/ns/1.0');
        $arItems[(string) $g->id] = $g;
    }

    expect((string) $arItems['DEEP-CAT-1']->product_type)
        ->toBe('العناية بالبشرة > تنظيف > غسول الوجه > غسول جل ساليسيليك')
        ->and((string) $arItems['DEEP-CAT-2']->product_type)
        ->toBe('الحماية من الشمس > واقي شمس للوجه > سائل واقي شمس ملون SPF 50');

    // TSV also outputs full 4-level path
    $enTsvResponse = $this->get('/feeds/google-merchant/en.xml?format=tsv');
    $enTsvResponse->assertOk();
    expect($enTsvResponse->getContent())
        ->toContain('Skincare > Cleansing > Facial Cleansers > Salicylic Gel Cleansers')
        ->toContain('Sun Protection > Face Sunscreen > Tinted SPF 50 Fluid');
});

test('resolves renamed bath-body and shaving-grooming categories and avoids invalid scrubs taxonomy', function () {
    $map = config('feeds.google_merchant.google_product_category.map', []);
    $keywords = config('feeds.google_merchant.google_product_category.keywords', []);

    foreach (array_merge(array_values($map), array_values($keywords)) as $taxonomy) {
        expect($taxonomy)->not->toContain('Body Scrubs & Exfoliants');
    }

    $bathBody = Category::factory()->create([
        'name_en' => 'Bath & Body',
        'name_ar' => 'الاستحمام والعناية بالجسم',
        'slug' => 'bath-body',
    ]);

    $bathScrubs = Category::factory()->create([
        'name_en' => 'Body Scrubs',
        'name_ar' => 'مقشرات',
        'slug' => 'scrubs',
        'parent_id' => $bathBody->id,
    ]);

    $bathMoisturizers = Category::factory()->create([
        'name_en' => 'Moisturizers',
        'name_ar' => 'مرطبات الجسم',
        'slug' => 'moisturizers',
        'parent_id' => $bathBody->id,
    ]);

    $shavingGrooming = Category::factory()->create([
        'name_en' => 'Shaving & Grooming',
        'name_ar' => 'الحلاقة والعناية الشخصية',
        'slug' => 'shaving-grooming',
    ]);

    $razors = Category::factory()->create([
        'name_en' => 'Razors & Razor Blades',
        'name_ar' => 'ماكينات وشفرات الحلاقة',
        'slug' => 'razors-razor-blades',
        'parent_id' => $shavingGrooming->id,
    ]);

    $shavingCream = Category::factory()->create([
        'name_en' => 'Shaving Cream',
        'name_ar' => 'كريم الحلاقة',
        'slug' => 'shaving-cream',
        'parent_id' => $shavingGrooming->id,
    ]);

    $shavingOther = Category::factory()->create([
        'name_en' => 'Shaving Accessories',
        'name_ar' => 'مستلزمات الحلاقة',
        'slug' => 'shaving-accessories',
        'parent_id' => $shavingGrooming->id,
    ]);

    $cases = [
        'BATH-BODY-1' => $bathBody->id,
        'SCRUB-1' => $bathScrubs->id,
        'BATH-MOIST-1' => $bathMoisturizers->id,
        'RAZOR-1' => $razors->id,
        'SHAVE-CREAM-1' => $shavingCream->id,
        'SHAVE-OTHER-1' => $shavingOther->id,
    ];

    foreach ($cases as $sku => $categoryId) {
        $product = Product::factory()->create([
            'sku' => $sku,
            'name_en' => $sku.' Product',
            'name_ar' => $sku.' منتج',
            'slug_en' => strtolower($sku).'-product',
            'slug_ar' => strtolower($sku).'-منتج',
            'price' => 300.00,
            'image' => 'products/'.strtolower($sku).'.jpg',
        ]);
        $product->categories()->attach($categoryId);
    }

    $enXmlResponse = $this->get('/feeds/google-merchant/en.xml');
    $enXmlResponse->assertOk();
    $enXml = parseFeedXml($enXmlResponse->getContent());

    $enItems = [];
    foreach ($enXml->channel->item as $item) {
        $g = $item->children('http://base.google.com/ns/1.0');
        $enItems[(string) $g->id] = $g;
    }

    expect((string) $enItems['BATH-BODY-1']->google_product_category)
        ->toBe('Health & Beauty > Personal Care > Cosmetics > Bath & Body')
        ->and((string) $enItems['SCRUB-1']->google_product_category)
        ->toBe('Health & Beauty > Personal Care > Cosmetics > Bath & Body')
        ->and((string) $enItems['BATH-MOIST-1']->google_product_category)
        ->toBe('Health & Beauty > Personal Care > Cosmetics > Skin Care > Lotion & Moisturizer')
        ->and((string) $enItems['RAZOR-1']->google_product_category)
        ->toBe('Health & Beauty > Personal Care > Shaving & Grooming > Razors & Razor Blades')
        ->and((string) $enItems['SHAVE-CREAM-1']->google_product_category)
        ->toBe('Health & Beauty > Personal Care > Shaving & Grooming > Shaving Cream')
        ->and((string) $enItems['SHAVE-OTHER-1']->google_product_category)
        ->toBe('Health & Beauty > Personal Care > Shaving & Grooming');
});


test('feed shipping times add up to the 3-7 days promised on the site', function () {
    $shipping = config('feeds.google_merchant.shipping');

    expect($shipping['min_handling_time'] + $shipping['min_transit_time'])->toBe(3)
        ->and($shipping['max_handling_time'] + $shipping['max_transit_time'])->toBe(7)
        ->and($shipping['min_handling_time'])->toBeGreaterThanOrEqual(1); // dropshipping: never same-day
});

test('feed marks products switched off in the admin as out of stock', function () {
    $service = app(GoogleMerchantFeedService::class);

    expect($service->resolveAvailability(Product::factory()->make()))->toBe('in_stock')
        ->and($service->resolveAvailability(Product::factory()->make(['is_available' => false])))->toBe('out_of_stock');
});

test('the Arabic feed uses the short names once both are saved, and nothing else changes', function () {
    $product = Product::factory()->create([
        'name_ar' => 'سيرافي كريم مرطب للوجه 454 مل',
        'name_en' => 'CeraVe Moisturising Cream 454ml',
        'seo_name_ar' => 'سيرافي كريم مرطب',
        'seo_name_en' => 'CeraVe Cream',
        'slug_ar' => 'كريم', 'slug_en' => 'cream', 'sku' => 'SEO-1', 'price' => 300,
        'image' => 'products/cream.png',
    ]);
    $service = app(\App\Services\Feeds\GoogleMerchantFeedService::class);
    config(['feeds.google_merchant.storage_directory' => sys_get_temp_dir().'/feed-seo-'.uniqid()]);
    $read = function (string $locale) use ($service) {
        $service->generate($locale);
        $xml = simplexml_load_file($service->getFeedFilePath($locale));

        return $xml->channel->item[0]->children('http://base.google.com/ns/1.0');
    };

    $ar = $read('ar');
    expect((string) $ar->title)->toBe('سيرافي كريم مرطب CeraVe Cream للوجه 454 مل')
        ->and((string) $ar->id)->toBe('SEO-1')
        ->and((string) $ar->price)->toBe('300.00 EGP')
        ->and((string) $read('en')->title)->toBe('CeraVe Moisturising Cream 454ml');

    $product->update(['seo_name_en' => null]);
    expect((string) $read('ar')->title)->toBe('سيرافي كريم مرطب للوجه 454 مل');
});
