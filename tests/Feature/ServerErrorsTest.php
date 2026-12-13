<?php

use App\Models\Admin;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// Both of these answered 500 on the live server.

test('a guest without an Accept header is told to sign in, not given a server error', function () {
    $this->get('/api/orders/paginated')->assertUnauthorized();
});

test('the shop catalog still loads for a request signed in as an admin', function () {
    Product::factory()->create();
    $admin = Admin::factory()->create();

    $this->withToken($admin->createToken('dashboard')->plainTextToken)
        ->getJson('/api/products')
        ->assertOk();
});
