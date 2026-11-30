<?php

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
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
        ->and((string) $gDiscounted->google_product_category)->toBe('Health & Beauty > Personal Care > Cosmetics > Skin Care')
        ->and((string) $gDiscounted->product_type)->toBe('Skincare > Cleansing')
        ->and((string) $gDiscounted->ships_from_country)->toBe('EG')
        ->and((string) $gDiscounted->shipping->country)->toBe('EG')
        ->and((string) $gDiscounted->shipping->service)->toBe('Standard')
        ->and((string) $gDiscounted->shipping->price)->toBe('50.00 EGP')
        ->and((string) $gDiscounted->shipping->min_handling_time)->toBe('0')
        ->and((string) $gDiscounted->shipping->max_handling_time)->toBe('1')
        ->and((string) $gDiscounted->shipping->min_transit_time)->toBe('1')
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
        ->and($lines[1])->toContain('EG:Standard:50.00 EGP:0:1:1:5');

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
