<?php

use App\Mail\GiftWheelCodeReminderMail;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\GiftWheelSpin;
use App\Models\Product;
use App\Models\PromoCode;
use App\Models\User;
use App\Models\WishList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    Mail::fake();
});

/** A winning spin whose code expires in $days days. */
function winningSpin(int $days, array $attributes = [], array $promo = []): GiftWheelSpin
{
    $code = PromoCode::factory()->create(array_merge([
        'code' => 'WHEEL-'.strtoupper(fake()->unique()->bothify('??####')),
        'expiry_date' => now()->addDays($days),
        'usage_limit' => 1,
        'times_used' => 0,
    ], $promo));

    return GiftWheelSpin::factory()->create(array_merge([
        'email' => fake()->unique()->userName().'@gmail.com',
        'promo_code_id' => $code->id,
        'code' => $code->code,
        'expires_at' => $code->expiry_date,
        'prize_label_ar' => 'خصم 15%',
    ], $attributes));
}

test('a code with 5 days or less left gets one reminder', function () {
    $spin = winningSpin(5);

    $this->artisan('gift-wheel:send-expiry-reminders')->assertSuccessful();

    Mail::assertSent(GiftWheelCodeReminderMail::class, 1);
    Mail::assertSent(GiftWheelCodeReminderMail::class, fn ($mail) => $mail->hasTo($spin->email));
    expect($spin->fresh()->expiry_reminder_sent_at)->not->toBeNull();
});

test('running the command again never sends the same reminder twice', function () {
    winningSpin(4);

    $this->artisan('gift-wheel:send-expiry-reminders');
    $this->artisan('gift-wheel:send-expiry-reminders');

    Mail::assertSent(GiftWheelCodeReminderMail::class, 1);
});

test('codes with more than 5 days left wait for their turn', function () {
    $spin = winningSpin(7);

    $this->artisan('gift-wheel:send-expiry-reminders');

    Mail::assertNothingSent();
    expect($spin->fresh()->expiry_reminder_sent_at)->toBeNull();

    $this->travel(49)->hours();
    $this->artisan('gift-wheel:send-expiry-reminders');

    Mail::assertSent(GiftWheelCodeReminderMail::class, 1);
});

test('spins that won nothing, used, expired or switched off codes are skipped', function () {
    GiftWheelSpin::factory()->create(['email' => 'loser@gmail.com']);
    winningSpin(3, [], ['times_used' => 1]);
    winningSpin(3, [], ['active' => false]);
    winningSpin(-1);

    $this->artisan('gift-wheel:send-expiry-reminders');

    Mail::assertNothingSent();
});

test('placeholder and dummy emails get nothing', function () {
    winningSpin(3, ['email' => '01055550001@guest.safsafah.com']);
    winningSpin(3, ['email' => 'someone@example.com']);

    $this->artisan('gift-wheel:send-expiry-reminders');

    Mail::assertNothingSent();
});

test('the email lists cart then wishlist products without repeats and skips unavailable ones', function () {
    $user = User::factory()->create(['email' => 'shopper@gmail.com']);
    $spin = winningSpin(3, ['email' => 'shopper@gmail.com', 'user_id' => $user->id]);

    $inCart = Product::factory()->create(['name_ar' => 'غسول الوجه']);
    $both = Product::factory()->create(['name_ar' => 'سيروم فيتامين سي']);
    $wished = Product::factory()->create(['name_ar' => 'كريم مرطب']);
    $gone = Product::factory()->create(['name_ar' => 'منتج غير متاح', 'is_available' => false]);

    $cart = Cart::factory()->create(['user_id' => $user->id]);
    foreach ([$inCart, $both, $gone] as $product) {
        CartItem::factory()->create(['cart_id' => $cart->id, 'product_id' => $product->id]);
    }
    foreach ([$both, $wished] as $product) {
        WishList::factory()->create(['user_id' => $user->id, 'product_id' => $product->id]);
    }

    $this->artisan('gift-wheel:send-expiry-reminders');

    Mail::assertSent(GiftWheelCodeReminderMail::class, function (GiftWheelCodeReminderMail $mail) use ($inCart, $both, $wished) {
        return $mail->products->pluck('id')->all() === [$inCart->id, $both->id, $wished->id]
            && $mail->hasCartItems === true;
    });
});

test('a winner who is a customer by email only still gets their wishlist shown', function () {
    $user = User::factory()->create(['email' => 'later@gmail.com']);
    $product = Product::factory()->create();
    WishList::factory()->create(['user_id' => $user->id, 'product_id' => $product->id]);
    winningSpin(3, ['email' => 'later@gmail.com', 'user_id' => null]);

    $this->artisan('gift-wheel:send-expiry-reminders');

    Mail::assertSent(GiftWheelCodeReminderMail::class, fn ($mail) => $mail->products->pluck('id')->all() === [$product->id] && ! $mail->hasCartItems);
});

test('the email renders the code, the deadline and the products in Arabic', function () {
    $spin = winningSpin(3, ['code' => 'WHEEL-AB12CD']);
    $product = Product::factory()->create(['name_ar' => 'غسول الوجه', 'slug_ar' => 'غسول-الوجه', 'price' => 250]);

    $mail = new GiftWheelCodeReminderMail($spin->fresh(), collect([$product]), true);
    $html = $mail->render();

    expect($html)->toContain('dir="rtl"')
        ->toContain('WHEEL-AB12CD')
        ->toContain('خصم 15%')
        ->toContain('غسول الوجه')
        ->toContain('250.00 ج.م')
        ->toContain('/ar/cart')
        ->toContain('/ar/product/'.rawurlencode('غسول-الوجه'))
        ->toContain('اشتري دلوقتي واستخدم الكود')
        ->and($mail->envelope()->subject)->toContain('بعد 3 أيام');
});

test('without waiting products the email has no product list and points at the catalog', function () {
    $spin = winningSpin(2);

    $html = (new GiftWheelCodeReminderMail($spin->fresh(), collect()))->render();

    expect($html)->not->toContain('منتجاتك مستنياك')->toContain('/ar/catalog');
});
