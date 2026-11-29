<?php

use App\Models\Admin;
use App\Models\Blog;
use App\Models\BlogCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

test('blogs SEO and authorship migration adds expected columns, indexes, and backfills existing rows', function () {
    $migration = require database_path('migrations/2026_11_29_000003_add_seo_and_authorship_fields_to_blogs_table.php');

    // Verify indexes and columns exist after fresh migration
    expect(Schema::hasColumns('blogs', [
        'slug',
        'seo_title',
        'meta_description',
        'author_name',
        'status',
        'published_at',
        'updated_at',
        'og_image',
    ]))->toBeTrue();

    $indexes = collect(Schema::getIndexes('blogs'));
    expect($indexes->contains(fn ($idx) => $idx['columns'] === ['slug'] && $idx['unique']))->toBeTrue()
        ->and($indexes->contains(fn ($idx) => $idx['columns'] === ['published_at']))->toBeTrue()
        ->and($indexes->contains(fn ($idx) => $idx['columns'] === ['status']))->toBeTrue();

    // Roll back to pre-migration schema, seed legacy rows, and re-run migration
    $migration->down();

    $legacyPublishedId = DB::table('blogs')->insertGetId([
        'title_ar'     => 'مقال منشور سابقا',
        'content_ar'   => 'محتوى',
        'slug'         => 'legacy-published',
        'published_at' => now()->subDay(),
        'created_at'   => now(),
        'updated_at'   => now(),
    ]);

    $legacyDraftId = DB::table('blogs')->insertGetId([
        'title_ar'     => 'مسودة سابقة',
        'content_ar'   => 'محتوى',
        'slug'         => 'legacy-draft',
        'published_at' => null,
        'created_at'   => now(),
        'updated_at'   => now(),
    ]);

    $migration->up();

    expect(DB::table('blogs')->where('id', $legacyPublishedId)->value('status'))->toBe('published')
        ->and(DB::table('blogs')->where('id', $legacyPublishedId)->value('author_name'))->toBe('Amr Ibrahim')
        ->and(DB::table('blogs')->where('id', $legacyDraftId)->value('status'))->toBe('draft')
        ->and(DB::table('blogs')->where('id', $legacyDraftId)->value('author_name'))->toBe('Amr Ibrahim');
});

test('creating a blog defaults author_name and status, auto-generates unique English or Arabic-safe slugs, and falls back og_image to featured_image', function () {
    Storage::fake('public');
    $admin = Admin::factory()->create();
    Sanctum::actingAs($admin, ['*']);

    $category = BlogCategory::factory()->create();

    // 1. English title present -> slug generated from title_en (transliterated)
    $first = $this->postJson('/api/admin/blogs', [
        'title_ar'          => 'دليل فيتامين سي',
        'title_en'          => "L'Oréal Vitamin C Guide!",
        'content_ar'        => '<p>محتوى المقال العربي المفصل.</p>',
        'content_en'        => '<p>English content.</p>',
        'seo_title'         => 'Vitamin C Skincare SEO Title',
        'meta_description'  => 'Learn how to layer Vitamin C safely in your morning skincare routine.',
        'blog_category_ids' => [$category->id],
        'featured_image'    => UploadedFile::fake()->image('hero.jpg'),
    ]);

    $first->assertStatus(201)
        ->assertJsonPath('data.slug', 'loreal-vitamin-c-guide')
        ->assertJsonPath('data.author_name', 'Amr Ibrahim')
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.seo_title', 'Vitamin C Skincare SEO Title')
        ->assertJsonPath('data.meta_description', 'Learn how to layer Vitamin C safely in your morning skincare routine.');

    expect($first->json('data.featured_image_url'))->not->toBeNull()
        ->and($first->json('data.og_image_url'))->toBe($first->json('data.featured_image_url'));

    // 2. Duplicate English title without explicit slug -> deduplicates with -2
    $second = $this->postJson('/api/admin/blogs', [
        'title_ar'   => 'دليل فيتامين سي 2',
        'title_en'   => "L'Oréal Vitamin C Guide!",
        'content_ar' => '<p>محتوى آخر.</p>',
    ]);

    $second->assertStatus(201)
        ->assertJsonPath('data.slug', 'loreal-vitamin-c-guide-2');

    // 3. No English title -> Arabic-safe slug, with -2 deduplication on duplicate Arabic title
    $arabicFirst = $this->postJson('/api/admin/blogs', [
        'title_ar'    => 'روتين العناية بالبشرة؟ ممتاز!',
        'content_ar'  => '<p>محتوى عربي</p>',
        'author_name' => 'Dr. Sara Ali',
        'og_image'    => 'https://cdn.example.com/custom-og.jpg',
    ]);

    $arabicFirst->assertStatus(201)
        ->assertJsonPath('data.slug', 'روتين-العناية-بالبشرة-ممتاز')
        ->assertJsonPath('data.author_name', 'Dr. Sara Ali')
        ->assertJsonPath('data.og_image_url', 'https://cdn.example.com/custom-og.jpg');

    $arabicSecond = $this->postJson('/api/admin/blogs', [
        'title_ar'   => 'روتين العناية بالبشرة؟ ممتاز!',
        'content_ar' => '<p>محتوى عربي مكرر</p>',
    ]);

    $arabicSecond->assertStatus(201)
        ->assertJsonPath('data.slug', 'روتين-العناية-بالبشرة-ممتاز-2');
});

test('slug validation enforces uniqueness, valid characters, and editability', function () {
    $admin = Admin::factory()->create();
    Sanctum::actingAs($admin, ['*']);

    $existing = Blog::factory()->create(['slug' => 'existing-post']);

    // Duplicate explicit slug on create -> 422
    $this->postJson('/api/admin/blogs', [
        'title_ar'   => 'عنوان',
        'title_en'   => 'Something Else',
        'content_ar' => 'محتوى',
        'slug'       => 'existing-post',
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['slug']);

    // Case-only duplicate slug -> 422
    $this->postJson('/api/admin/blogs', [
        'title_ar'   => 'عنوان',
        'content_ar' => 'محتوى',
        'slug'       => 'EXISTING-POST',
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['slug']);

    // Invalid characters in slug -> 422
    $this->postJson('/api/admin/blogs', [
        'title_ar'   => 'عنوان',
        'content_ar' => 'محتوى',
        'slug'       => 'invalid slug/with spaces',
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['slug']);

    // Create with custom Arabic slug -> 201
    $created = $this->postJson('/api/admin/blogs', [
        'title_ar'   => 'عنوان',
        'title_en'   => 'Ignored English Title',
        'content_ar' => 'محتوى',
        'slug'       => 'مقال-مخصص-2026',
    ]);
    $created->assertStatus(201)
        ->assertJsonPath('data.slug', 'مقال-مخصص-2026');

    $createdId = $created->json('data.id');

    // Updating to another post's slug -> 422
    $this->putJson("/api/admin/blogs/{$createdId}", [
        'slug' => $existing->slug,
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['slug']);

    // Updating keeping own slug -> 200
    $this->putJson("/api/admin/blogs/{$createdId}", [
        'slug'      => 'مقال-مخصص-2026',
        'seo_title' => 'Updated SEO Title',
    ])->assertOk()
        ->assertJsonPath('data.slug', 'مقال-مخصص-2026')
        ->assertJsonPath('data.seo_title', 'Updated SEO Title');
});

test('slug never changes after publishing unless edited explicitly, while drafts update slug when title changes', function () {
    $admin = Admin::factory()->create();
    Sanctum::actingAs($admin, ['*']);

    // Draft updates slug when title changes without explicit slug
    $draft = Blog::factory()->draft()->create([
        'title_ar' => 'مسودة أولى',
        'title_en' => 'Initial Draft Title',
        'slug'     => 'initial-draft-title',
    ]);

    $this->putJson("/api/admin/blogs/{$draft->id}", [
        'title_en' => 'Refined Draft Title',
    ])->assertOk()
        ->assertJsonPath('data.slug', 'refined-draft-title');

    // Publish the post
    $this->putJson("/api/admin/blogs/{$draft->id}", [
        'status'       => 'published',
        'published_at' => now()->subMinute()->toDateTimeString(),
    ])->assertOk()
        ->assertJsonPath('data.slug', 'refined-draft-title')
        ->assertJsonPath('data.status', 'published');

    // Updating title_en or title_ar (or sending empty slug) after publishing must NOT change slug
    $this->putJson("/api/admin/blogs/{$draft->id}", [
        'title_ar' => 'عنوان معدل بعد النشر',
        'title_en' => 'Completely New Headline After Publish',
    ])->assertOk()
        ->assertJsonPath('data.slug', 'refined-draft-title');

    $this->putJson("/api/admin/blogs/{$draft->id}", [
        'title_en' => 'Another Headline',
        'slug'     => '',
    ])->assertOk()
        ->assertJsonPath('data.slug', 'refined-draft-title');

    // Explicitly editing slug after publishing DOES update slug
    $this->putJson("/api/admin/blogs/{$draft->id}", [
        'slug' => 'explicitly-edited-published-slug',
    ])->assertOk()
        ->assertJsonPath('data.slug', 'explicitly-edited-published-slug');
});

test('validation enforces meta_description max 160 chars, valid status, and publish-date rules', function () {
    $admin = Admin::factory()->create();
    Sanctum::actingAs($admin, ['*']);

    // meta_description > 160 chars -> 422
    $this->postJson('/api/admin/blogs', [
        'title_ar'         => 'عنوان',
        'content_ar'       => 'محتوى',
        'meta_description' => str_repeat('a', 161),
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['meta_description']);

    // meta_description == 160 chars -> 201
    $this->postJson('/api/admin/blogs', [
        'title_ar'         => 'عنوان مقبول',
        'content_ar'       => 'محتوى',
        'meta_description' => str_repeat('a', 160),
    ])->assertStatus(201);

    // Invalid status -> 422
    $this->postJson('/api/admin/blogs', [
        'title_ar'   => 'عنوان',
        'content_ar' => 'محتوى',
        'status'     => 'archived',
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['status']);

    // Publishing on create without published_at -> 422
    $this->postJson('/api/admin/blogs', [
        'title_ar'   => 'عنوان',
        'content_ar' => 'محتوى',
        'status'     => 'published',
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['published_at']);

    // Invalid published_at date -> 422
    $this->postJson('/api/admin/blogs', [
        'title_ar'     => 'عنوان',
        'content_ar'   => 'محتوى',
        'status'       => 'published',
        'published_at' => 'not-a-valid-date',
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['published_at']);

    // Publishing with a future published_at -> 201 (scheduled)
    $scheduled = $this->postJson('/api/admin/blogs', [
        'title_ar'     => 'مقال مجدول',
        'title_en'     => 'Scheduled Post',
        'content_ar'   => 'محتوى',
        'status'       => 'published',
        'published_at' => now()->addDays(2)->toDateTimeString(),
    ]);
    $scheduled->assertStatus(201)
        ->assertJsonPath('data.status', 'published');

    // Draft updated to published without published_at -> 422
    $draft = Blog::factory()->draft()->create();
    $this->putJson("/api/admin/blogs/{$draft->id}", [
        'status' => 'published',
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['published_at']);

    // Published post cannot clear published_at to null while keeping status published -> 422
    $published = Blog::factory()->published()->create();
    $this->putJson("/api/admin/blogs/{$published->id}", [
        'status'       => 'published',
        'published_at' => null,
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['published_at']);

    // Partial update on published post without sending published_at succeeds -> 200
    $this->putJson("/api/admin/blogs/{$published->id}", [
        'seo_title' => 'Updated Title Only',
    ])->assertOk()
        ->assertJsonPath('data.seo_title', 'Updated Title Only');
});

test('admin can filter blogs by status, upload og_image, and delete stored media cleanly', function () {
    Storage::fake('public');
    $admin = Admin::factory()->create();
    Sanctum::actingAs($admin, ['*']);

    $created = $this->post('/api/admin/blogs', [
        'title_ar'       => 'مقال مع صورة',
        'content_ar'     => '<p>محتوى</p>',
        'status'         => 'published',
        'published_at'   => now()->subMinute()->toDateTimeString(),
        'featured_image' => UploadedFile::fake()->image('featured.jpg'),
        'og_image'       => UploadedFile::fake()->image('og.jpg'),
    ], ['Accept' => 'application/json']);

    $created->assertStatus(201);
    $blogId = $created->json('data.id');
    $blog = Blog::findOrFail($blogId);

    expect($blog->featured_image)->not->toBeNull()
        ->and($blog->og_image)->not->toBeNull()
        ->and($created->json('data.og_image_url'))->toBe(asset('storage/' . $blog->og_image))
        ->and($created->json('data.og_image_url'))->not->toBe($created->json('data.featured_image_url'));

    Storage::disk('public')->assertExists($blog->featured_image);
    Storage::disk('public')->assertExists($blog->og_image);

    Blog::factory()->draft()->create(['title_ar' => 'مسودة']);

    $this->getJson('/api/admin/blogs?status=published')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $blogId);

    $this->deleteJson("/api/admin/blogs/{$blogId}")->assertStatus(204);

    Storage::disk('public')->assertMissing($blog->featured_image);
    Storage::disk('public')->assertMissing($blog->og_image);
    $this->assertDatabaseMissing('blogs', ['id' => $blogId]);
});

test('blog image upload endpoint requires authenticated admin and validates jpg/png/webp up to 3MB', function () {
    Storage::fake('public');

    // Unauthenticated request -> 401
    $this->postJson('/api/admin/blogs/upload-image', [
        'image' => UploadedFile::fake()->image('photo.jpg', 640, 480),
    ])->assertStatus(401);

    // Non-admin user -> 403
    $customer = User::factory()->create();
    Sanctum::actingAs($customer, ['*']);
    $this->postJson('/api/admin/blogs/upload-image', [
        'image' => UploadedFile::fake()->image('photo.jpg', 640, 480),
    ])->assertStatus(403);

    // Authenticated admin
    $admin = Admin::factory()->create();
    Sanctum::actingAs($admin, ['*']);

    // Missing image -> 422
    $this->postJson('/api/admin/blogs/upload-image', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['image']);

    // Unsupported file type (gif, svg, pdf) -> 422
    $this->postJson('/api/admin/blogs/upload-image', [
        'image' => UploadedFile::fake()->image('anim.gif', 100, 100),
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['image']);

    $this->postJson('/api/admin/blogs/upload-image', [
        'image' => UploadedFile::fake()->create('vector.svg', 50, 'image/svg+xml'),
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['image']);

    // Exceeds 3MB (3072 KB) -> 422
    $this->postJson('/api/admin/blogs/upload-image', [
        'image' => UploadedFile::fake()->create('huge.jpg', 3073, 'image/jpeg'),
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['image']);

    // Valid jpg, png, webp -> 201 + stored on public disk + public URL + dimensions
    foreach ([
        ['name' => 'skincare-guide.jpg', 'width' => 800, 'height' => 600],
        ['name' => 'routine-chart.png', 'width' => 1024, 'height' => 512],
        ['name' => 'صورة-عربية.webp', 'width' => 640, 'height' => 360],
    ] as $case) {
        $response = $this->post('/api/admin/blogs/upload-image', [
            'image' => UploadedFile::fake()->image($case['name'], $case['width'], $case['height']),
        ], ['Accept' => 'application/json']);

        $response->assertStatus(201)
            ->assertJsonPath('data.width', $case['width'])
            ->assertJsonPath('data.height', $case['height']);

        $path = $response->json('data.path');
        $url = $response->json('data.url');

        expect($path)->toStartWith('blogs/content/')
            ->and($url)->toBe(asset('storage/' . $path))
            ->and($response->json('url'))->toBe($url);

        Storage::disk('public')->assertExists($path);
    }
});
