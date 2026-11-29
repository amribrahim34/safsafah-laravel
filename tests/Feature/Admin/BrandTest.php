<?php

use App\Models\Admin;
use App\Models\Brand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

test('can list brands', function () {
    $admin = Admin::factory()->create();
    Brand::factory()->count(3)->create();

    Sanctum::actingAs($admin, ['*']);
    $response = $this->getJson('/api/admin/brands');

    $response->assertStatus(200)
        ->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'name_ar',
                    'name_en',
                    'slug',
                    'description_ar',
                    'description_en',
                    'meta_title_ar',
                    'meta_title_en',
                    'meta_description_ar',
                    'meta_description_en',
                    'logo_url',
                ],
            ],
            'meta',
            'links',
        ]);
});

test('can create, show, update, and delete brand with seo fields', function () {
    $admin = Admin::factory()->create();
    Sanctum::actingAs($admin, ['*']);

    $createResponse = $this->postJson('/api/admin/brands', [
        'name_ar' => 'كوزركس',
        'name_en' => 'COSRX',
        'description_ar' => '<div>علامة كورية للعناية بالبشرة.</div>',
        'description_en' => '<p>Korean skincare brand.</p>',
        'meta_title_ar' => 'كوزركس | صفصفة',
        'meta_title_en' => 'COSRX | Safsafah',
        'meta_description_ar' => 'منتجات كوزركس الأصلية',
        'meta_description_en' => 'Authentic COSRX skincare products.',
    ]);

    $createResponse->assertStatus(201)
        ->assertJsonPath('data.slug', 'cosrx')
        ->assertJsonPath('data.description_ar', 'علامة كورية للعناية بالبشرة.')
        ->assertJsonPath('data.description_en', 'Korean skincare brand.')
        ->assertJsonPath('data.meta_title_ar', 'كوزركس | صفصفة')
        ->assertJsonPath('data.meta_title_en', 'COSRX | Safsafah')
        ->assertJsonPath('data.meta_description_ar', 'منتجات كوزركس الأصلية')
        ->assertJsonPath('data.meta_description_en', 'Authentic COSRX skincare products.');

    $brandId = $createResponse->json('data.id');

    // Second brand with same name_en gets deduplicated slug
    $duplicateResponse = $this->postJson('/api/admin/brands', [
        'name_ar' => 'كوزركس 2',
        'name_en' => 'COSRX',
    ]);
    $duplicateResponse->assertStatus(201)
        ->assertJsonPath('data.slug', 'cosrx-2');

    // Show returns SEO fields
    $this->getJson("/api/admin/brands/{$brandId}")
        ->assertOk()
        ->assertJsonPath('data.slug', 'cosrx')
        ->assertJsonPath('data.meta_title_en', 'COSRX | Safsafah');

    // Reject duplicate slug collision on update
    $secondBrandId = $duplicateResponse->json('data.id');
    $this->putJson("/api/admin/brands/{$secondBrandId}", [
        'name_ar' => 'كوزركس 2',
        'name_en' => 'COSRX',
        'slug' => 'cosrx',
    ])->assertStatus(422);

    // Update brand keeping own slug and editing SEO fields
    $this->putJson("/api/admin/brands/{$brandId}", [
        'name_ar' => 'كوزركس',
        'name_en' => 'COSRX',
        'slug' => 'cosrx-official',
        'description_en' => 'Updated plain description.',
        'meta_title_en' => 'COSRX Official',
        'meta_description_en' => 'Shop COSRX online.',
    ])->assertOk()
        ->assertJsonPath('data.slug', 'cosrx-official')
        ->assertJsonPath('data.description_en', 'Updated plain description.')
        ->assertJsonPath('data.meta_title_en', 'COSRX Official')
        ->assertJsonPath('data.meta_description_en', 'Shop COSRX online.');

    // Delete
    $this->deleteJson("/api/admin/brands/{$secondBrandId}")
        ->assertStatus(204);

    $this->assertDatabaseMissing('brands', ['id' => $secondBrandId]);
});
