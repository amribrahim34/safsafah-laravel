<?php

use App\Models\SkinType;
use App\Models\SkinConcern;
use App\Models\ActiveIngredient;
use App\Models\User;
use function Pest\Laravel\getJson;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

test('can fetch beauty questionnaire options', function () {
    SkinType::factory()->create();
    SkinConcern::factory()->create();
    ActiveIngredient::factory()->create();

    $user = User::factory()->create();
    $response = $this->actingAs($user)->getJson('/api/beauty-questionnaire');

    $response->assertOk()
        ->assertJsonStructure([
            'data' => [
                'skinTypes',
                'skinConcerns',
                'activeIngredients',
            ]
        ]);
});

test('a guest can fetch the questionnaire without signing in', function () {
    SkinType::factory()->create();
    SkinConcern::factory()->create();
    ActiveIngredient::factory()->create();

    getJson('/api/beauty-questionnaire')
        ->assertOk()
        ->assertJsonStructure(['data' => ['skinTypes', 'skinConcerns', 'activeIngredients']]);
});

test('saving the beauty profile still needs an account', function () {
    getJson('/api/beauty-profile')->assertUnauthorized();
});
