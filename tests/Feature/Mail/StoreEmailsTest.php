<?php

use App\Enums\OrderStatusEnum;
use App\Mail\OrderCreatedMail;
use App\Mail\OrderStatusUpdatedMail;
use App\Mail\WelcomeMail;
use App\Models\Admin;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

use function Pest\Laravel\postJson;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config(['mail.store.admin_order_address' => 'owner@safsafah.com', 'mail.store.queue' => false]);
});

function storeGuestPayload(Product $product, string $mobile): array
{
    return [
        'customerName' => 'Guest Buyer',
        'customerMobile' => $mobile,
        'customerAddress' => 'Street 5, Nasr City, Cairo',
        'paymentType' => 'CASH_ON_DELIVERY',
        'items' => [['product_id' => $product->id, 'quantity' => 2]],
    ];
}

function customerOrderMails(): \Illuminate\Support\Collection
{
    return Mail::sent(OrderCreatedMail::class, fn (OrderCreatedMail $mail) => ! $mail->forAdmin);
}

test('a guest order with a placeholder email sends nothing to the customer', function (string $prefix) {
    Mail::fake();
    $product = Product::factory()->create(['price' => 300]);

    postJson($prefix.'/orders/guest', storeGuestPayload($product, '01055550001'))->assertCreated();

    expect(User::where('mobile', '01055550001')->value('email'))->toBe('01055550001@guest.safsafah.com')
        ->and(customerOrderMails())->toHaveCount(0);
    // The store's own inbox still hears about the order.
    Mail::assertSent(OrderCreatedMail::class, fn (OrderCreatedMail $mail) => $mail->forAdmin && $mail->hasTo('owner@safsafah.com'));
})->with(['website' => '/api', 'app' => '/api/app']);

test('a guest order from an existing customer with a real email sends the confirmation once', function () {
    Mail::fake();
    $product = Product::factory()->create(['price' => 300]);
    User::factory()->create(['mobile' => '01055550002', 'email' => 'real.customer@gmail.com']);

    postJson('/api/orders/guest', storeGuestPayload($product, '01055550002'))->assertCreated();

    expect(customerOrderMails())->toHaveCount(1);
    Mail::assertSent(OrderCreatedMail::class, fn (OrderCreatedMail $mail) => ! $mail->forAdmin && $mail->hasTo('real.customer@gmail.com'));
});

test('a signed-in order with a real email sends the confirmation once', function (string $prefix) {
    Mail::fake();
    $user = User::factory()->create(['email' => 'buyer@gmail.com']);
    $cart = Cart::factory()->create(['user_id' => $user->id]);
    CartItem::factory()->create(['cart_id' => $cart->id]);

    $this->actingAs($user)->postJson($prefix.'/orders', [
        'customerName' => 'Buyer',
        'customerAddress' => '12 Tahrir St, Cairo',
        'customerMobile' => '01055550003',
        'paymentType' => 'CASH_ON_DELIVERY',
    ])->assertCreated();

    expect(customerOrderMails())->toHaveCount(1);
    Mail::assertSent(OrderCreatedMail::class, fn (OrderCreatedMail $mail) => ! $mail->forAdmin && $mail->hasTo('buyer@gmail.com'));
})->with(['website' => '/api', 'app' => '/api/app']);

test('a signed-in order with a dummy email sends nothing to the customer', function () {
    Mail::fake();
    $user = User::factory()->create(['email' => 'someone@example.com']);
    $cart = Cart::factory()->create(['user_id' => $user->id]);
    CartItem::factory()->create(['cart_id' => $cart->id]);

    $this->actingAs($user)->postJson('/api/orders', [
        'customerName' => 'Buyer',
        'customerAddress' => '12 Tahrir St, Cairo',
        'customerMobile' => '01055550004',
        'paymentType' => 'CASH_ON_DELIVERY',
    ])->assertCreated();

    expect(customerOrderMails())->toHaveCount(0);
});

test('the confirmation renders in Arabic with the order details', function () {
    $product = Product::factory()->create(['price' => 300, 'name_ar' => 'غسول منظف للوجه']);
    User::factory()->create(['mobile' => '01055550005', 'email' => 'reader@gmail.com', 'name' => 'Mona']);
    postJson('/api/orders/guest', storeGuestPayload($product, '01055550005'))->assertCreated();

    $html = (new OrderCreatedMail(Order::latest('id')->firstOrFail()))->render();

    expect($html)->toContain('dir="rtl"')
        ->toContain('غسول منظف للوجه')
        ->toContain('الدفع عند الاستلام')
        ->toContain('Street 5, Nasr City, Cairo')
        ->toContain('600.00 ج.م');
});

test('a mail transport failure does not fail the order request', function () {
    Log::spy();
    Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP connection refused'));
    $product = Product::factory()->create(['price' => 300]);
    User::factory()->create(['mobile' => '01055550006', 'email' => 'real.customer2@gmail.com']);

    postJson('/api/orders/guest', storeGuestPayload($product, '01055550006'))->assertCreated();

    expect(Order::count())->toBe(1);
    Log::shouldHaveReceived('error')->withArgs(fn ($message) => $message === 'Store email failed')->atLeast()->once();
});

test('registering with a real email sends the welcome email', function (string $prefix) {
    Mail::fake();

    postJson($prefix.'/auth/register', [
        'name' => 'New Customer',
        'email' => 'new.customer@gmail.com',
        'password' => 'secret123',
        'phone' => '01055550007',
    ])->assertSuccessful();

    Mail::assertSent(WelcomeMail::class, 1);
    Mail::assertSent(WelcomeMail::class, fn (WelcomeMail $mail) => $mail->hasTo('new.customer@gmail.com'));
})->with(['website' => '/api', 'app' => '/api/app']);

test('registering with a placeholder email sends no welcome email', function () {
    Mail::fake();

    postJson('/api/auth/register', [
        'name' => 'New Customer',
        'email' => 'noemail@example.com',
        'password' => 'secret123',
        'phone' => '01055550008',
    ])->assertSuccessful();

    Mail::assertNotSent(WelcomeMail::class);
});

test('the admin moving an order to shipped emails the customer', function () {
    Mail::fake();
    $admin = Admin::factory()->create();
    $user = User::factory()->create(['email' => 'shipped@gmail.com']);
    $order = Order::factory()->create(['user_id' => $user->id, 'status' => OrderStatusEnum::CONFIRMED->value]);

    \Laravel\Sanctum\Sanctum::actingAs($admin, ['*']);
    $this
        ->putJson('/api/admin/orders/'.$order->id, ['status' => OrderStatusEnum::SHIPPED->value])
        ->assertSuccessful();

    Mail::assertSent(OrderStatusUpdatedMail::class, 1);
    Mail::assertSent(OrderStatusUpdatedMail::class, fn ($mail) => $mail->hasTo('shipped@gmail.com') && $mail->status === 'SHIPPED');
});

test('internal status changes send no customer email', function () {
    Mail::fake();
    $admin = Admin::factory()->create();
    $user = User::factory()->create(['email' => 'quiet@gmail.com']);
    $order = Order::factory()->create(['user_id' => $user->id, 'status' => OrderStatusEnum::PENDING->value]);

    \Laravel\Sanctum\Sanctum::actingAs($admin, ['*']);
    $this
        ->putJson('/api/admin/orders/'.$order->id, ['status' => OrderStatusEnum::PROCESSING->value])
        ->assertSuccessful();

    Mail::assertNotSent(OrderStatusUpdatedMail::class);
});

test('with queueing enabled the email is queued instead of sent', function () {
    Mail::fake();
    config(['mail.store.queue' => true]);
    $product = Product::factory()->create(['price' => 300]);
    User::factory()->create(['mobile' => '01055550009', 'email' => 'queued@gmail.com']);

    postJson('/api/orders/guest', storeGuestPayload($product, '01055550009'))->assertCreated();

    Mail::assertQueued(OrderCreatedMail::class, fn (OrderCreatedMail $mail) => ! $mail->forAdmin && $mail->hasTo('queued@gmail.com'));
    expect(customerOrderMails())->toHaveCount(0);
});

test('the welcome and status emails render in Arabic', function () {
    $user = User::factory()->create(['name' => 'Mona', 'email' => 'mona@gmail.com']);
    $order = Order::factory()->create(['user_id' => $user->id]);

    expect((new WelcomeMail($user))->render())->toContain('dir="rtl"')->toContain('أهلاً Mona')
        ->and((new OrderStatusUpdatedMail($order, 'SHIPPED'))->render())->toContain('تم الشحن')->toContain('#'.$order->id);
});
