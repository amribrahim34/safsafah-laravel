<?php

use App\Models\Category;
use App\Models\Admin;
use Laravel\Sanctum\Sanctum;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('can list categories', function () {
    $admin = Admin::factory()->create();
    Category::factory()->count(3)->create();

    Sanctum::actingAs($admin, ['*']);
    $response = $this->getJson('/api/admin/categories');

    $response->assertStatus(200)
        ->assertJsonStructure([
            'data' => [
                '*' => ['id', 'name_ar', 'name_en']
            ],
            'meta',
            'links'
        ]);
});

test('can create category', function () {
    $admin = Admin::factory()->create();
    $data = [
        'name_ar' => 'Test Cat AR',
        'name_en' => 'Test Cat EN',
    ];

    Sanctum::actingAs($admin, ['*']);
    $response = $this->postJson('/api/admin/categories', $data);

    $response->assertStatus(201)
        ->assertJsonFragment($data);

    $this->assertDatabaseHas('categories', $data);
});

test('can show category', function () {
    $admin = Admin::factory()->create();
    $category = Category::factory()->create();

    Sanctum::actingAs($admin, ['*']);
    $response = $this->getJson("/api/admin/categories/{$category->id}");

    $response->assertStatus(200)
        ->assertJsonFragment([
            'id' => $category->id,
            'name_ar' => $category->name_ar,
            'name_en' => $category->name_en,
        ]);
});

test('can update category', function () {
    $admin = Admin::factory()->create();
    $category = Category::factory()->create();

    $data = [
        'name_ar' => 'Updated Cat AR',
        'name_en' => 'Updated Cat EN',
    ];

    Sanctum::actingAs($admin, ['*']);
    $response = $this->putJson("/api/admin/categories/{$category->id}", $data);

    $response->assertStatus(200)
        ->assertJsonFragment($data);

    $this->assertDatabaseHas('categories', $data);
});

test('can delete category', function () {
    $admin = Admin::factory()->create();
    $category = Category::factory()->create();

    Sanctum::actingAs($admin, ['*']);
    $response = $this->deleteJson("/api/admin/categories/{$category->id}");

    $response->assertStatus(204);

    $this->assertDatabaseMissing('categories', ['id' => $category->id]);
});

test('can create and update category with seo fields and auto-generated deduplicated slug', function () {
    $admin = Admin::factory()->create();
    Sanctum::actingAs($admin, ['*']);

    $first = $this->postJson('/api/admin/categories', [
        'name_ar'             => 'العناية بالبشرة',
        'name_en'             => 'Skin Care',
        'description_ar'      => '<p>مقدمة عن العناية بالبشرة.</p>',
        'description_en'      => '<b>Gentle</b> daily skincare essentials.',
        'meta_title_ar'       => 'العناية بالبشرة | صفصافة',
        'meta_title_en'       => 'Skin Care | Safsafah',
        'meta_description_ar' => 'وصف ميتا عربي',
        'meta_description_en' => 'Meta description in English',
    ]);

    $first->assertStatus(201)
        ->assertJsonPath('data.slug', 'skin-care')
        ->assertJsonPath('data.description_ar', 'مقدمة عن العناية بالبشرة.')
        ->assertJsonPath('data.description_en', 'Gentle daily skincare essentials.')
        ->assertJsonPath('data.meta_title_ar', 'العناية بالبشرة | صفصافة')
        ->assertJsonPath('data.meta_title_en', 'Skin Care | Safsafah')
        ->assertJsonPath('data.meta_description_ar', 'وصف ميتا عربي')
        ->assertJsonPath('data.meta_description_en', 'Meta description in English');

    $second = $this->postJson('/api/admin/categories', [
        'name_ar' => 'العناية بالبشرة 2',
        'name_en' => 'Skin Care',
    ]);

    $second->assertStatus(201)
        ->assertJsonPath('data.slug', 'skin-care-2');

    $secondId = $second->json('data.id');

    // Reject duplicate slug from another category
    $this->putJson("/api/admin/categories/{$secondId}", [
        'name_ar' => 'العناية بالبشرة 2',
        'name_en' => 'Skin Care',
        'slug'    => 'skin-care',
    ])->assertStatus(422);

    // Allow updating own slug and SEO fields
    $this->putJson("/api/admin/categories/{$secondId}", [
        'name_ar'             => 'العناية بالبشرة 2',
        'name_en'             => 'Skin Care 2',
        'slug'                => 'custom-skincare',
        'description_en'      => 'Plain text intro.',
        'meta_title_en'       => 'Custom Title',
        'meta_description_en' => 'Custom Meta',
    ])->assertOk()
        ->assertJsonPath('data.slug', 'custom-skincare')
        ->assertJsonPath('data.description_en', 'Plain text intro.')
        ->assertJsonPath('data.meta_title_en', 'Custom Title')
        ->assertJsonPath('data.meta_description_en', 'Custom Meta');
});
