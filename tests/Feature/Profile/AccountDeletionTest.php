<?php

use App\Models\Address;
use App\Models\Admin;
use App\Models\Collaborator;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\WishList;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function customerWithData(): array
{
    $user = User::factory()->create(['name' => 'Mona Ali', 'mobile' => '01012345678', 'points' => 50]);
    $used = Address::factory()->create(['user_id' => $user->id]);
    $unused = Address::factory()->create(['user_id' => $user->id]);
    $order = Order::factory()->create(['user_id' => $user->id, 'address_id' => $used->id, 'recipient_phone' => null]);
    WishList::create(['user_id' => $user->id, 'product_id' => Product::factory()->create()->id]);
    $user->beautyProfile()->create([]);
    $user->cart()->create([]);

    return [$user, $order, $used, $unused];
}

function bearer(User $user, string $name = 'auth_token'): array
{
    return ['Authorization' => 'Bearer '.$user->createToken($name)->plainTextToken];
}

test('deleting an account removes personal data and keeps orders with the name', function (string $url) {
    [$user, $order, $used, $unused] = customerWithData();

    $this->deleteJson($url, [], bearer($user))->assertNoContent();

    $user->refresh();
    expect($user->name)->toBe('Mona Ali')
        ->and($user->mobile)->toBeNull()
        ->and($user->email)->toBe("deleted-{$user->id}@guest.safsafah.com")
        ->and($user->google_id)->toBeNull()
        ->and($user->points)->toBe(0)
        ->and($user->anonymized_at)->not->toBeNull()
        ->and($user->tokens()->count())->toBe(0)
        ->and($user->wishList()->count())->toBe(0)
        ->and($user->beautyProfile()->count())->toBe(0)
        ->and($user->cart()->count())->toBe(0);
    expect($order->refresh()->user_id)->toBe($user->id)
        ->and($order->address_id)->toBe($used->id)
        ->and($order->recipient_phone)->toBe('01012345678')
        ->and(Address::find($unused->id))->toBeNull();
})->with(['/api/profile', '/api/app/profile']);

test('a guest checkout token cannot delete the account', function () {
    [$user] = customerWithData();

    $this->deleteJson('/api/profile', [], bearer($user, 'guest_token'))->assertForbidden();

    expect($user->refresh()->anonymized_at)->toBeNull();
});

test('a collaborator cannot be deleted', function () {
    $collaborator = Collaborator::factory()->create();

    $this->deleteJson('/api/profile', [], bearer($collaborator->user))->assertStatus(409);

    expect($collaborator->user->refresh()->anonymized_at)->toBeNull();
});

test('an admin token is refused on the customer endpoint', function () {
    $this->actingAs(Admin::factory()->create(), 'sanctum')->deleteJson('/api/profile')->assertForbidden();
});

test('a signed out visitor cannot delete anything', function () {
    $this->deleteJson('/api/profile')->assertUnauthorized();
});

test('an admin can delete a customer, twice without harm, and sees no contact data', function () {
    [$user] = customerWithData();
    $admin = Admin::factory()->create();

    $this->actingAs($admin, 'sanctum')->deleteJson("/api/admin/users/{$user->id}")->assertNoContent();
    $first = $user->refresh()->anonymized_at;
    $this->actingAs($admin, 'sanctum')->deleteJson("/api/admin/users/{$user->id}")->assertNoContent();

    expect($user->refresh()->anonymized_at->eq($first))->toBeTrue();
    $this->actingAs($admin, 'sanctum')->getJson("/api/admin/users/{$user->id}")
        ->assertOk()
        ->assertJsonPath('data.name', 'Mona Ali')
        ->assertJsonPath('data.email', null)
        ->assertJsonPath('data.addresses', [])
        ->assertJsonPath('data.deleted_at', $first->toDateTimeString());
});

test('a customer cannot use the admin endpoint', function () {
    [$user] = customerWithData();

    $this->deleteJson("/api/admin/users/{$user->id}", [], bearer($user))->assertForbidden();
});

test('the same mobile is not matched to the deleted account again', function () {
    [$user] = customerWithData();

    $this->deleteJson('/api/profile', [], bearer($user))->assertNoContent();

    expect(app(\App\Services\Admin\ManualOrderService::class)->findCustomer('01012345678'))->toBeNull();
});
