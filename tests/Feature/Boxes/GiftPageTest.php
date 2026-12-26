<?php

use App\Models\Admin;
use App\Models\Box;
use App\Models\Brand;
use App\Models\GiftPage;
use App\Models\Order;
use App\Models\OrderBox;
use App\Models\Product;
use App\Models\Setting;
use App\Models\SkinType;
use App\Models\User;
use App\Support\GiftPages;
use Database\Seeders\GiftPageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

uses(RefreshDatabase::class);

beforeEach(function () {
    GiftPages::forgetReady();
    Storage::fake('public');
    $this->brand = Brand::factory()->create(['logo' => 'brands/test.png']);
    $this->dry = SkinType::factory()->create(['name_en' => 'Dry Skin']);
});

function shopBox(string $slug, array $attributes = [], float $price = 500, bool $available = true): Box
{
    $product = Product::factory()->create([
        'brand_id' => test()->brand->id, 'price' => $price, 'is_available' => $available, 'name_ar' => "منتج $slug",
    ]);
    $box = Box::create($attributes + [
        'name_ar' => "بوكس $slug", 'name_en' => $slug, 'slug' => $slug, 'brand_id' => test()->brand->id,
        'skin_type_id' => test()->dry->id, 'is_active' => true,
    ]);
    $box->items()->create(['product_id' => $product->id, 'quantity' => 1]);

    return $box;
}

function pageWith(array $boxes, array $attributes = []): GiftPage
{
    $page = GiftPage::create($attributes + [
        'slug' => 'wife', 'is_active' => true, 'buyer_gender' => 'male', 'recipient' => 'wife', 'nav_label' => 'مراتك',
        'page_title' => 'هدايا', 'meta_description' => 'وصف', 'headline' => 'عنوان', 'intro' => 'مقدمة',
        'background' => '#fbf1ee', 'featured_box_id' => $boxes[0]->id ?? null, 'featured_label' => 'ابدأ بيها',
        'group_order' => ['budget', 'dry'], 'card_heading' => 'كارت', 'card_to' => 'هبة', 'card_from' => 'محمود',
        'card_message' => 'بحبك', 'closing_heading' => 'ختام', 'whatsapp_message' => 'أهلا',
    ]);

    foreach ($boxes as $i => $box) {
        $page->pageBoxes()->create(['box_id' => $box->id, 'line' => "سطر {$box->slug}", 'sort_order' => $i + 1]);
    }

    return $page;
}

function order(Box $box, array $card = []): array
{
    return [
        'customerName' => 'Omar', 'customerMobile' => '01012345678', 'customerAddress' => 'Cairo',
        'paymentType' => 'CASH_ON_DELIVERY',
        'boxes' => [$card + [
            'boxId' => $box->id, 'cardFrom' => 'Omar', 'cardTo' => 'Heba', 'cardMessage' => 'Happy', 'neededBy' => now()->addDay()->toDateString(),
        ]],
    ];
}

test('the price is the box page price, also after a product price changes', function () {
    $box = shopBox('kit');
    pageWith([$box]);

    foreach ([500, 650] as $price) {
        $box->items()->first()->product->update(['price' => $price]);
        $onBox = getJson('/api/boxes/kit')->json('data.price');

        getJson('/api/gift-pages/wife')->assertOk()->assertJsonPath('data.groups.0.boxes.0.price', $onBox);
        expect($onBox)->toEqual($price + 140);

        $user = User::factory()->create();
        Sanctum::actingAs($user);
        postJson('/api/cart/boxes', order($box)['boxes'][0])->assertSuccessful()->assertJsonPath('data.boxes.0.box.price', $onBox);
    }
});

test('boxes are grouped in the page order, the budget title follows real prices', function () {
    $dry = shopBox('dry-one');
    $cheap = shopBox('cheap', ['gift_group' => 'budget'], 1399);
    pageWith([$dry, $cheap]);

    getJson('/api/gift-pages/wife')
        ->assertJsonPath('data.groups.0.key', 'budget')
        ->assertJsonPath('data.groups.0.title', 'هدية رقيقة بـ1,539 جنيه')
        ->assertJsonPath('data.groups.1.key', 'dry')
        ->assertJsonCount(2, 'data.groups');

    GiftPage::first()->pageBoxes()->create(['box_id' => shopBox('cheaper', ['gift_group' => 'budget'], 860)->id, 'line' => 'x', 'sort_order' => 3]);
    getJson('/api/gift-pages/wife')->assertJsonPath('data.groups.0.title', 'هدايا رقيقة من 1,000 جنيه');
});

test('a sold-out box stays, goes last, and hands the featured place on without its label', function () {
    $gone = shopBox('gone', available: false);
    $left = shopBox('left');
    pageWith([$gone, $left]);

    getJson('/api/gift-pages/wife')
        ->assertJsonPath('data.groups.0.boxes.0.slug', 'left')
        ->assertJsonPath('data.groups.0.boxes.0.featured', true)
        ->assertJsonPath('data.groups.0.boxes.1.available', false)
        ->assertJsonPath('data.featuredSlug', 'left')
        ->assertJsonPath('data.featuredLabel', null);
});

test('inactive boxes, hidden rows and empty groups are left out', function () {
    $off = shopBox('off', ['is_active' => false, 'gift_group' => 'budget']);
    $hidden = shopBox('hidden', ['gift_group' => 'budget']);
    $shown = shopBox('shown');
    $page = pageWith([$shown, $off, $hidden]);
    $page->pageBoxes()->where('box_id', $hidden->id)->update(['is_visible' => false]);

    getJson('/api/gift-pages/wife')->assertJsonCount(1, 'data.groups')->assertJsonCount(1, 'data.groups.0.boxes');
});

test('without chosen contents a box lists its own products', function () {
    pageWith([shopBox('plain')]);

    getJson('/api/gift-pages/wife')
        ->assertJsonPath('data.groups.0.boxes.0.steps.0.label', 'منتج plain')
        ->assertJsonPath('data.groups.0.boxes.0.name', 'بوكس plain');
});

test('inactive and unknown pages are not found, and only a valid preview token opens an inactive one', function () {
    pageWith([shopBox('kit')], ['is_active' => false]);

    getJson('/api/gift-pages/wife')->assertNotFound();
    getJson('/api/gift-pages/nobody')->assertNotFound();
    getJson('/api/gift-pages')->assertOk()->assertJsonCount(0, 'data');
    getJson('/api/gift-pages/wife?preview=123.abc')->assertNotFound();
    getJson('/api/gift-pages/wife?preview='.GiftPages::previewToken('wife'))->assertOk();
    getJson('/api/gift-pages/wife?preview='.GiftPages::previewToken('mother'))->assertNotFound();

    $old = GiftPages::previewToken('wife');
    $this->travel(2)->hours();
    getJson('/api/gift-pages/wife?preview='.$old)->assertNotFound();
});

test('no supplier or packaging cost reaches the public', function () {
    pageWith([shopBox('kit')]);

    expect(getJson('/api/gift-pages/wife')->getContent())->not->toContain('cost');
});

test('an order remembers the gift page; a tampered value is dropped and the order still goes through', function (mixed $sent, ?string $saved) {
    $box = shopBox('kit');
    pageWith([$box]);

    postJson('/api/orders/guest', order($box, $sent === 'omit' ? [] : ['giftPageSlug' => $sent]))->assertCreated();

    expect(OrderBox::sole()->gift_page_slug)->toBe($saved);
})->with([
    'from the page' => ['wife', 'wife'],
    'unknown' => ['not-a-page', null],
    'not a string' => [['wife'], null],
    'huge' => [str_repeat('a', 500), null],
    'the app payload, without the field' => ['omit', null],
]);

test('the slug survives the signed-in cart, also after the card is edited', function () {
    $box = shopBox('kit');
    pageWith([$box]);
    Sanctum::actingAs(User::factory()->create());

    $id = postJson('/api/cart/boxes', order($box, ['giftPageSlug' => 'wife'])['boxes'][0])->assertSuccessful()->json('data.boxes.0.id');
    putJson("/api/cart/boxes/$id", ['cardMessage' => 'new'])->assertOk()->assertJsonPath('data.boxes.0.giftPageSlug', 'wife');
    postJson('/api/orders', ['customerName' => 'Omar', 'customerMobile' => '01012345678', 'customerAddress' => 'Cairo', 'paymentType' => 'CASH_ON_DELIVERY'])->assertSuccessful();

    expect(OrderBox::sole()->gift_page_slug)->toBe('wife');
});

test('the admin edits a page, orders boxes and sees the orders it brought', function () {
    $a = shopBox('a');
    $b = shopBox('b');
    $page = pageWith([$a, $b]);
    postJson('/api/orders/guest', order($a, ['giftPageSlug' => 'wife']))->assertCreated();
    Sanctum::actingAs(Admin::factory()->create(), ['*']);

    getJson('/api/admin/gift-pages')->assertOk()->assertJsonPath('data.0.orders_count', 1);
    putJson("/api/admin/gift-pages/{$page->id}", ['boxes' => [
        ['box_id' => $b->id, 'line' => 'الأول'], ['box_id' => $a->id, 'line' => 'التاني', 'is_visible' => false],
    ]])->assertOk()->assertJsonPath('data.boxes.0.box_id', $b->id)->assertJsonPath('data.headline', 'عنوان');
    putJson("/api/admin/gift-pages/{$page->id}", ['background' => 'red', 'recipient' => 'boss', 'group_order' => ['gold']])
        ->assertJsonValidationErrors(['background', 'recipient', 'group_order.0']);
    putJson("/api/admin/gift-pages/{$page->id}", ['hero_images' => [['image' => '../.env', 'height' => 100]]])
        ->assertJsonValidationErrorFor('hero_images.0.image');

    $path = postJson('/api/admin/gift-pages/images', ['image' => UploadedFile::fake()->image('a.png', 100, 200)])
        ->assertCreated()->json('data.image');
    putJson("/api/admin/gift-pages/{$page->id}", ['hero_images' => [['image' => $path, 'height' => 100]]])
        ->assertOk()->assertJsonPath('data.hero_images.0.width', 50);
    getJson('/api/admin/orders?gift=1')->assertJsonPath('data.0.gift.boxes.0.gift_page_slug', 'wife');
});

test('gift pages are closed to shoppers in the admin API', function () {
    Sanctum::actingAs(User::factory()->create());

    getJson('/api/admin/gift-pages')->assertForbidden();
});

test('the seeder creates inactive pages once and keeps admin edits', function () {
    $data = json_decode(file_get_contents(database_path('seeders/data/gift_pages.json')), true);
    foreach (array_slice($data['boxes'], 1) as $spec) {
        shopBox($spec['slug']);
    }

    $report = (new GiftPageSeeder)->seed();

    expect($report)->toContain("MISSING box {$data['boxes'][0]['slug']}")
        ->and(GiftPage::count())->toBe(5)
        ->and(GiftPage::where('is_active', true)->count())->toBe(0)
        ->and(Box::where('slug', $data['boxes'][1]['slug'])->value('card_color'))->toBe($data['boxes'][1]['card_color']);

    GiftPage::where('slug', 'wife')->update(['headline' => 'عنواني', 'is_active' => true]);
    Box::where('slug', $data['boxes'][1]['slug'])->update(['gift_group' => null, 'card_color' => '#000000']);
    $snapshot = fn () => [GiftPage::orderBy('id')->get()->toArray(), Box::orderBy('id')->get()->toArray()];
    $before = $snapshot();

    (new GiftPageSeeder)->seed();

    expect($snapshot())->toEqual($before)->and(Storage::disk('public')->files('gift-pages/products'))->not->toBeEmpty();
});

test('before the migration runs, ordering works as before', function () {
    $box = shopBox('kit');
    Illuminate\Support\Facades\Schema::drop('gift_page_boxes');
    Illuminate\Support\Facades\Schema::drop('gift_pages');
    Illuminate\Support\Facades\Schema::table('order_boxes', function ($table) {
        $table->dropIndex(['gift_page_slug']);
        $table->dropColumn('gift_page_slug');
    });
    GiftPages::forgetReady();

    postJson('/api/orders/guest', order($box, ['giftPageSlug' => 'wife']))->assertCreated();
    getJson('/api/gift-pages')->assertOk()->assertJsonCount(0, 'data');
    getJson('/api/gift-pages/wife')->assertNotFound();
    GiftPages::forgetReady();
});
