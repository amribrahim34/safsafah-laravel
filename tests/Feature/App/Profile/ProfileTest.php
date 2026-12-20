<?php

use App\Models\Address;
use App\Models\User;
use function Pest\Laravel\getJson;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

test('user can get their profile', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->getJson('/api/app/profile');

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

    $response = $this->actingAs($user)->getJson('/api/app/profile/addresses');

    $response->assertOk();
});

test('user can add, update and delete an address', function () {
    $user = User::factory()->create();

    $id = $this->actingAs($user)->postJson('/api/app/profile/addresses', [
        'name' => 'Home',
        'details' => '12 Nile St, Cairo',
    ])->assertCreated()->json('data.id');

    $this->actingAs($user)->putJson("/api/app/profile/addresses/{$id}", ['details' => 'New street 5'])
        ->assertOk()
        ->assertJsonPath('data.details', 'New street 5');

    $this->actingAs($user)->deleteJson("/api/app/profile/addresses/{$id}")->assertNoContent();

    expect(Address::find($id))->toBeNull();
});

test('user cannot change another users address', function () {
    $user = User::factory()->create();
    $other = Address::factory()->create();

    $this->actingAs($user)->putJson("/api/app/profile/addresses/{$other->id}", ['details' => 'Hijacked'])->assertNotFound();
});
