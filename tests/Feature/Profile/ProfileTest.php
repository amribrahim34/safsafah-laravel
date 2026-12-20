<?php

use App\Models\Address;
use App\Models\User;
use function Pest\Laravel\getJson;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

test('user can get their profile', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->getJson('/api/profile');

    $response->assertOk()
        ->assertJsonStructure([
            'data' => [
                'id',
                'name',
                'email',
                'mobile',
                'points',
            ]
        ]);
});

test('user can list their addresses', function () {
    $user = User::factory()->create();
    Address::factory()->count(2)->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->getJson('/api/profile/addresses');

    $response->assertOk();
});

test('user can add an address', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/profile/addresses', [
        'name' => 'Home',
        'details' => '12 Nile St, Cairo',
        'notes' => 'Ring twice',
    ])->assertCreated()
        ->assertJsonPath('data.name', 'Home')
        ->assertJsonPath('data.details', '12 Nile St, Cairo');

    expect(Address::where('user_id', $user->id)->count())->toBe(1);
});

test('adding an address requires the details', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/profile/addresses', ['name' => 'Home'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('details');
});

test('user can update their address', function () {
    $user = User::factory()->create();
    $address = Address::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)->putJson("/api/profile/addresses/{$address->id}", ['details' => 'New street 5'])
        ->assertOk()
        ->assertJsonPath('data.details', 'New street 5');

    expect($address->fresh()->details)->toBe('New street 5');
});

test('user can delete their address', function () {
    $user = User::factory()->create();
    $address = Address::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)->deleteJson("/api/profile/addresses/{$address->id}")->assertNoContent();

    expect(Address::find($address->id))->toBeNull();
});

test('user cannot change or delete another users address', function () {
    $user = User::factory()->create();
    $other = Address::factory()->create();

    $this->actingAs($user)->putJson("/api/profile/addresses/{$other->id}", ['details' => 'Hijacked'])->assertNotFound();
    $this->actingAs($user)->deleteJson("/api/profile/addresses/{$other->id}")->assertNotFound();

    expect($other->fresh()->details)->not->toBe('Hijacked');
});

test('guests cannot manage addresses', function () {
    $this->postJson('/api/profile/addresses', ['details' => 'x'])->assertUnauthorized();
});
