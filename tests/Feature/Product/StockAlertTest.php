<?php

use App\Models\DeviceToken;
use App\Models\Product;
use App\Models\StockAlert;
use App\Models\User;
use App\Services\AccountDeletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function soldOut(): Product
{
    return Product::factory()->create(['is_available' => false]);
}

function askUrl(Product $product, string $prefix = '/api'): string
{
    return "{$prefix}/products/{$product->id}/stock-alert";
}

it('lets a guest ask with an email, on the website and the app', function (string $prefix) {
    $product = soldOut();

    $this->postJson(askUrl($product, $prefix), ['email' => '  Buyer@Gmail.com ', 'deviceToken' => 'tok-guest'], ['Accept-Language' => 'ar'])
        ->assertCreated()->assertExactJson(['data' => ['subscribed' => true]]);

    expect(StockAlert::sole()->only('product_id', 'email', 'locale', 'device_token', 'user_id'))
        ->toBe(['product_id' => $product->id, 'email' => 'buyer@gmail.com', 'locale' => 'ar', 'device_token' => 'tok-guest', 'user_id' => null]);
})->with(['/api', '/api/app']);

it('uses the account email for a signed-in shopper and ignores a submitted one', function () {
    Sanctum::actingAs($user = User::factory()->create(['email' => 'me@gmail.com']));

    $this->postJson(askUrl(soldOut()), ['email' => 'other@gmail.com'])->assertCreated();

    expect(StockAlert::sole()->only('user_id', 'email'))->toBe(['user_id' => $user->id, 'email' => 'me@gmail.com']);
});

it('accepts a signed-in shopper without a real email and asks for nothing', function () {
    Sanctum::actingAs(User::factory()->create(['email' => '01012345678@guest.safsafah.com']));

    $this->postJson(askUrl(soldOut()))->assertCreated();

    expect(StockAlert::sole()->email)->toBeNull();
});

it('normalises the mobile', function (string $typed) {
    $this->postJson(askUrl(soldOut()), ['email' => 'a@gmail.com', 'mobile' => $typed])->assertCreated();

    expect(StockAlert::sole()->mobile)->toBe('01012345678');
})->with(['01012345678', '+20 101 234 5678', '٠١٠١٢٣٤٥٦٧٨']);

it('rejects bad input', function (array $body, string $field) {
    $this->postJson(askUrl(soldOut()), $body)->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'no email' => [[], 'email'],
    'bad email' => [['email' => 'nope'], 'email'],
    'placeholder email' => [['email' => 'test@gmail.com'], 'email'],
    'bad mobile' => [['email' => 'a@gmail.com', 'mobile' => '123'], 'mobile'],
]);

it('rejects a product that is available', function () {
    $this->postJson(askUrl(Product::factory()->create()), ['email' => 'a@gmail.com'])
        ->assertUnprocessable()->assertJsonValidationErrors('product');
});

it('keeps one waiting request per person per product', function () {
    $product = soldOut();
    $this->postJson(askUrl($product), ['email' => 'a@gmail.com'])->assertCreated();
    $this->postJson(askUrl($product), ['email' => 'A@gmail.com', 'mobile' => '01112345678'])->assertCreated();

    expect(StockAlert::count())->toBe(1)->and(StockAlert::sole()->mobile)->toBe('01112345678');

    StockAlert::sole()->update(['notified_at' => now()]);
    $this->postJson(askUrl($product), ['email' => 'a@gmail.com'])->assertCreated();
    expect(StockAlert::count())->toBe(2);
});

it('replies the same whether or not the email has an account', function () {
    User::factory()->create(['email' => 'known@gmail.com']);
    $product = soldOut();

    $known = $this->postJson(askUrl($product), ['email' => 'known@gmail.com']);
    $unknown = $this->postJson(askUrl($product), ['email' => 'unknown@gmail.com']);

    expect($known->getContent())->toBe($unknown->getContent())
        ->and(StockAlert::whereNotNull('user_id')->count())->toBe(0);
});

it('throttles repeated requests', function () {
    $url = askUrl(soldOut());
    foreach (range(1, 10) as $i) {
        $this->postJson($url, ['email' => 'a@gmail.com'])->assertCreated();
    }

    $this->postJson($url, ['email' => 'a@gmail.com'])->assertTooManyRequests();
});

it('deletes the requests with the account', function () {
    $user = User::factory()->create(['email' => 'gone@gmail.com']);
    $product = soldOut();
    StockAlert::create(['product_id' => $product->id, 'user_id' => $user->id]);
    StockAlert::create(['product_id' => $product->id, 'email' => 'gone@gmail.com']);
    StockAlert::create(['product_id' => $product->id, 'email' => 'stays@gmail.com']);

    app(AccountDeletionService::class)->delete($user);

    expect(StockAlert::pluck('email')->all())->toBe(['stays@gmail.com']);
});

it('keeps one request when a guest later asks again signed in', function () {
    $product = soldOut();
    $this->postJson(askUrl($product), ['email' => 'me@gmail.com', 'mobile' => '01012345678'])->assertCreated();
    $user = User::factory()->create(['email' => 'me@gmail.com']);

    Sanctum::actingAs($user);
    $this->postJson(askUrl($product))->assertCreated();

    expect(StockAlert::sole()->only('user_id', 'email', 'mobile'))
        ->toBe(['user_id' => $user->id, 'email' => 'me@gmail.com', 'mobile' => '01012345678']);
});

it('lets no guest change the request of a signed-in shopper with the same email', function () {
    $product = soldOut();
    $user = User::factory()->create(['email' => 'me@gmail.com']);
    StockAlert::create(['product_id' => $product->id, 'user_id' => $user->id, 'email' => 'me@gmail.com', 'mobile' => '01012345678']);

    $this->postJson(askUrl($product), ['email' => 'me@gmail.com', 'mobile' => '01199999999', 'deviceToken' => 'other'])
        ->assertCreated();

    expect(StockAlert::sole()->only('mobile', 'device_token'))->toBe(['mobile' => '01012345678', 'device_token' => null]);
});

it('explains a placeholder email in the shopper language', function () {
    $this->postJson(askUrl(soldOut()), ['email' => 'test@gmail.com'], ['Accept-Language' => 'ar'])
        ->assertJsonPath('errors.email.0', 'اكتبي إيميل حقيقي تقدري تستقبلي عليه.');
});
