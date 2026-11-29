<?php

use App\Models\Blog;
use App\Models\BlogCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('public blog endpoints enforce status=published AND published_at <= now', function () {
    $category = BlogCategory::factory()->create([
        'name_ar' => 'روتين البشرة',
        'name_en' => 'Skincare Routine',
        'slug'    => 'skincare-routine',
    ]);

    // 1. Live published post (should be visible)
    $livePost = Blog::factory()->published(now()->subHour())->create([
        'title_ar'         => 'أفضل روتين صباحي',
        'title_en'         => 'Best Morning Routine',
        'slug'             => 'best-morning-routine',
        'seo_title'        => 'Best Morning Skincare Routine | Safsafah',
        'meta_description' => 'Step-by-step morning skincare routine for glowing skin.',
        'author_name'      => 'Amr Ibrahim',
        'featured_image'   => 'blogs/morning.jpg',
        'og_image'         => null,
    ]);
    $livePost->blogCategories()->attach($category->id);

    // 2. Draft with null published_at (must NOT be public)
    $draftNull = Blog::factory()->draft(null)->create(['slug' => 'draft-null']);

    // 3. Draft even with past published_at (must NOT be public)
    $draftPastDate = Blog::factory()->draft(now()->subDay())->create(['slug' => 'draft-past-date']);

    // 4. Status published with null published_at (must NOT be public)
    $publishedNoDate = Blog::factory()->create([
        'slug'         => 'published-no-date',
        'status'       => Blog::STATUS_PUBLISHED,
        'published_at' => null,
    ]);

    // 5. Status published with future published_at (scheduled - must NOT be public yet)
    $scheduledPost = Blog::factory()->scheduled(now()->addHour())->create([
        'title_en' => 'Future Scheduled Post',
        'slug'     => 'future-scheduled-post',
    ]);

    // List endpoint only returns livePost
    $listResponse = $this->getJson('/api/blogs');
    $listResponse->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.slug', 'best-morning-routine')
        ->assertJsonPath('data.0.seoTitle', 'Best Morning Skincare Routine | Safsafah')
        ->assertJsonPath('data.0.metaDescription', 'Step-by-step morning skincare routine for glowing skin.')
        ->assertJsonPath('data.0.authorName', 'Amr Ibrahim')
        ->assertJsonPath('data.0.featuredImageUrl', $livePost->featured_image_url)
        ->assertJsonPath('data.0.ogImageUrl', $livePost->featured_image_url)
        ->assertJsonPath('data.0.categories.0.slug', 'skincare-routine')
        ->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'titleAr',
                    'titleEn',
                    'contentAr',
                    'contentEn',
                    'slug',
                    'seoTitle',
                    'metaDescription',
                    'authorName',
                    'featuredImageUrl',
                    'ogImageUrl',
                    'readTime',
                    'publishedAt',
                    'categories' => [
                        '*' => ['id', 'nameAr', 'nameEn', 'slug'],
                    ],
                    'createdAt',
                    'updatedAt',
                ],
            ],
        ]);

    expect($listResponse->json('data.0.publishedAt'))->not->toBeNull()
        ->and($listResponse->json('data.0.updatedAt'))->not->toBeNull();

    // Show endpoint by slug returns livePost with all fields
    $this->getJson('/api/blogs/best-morning-routine')
        ->assertOk()
        ->assertJsonPath('data.slug', 'best-morning-routine')
        ->assertJsonPath('data.seoTitle', 'Best Morning Skincare Routine | Safsafah')
        ->assertJsonPath('data.metaDescription', 'Step-by-step morning skincare routine for glowing skin.')
        ->assertJsonPath('data.authorName', 'Amr Ibrahim')
        ->assertJsonPath('data.featuredImageUrl', $livePost->featured_image_url)
        ->assertJsonPath('data.ogImageUrl', $livePost->featured_image_url)
        ->assertJsonPath('data.categories.0.slug', 'skincare-routine');

    // Non-public posts return 404 by both slug and ID
    foreach ([$draftNull, $draftPastDate, $publishedNoDate, $scheduledPost] as $hidden) {
        $this->getJson("/api/blogs/{$hidden->slug}")->assertStatus(404);
        $this->getJson("/api/blogs/{$hidden->id}")->assertStatus(404);
    }

    // Traveling past scheduledPost's published_at makes it public automatically
    $this->travelTo(now()->addHours(2));

    $this->getJson('/api/blogs')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.slug', 'future-scheduled-post');

    $this->getJson('/api/blogs/future-scheduled-post')
        ->assertOk()
        ->assertJsonPath('data.slug', 'future-scheduled-post');
});

test('GET /api/blogs/{id} and /api/app/blogs/{slugOrId} keep old id-based access working for published posts', function () {
    $post = Blog::factory()->published(now()->subMinutes(10))->create([
        'title_ar'       => 'مقال عربي',
        'title_en'       => null,
        'slug'           => 'مقال-عربي',
        'seo_title'      => 'عنوان مخصص',
        'featured_image' => 'blogs/featured.jpg',
        'og_image'       => 'blogs/og-custom.jpg',
    ]);

    // By numeric ID on website API
    $this->getJson("/api/blogs/{$post->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $post->id)
        ->assertJsonPath('data.slug', 'مقال-عربي')
        ->assertJsonPath('data.seoTitle', 'عنوان مخصص')
        ->assertJsonPath('data.authorName', 'Amr Ibrahim')
        ->assertJsonPath('data.featuredImageUrl', asset('storage/blogs/featured.jpg'))
        ->assertJsonPath('data.ogImageUrl', asset('storage/blogs/og-custom.jpg'));

    // By Arabic slug on website API
    $this->getJson('/api/blogs/' . urlencode('مقال-عربي'))
        ->assertOk()
        ->assertJsonPath('data.id', $post->id)
        ->assertJsonPath('data.slug', 'مقال-عربي');

    // Mobile app API mirrors visibility & SEO fields
    $this->getJson('/api/app/blogs')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.slug', 'مقال-عربي')
        ->assertJsonPath('data.0.seoTitle', 'عنوان مخصص')
        ->assertJsonPath('data.0.authorName', 'Amr Ibrahim');

    $this->getJson("/api/app/blogs/{$post->id}")
        ->assertOk()
        ->assertJsonPath('data.slug', 'مقال-عربي');
});
