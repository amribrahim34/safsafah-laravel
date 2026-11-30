<?php

use App\Jobs\ExtractVideoThumbnailJob;
use App\Models\Admin;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductMedia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function fakeMp4File(string $name = 'clip.mp4'): UploadedFile
{
    $mp4Header = "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2mp41";

    return UploadedFile::fake()->createWithContent($name, $mp4Header);
}

function fakeWebmFile(string $name = 'clip.webm'): UploadedFile
{
    $webmHeader = "\x1A\x45\xDF\xA3\x9F\x42\x86\x81\x01\x42\xF7\x81\x01\x42\xF2\x81\x04\x42\xF3\x81\x08\x42\x82\x84webm\x42\x87\x81\x02\x42\x85\x81\x02";

    return UploadedFile::fake()->createWithContent($name, $webmHeader);
}

function actAsAdmin(): Admin
{
    $admin = Admin::factory()->create();
    Sanctum::actingAs($admin, ['*']);

    return $admin;
}

test('admin product media endpoints require authenticated admin', function () {
    $product = Product::factory()->create(['image' => null]);

    $this->postJson("/api/admin/products/{$product->id}/media", [])
        ->assertStatus(401);
});

test('can upload multiple images and videos with alt texts, random UUID names under products/{id}, and first image becomes primary', function () {
    Storage::fake('public');
    actAsAdmin();

    $product = Product::factory()->create(['image' => null]);

    $response = $this->post("/api/admin/products/{$product->id}/media", [
        'files' => [
            fakeMp4File('Demo Video.mp4'),
            UploadedFile::fake()->image('Front View.jpg', 600, 400),
            UploadedFile::fake()->image('Back View.webp', 800, 800),
        ],
        'alt_ar' => ['فيديو تعريفي', 'صورة أمامية', 'صورة خلفية'],
        'alt_en' => ['Intro video', 'Front view', 'Back view'],
    ], ['Accept' => 'application/json']);

    $response->assertStatus(201)
        ->assertJsonCount(3, 'data')
        ->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'type',
                    'url',
                    'thumbnail_url',
                    'alt_ar',
                    'alt_en',
                    'sort_order',
                    'is_primary',
                    'mime',
                    'size_bytes',
                ],
            ],
        ]);

    $items = $response->json('data');

    // Video uploaded first cannot be primary; first image (index 1) becomes primary.
    expect($items[0]['type'])->toBe('video')
        ->and($items[0]['is_primary'])->toBeFalse()
        ->and($items[0]['sort_order'])->toBe(0)
        ->and($items[0]['mime'])->toBe('video/mp4')
        ->and($items[0]['thumbnail_url'])->toBeNull()
        ->and($items[1]['type'])->toBe('image')
        ->and($items[1]['is_primary'])->toBeTrue()
        ->and($items[1]['sort_order'])->toBe(1)
        ->and($items[1]['mime'])->toBe('image/jpeg')
        ->and($items[1]['alt_ar'])->toBe('صورة أمامية')
        ->and($items[1]['alt_en'])->toBe('Front view')
        ->and($items[2]['type'])->toBe('image')
        ->and($items[2]['is_primary'])->toBeFalse()
        ->and($items[2]['sort_order'])->toBe(2)
        ->and($items[2]['mime'])->toBe('image/webp');

    $mediaRows = ProductMedia::query()->where('product_id', $product->id)->orderBy('sort_order')->get();
    expect($mediaRows)->toHaveCount(3);

    foreach ($mediaRows as $row) {
        Storage::disk('public')->assertExists($row->path);
        expect($row->path)->toStartWith("products/{$product->id}/");
        expect(basename($row->path))->not->toContain('Front')
            ->and(basename($row->path))->not->toContain('Demo');
        expect(Str::isUuid(pathinfo($row->path, PATHINFO_FILENAME)))->toBeTrue();
    }

    expect($mediaRows[1]->width)->toBe(600)
        ->and($mediaRows[1]->height)->toBe(400);

    $product->refresh();
    expect($product->image)->toBe($mediaRows[1]->path);

    // Second upload appends at end and keeps existing primary
    $secondUpload = $this->post("/api/admin/products/{$product->id}/media", [
        'files' => [
            fakeWebmFile('second.webm'),
            UploadedFile::fake()->image('side.png', 300, 300),
        ],
    ], ['Accept' => 'application/json']);

    $secondUpload->assertStatus(201)
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.sort_order', 3)
        ->assertJsonPath('data.0.is_primary', false)
        ->assertJsonPath('data.1.sort_order', 4)
        ->assertJsonPath('data.1.is_primary', false);

    // GET /products/{id} returns full media list and image_url
    $show = $this->getJson("/api/admin/products/{$product->id}");
    $show->assertOk()
        ->assertJsonPath('data.image_url', $product->image_url)
        ->assertJsonCount(5, 'data.media')
        ->assertJsonPath('data.media.1.is_primary', true);
});

test('rejects oversize files, disallowed types, and finfo-spoofed files with localized messages', function () {
    Storage::fake('public');
    actAsAdmin();

    $product = Product::factory()->create(['image' => null]);

    // 1. Oversize image (> 5120 KB) -> English and Arabic 422
    $oversizeImage = UploadedFile::fake()->create('huge.jpg', 5121, 'image/jpeg');
    $this->post("/api/admin/products/{$product->id}/media", [
        'files' => [$oversizeImage],
    ], ['Accept' => 'application/json', 'Accept-Language' => 'en'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['files.0']);

    $arError = $this->post("/api/admin/products/{$product->id}/media", [
        'files' => [$oversizeImage],
    ], ['Accept' => 'application/json', 'Accept-Language' => 'ar']);
    $arError->assertStatus(422);
    expect($arError->json('errors')['files.0'][0])->toContain('5 ميجابايت');

    // 2. Oversize video (> 51200 KB)
    $oversizeVideo = UploadedFile::fake()->create('huge.mp4', 51201, 'video/mp4');
    $this->post("/api/admin/products/{$product->id}/media", [
        'files' => [$oversizeVideo],
    ], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['files.0']);

    // 3. Disallowed SVG and GIF
    $this->post("/api/admin/products/{$product->id}/media", [
        'files' => [UploadedFile::fake()->create('xss.svg', 10, 'image/svg+xml')],
    ], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['files.0']);

    $this->post("/api/admin/products/{$product->id}/media", [
        'files' => [UploadedFile::fake()->image('anim.gif', 50, 50)],
    ], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['files.0']);

    // 4. Spoofed MIME detected by finfo (SVG payload disguised with .jpg extension)
    $spoofedJpg = UploadedFile::fake()->createWithContent('spoof.jpg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
    $this->post("/api/admin/products/{$product->id}/media", [
        'files' => [$spoofedJpg],
    ], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['files.0']);

    // 5. Spoofed video detected by finfo (plain text disguised as .mp4)
    $spoofedMp4 = UploadedFile::fake()->createWithContent('spoof.mp4', 'not an mp4 file');
    $this->post("/api/admin/products/{$product->id}/media", [
        'files' => [$spoofedMp4],
    ], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['files.0']);

    expect(ProductMedia::query()->where('product_id', $product->id)->count())->toBe(0);
});

test('enforces per-request batch limit and per-product image/video limits with 422', function () {
    Storage::fake('public');
    actAsAdmin();

    $product = Product::factory()->create(['image' => null]);

    // >10 files in a single request -> 422
    $elevenFiles = [];
    for ($i = 0; $i < 11; $i++) {
        $elevenFiles[] = UploadedFile::fake()->image("img{$i}.jpg", 50, 50);
    }

    $this->post("/api/admin/products/{$product->id}/media", [
        'files' => $elevenFiles,
    ], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['files']);

    // Upload 10 images -> succeeds
    $tenImages = [];
    for ($i = 0; $i < 10; $i++) {
        $tenImages[] = UploadedFile::fake()->image("img{$i}.jpg", 50, 50);
    }

    $this->post("/api/admin/products/{$product->id}/media", [
        'files' => $tenImages,
    ], ['Accept' => 'application/json'])
        ->assertStatus(201);

    // 11th image -> 422
    $this->post("/api/admin/products/{$product->id}/media", [
        'files' => [UploadedFile::fake()->image('extra.jpg', 50, 50)],
    ], ['Accept' => 'application/json', 'Accept-Language' => 'en'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['files']);

    // Upload 3 videos -> succeeds, 4th video -> 422
    $this->post("/api/admin/products/{$product->id}/media", [
        'files' => [fakeMp4File('v1.mp4'), fakeMp4File('v2.mp4'), fakeWebmFile('v3.webm')],
    ], ['Accept' => 'application/json'])
        ->assertStatus(201);

    $overVideoAr = $this->post("/api/admin/products/{$product->id}/media", [
        'files' => [fakeMp4File('v4.mp4')],
    ], ['Accept' => 'application/json', 'Accept-Language' => 'ar']);

    $overVideoAr->assertStatus(422)
        ->assertJsonValidationErrors(['files']);
    expect($overVideoAr->json('errors.files.0'))->toContain('3');

    expect(ProductMedia::query()->where('product_id', $product->id)->count())->toBe(13);
});

test('can update alt metadata, reorder media atomically, set primary image, and reject setting video as primary', function () {
    Storage::fake('public');
    actAsAdmin();

    $product = Product::factory()->create(['image' => null]);

    $upload = $this->post("/api/admin/products/{$product->id}/media", [
        'files' => [
            UploadedFile::fake()->image('one.jpg', 100, 100),
            UploadedFile::fake()->image('two.png', 100, 100),
            fakeMp4File('three.mp4'),
        ],
    ], ['Accept' => 'application/json'])->assertStatus(201);

    $m1 = $upload->json('data.0');
    $m2 = $upload->json('data.1');
    $m3 = $upload->json('data.2');

    // PATCH metadata
    $this->patchJson("/api/admin/products/{$product->id}/media/{$m2['id']}", [
        'alt_ar' => 'وصف عربي محدث',
        'alt_en' => 'Updated English alt',
    ])->assertOk()
        ->assertJsonPath('data.alt_ar', 'وصف عربي محدث')
        ->assertJsonPath('data.alt_en', 'Updated English alt');

    // Reorder validation errors: missing id, duplicate id, foreign id
    $otherProduct = Product::factory()->create(['image' => null]);
    $otherMedia = ProductMedia::factory()->create(['product_id' => $otherProduct->id]);

    $this->putJson("/api/admin/products/{$product->id}/media/order", [
        'ids' => [$m1['id'], $m2['id']],
    ])->assertStatus(422)->assertJsonValidationErrors(['ids']);

    $this->putJson("/api/admin/products/{$product->id}/media/order", [
        'ids' => [$m1['id'], $m1['id'], $m2['id'], $m3['id']],
    ])->assertStatus(422)->assertJsonValidationErrors(['ids']);

    $this->putJson("/api/admin/products/{$product->id}/media/order", [
        'ids' => [$m1['id'], $m2['id'], $otherMedia->id],
    ])->assertStatus(422)->assertJsonValidationErrors(['ids']);

    // Valid reorder
    $this->putJson("/api/admin/products/{$product->id}/media/order", [
        'ids' => [$m3['id'], $m2['id'], $m1['id']],
    ])->assertOk()
        ->assertJsonPath('data.0.id', $m3['id'])
        ->assertJsonPath('data.0.sort_order', 0)
        ->assertJsonPath('data.1.id', $m2['id'])
        ->assertJsonPath('data.1.sort_order', 1)
        ->assertJsonPath('data.2.id', $m1['id'])
        ->assertJsonPath('data.2.sort_order', 2);

    // Setting video as primary returns 422
    $this->putJson("/api/admin/products/{$product->id}/media/{$m3['id']}/primary")
        ->assertStatus(422);

    // Setting image m2 as primary syncs products.image and unsets m1
    $this->putJson("/api/admin/products/{$product->id}/media/{$m2['id']}/primary")
        ->assertOk()
        ->assertJsonPath('data.is_primary', true);

    $product->refresh();
    $m1Row = ProductMedia::find($m1['id']);
    $m2Row = ProductMedia::find($m2['id']);

    expect($m1Row->is_primary)->toBeFalse()
        ->and($m2Row->is_primary)->toBeTrue()
        ->and($product->image)->toBe($m2Row->path);
});

test('deleting primary media removes disk files and promotes next image by sort_order or nulls products.image', function () {
    Storage::fake('public');
    actAsAdmin();

    $product = Product::factory()->create(['image' => null]);

    $upload = $this->post("/api/admin/products/{$product->id}/media", [
        'files' => [
            UploadedFile::fake()->image('first.jpg', 100, 100),
            fakeMp4File('middle.mp4'),
            UploadedFile::fake()->image('second.jpg', 100, 100),
        ],
    ], ['Accept' => 'application/json'])->assertStatus(201);

    $first = ProductMedia::find($upload->json('data.0.id'));
    $video = ProductMedia::find($upload->json('data.1.id'));
    $second = ProductMedia::find($upload->json('data.2.id'));

    // Give video a fake thumbnail file to verify delete removes both video + thumbnail
    $thumbPath = "products/{$product->id}/thumb.jpg";
    Storage::disk('public')->put($thumbPath, 'thumb-bytes');
    $video->update(['thumbnail_path' => $thumbPath]);

    // Delete primary image -> promotes second image (skipping video)
    $this->deleteJson("/api/admin/products/{$product->id}/media/{$first->id}")
        ->assertStatus(204);

    Storage::disk('public')->assertMissing($first->path);
    $this->assertDatabaseMissing('product_media', ['id' => $first->id]);

    $product->refresh();
    $second->refresh();
    expect($second->is_primary)->toBeTrue()
        ->and($product->image)->toBe($second->path);

    // Delete remaining image -> sets products.image to null
    $this->deleteJson("/api/admin/products/{$product->id}/media/{$second->id}")
        ->assertStatus(204);

    Storage::disk('public')->assertMissing($second->path);
    $product->refresh();
    expect($product->image)->toBeNull();

    // Delete video -> removes both video file and thumbnail
    $this->deleteJson("/api/admin/products/{$product->id}/media/{$video->id}")
        ->assertStatus(204);

    Storage::disk('public')->assertMissing($video->path);
    Storage::disk('public')->assertMissing($thumbPath);
});

test('single image on POST/PUT /admin/products creates or replaces primary product_media and deleting product cleans all files', function () {
    Storage::fake('public');
    actAsAdmin();

    $category = Category::factory()->create();
    $brand = Brand::factory()->create();

    // Reject SVG and >5MB on StoreProductRequest
    $this->post('/api/admin/products', [
        'name_ar' => 'منتج',
        'name_en' => 'Product',
        'price' => 100,
        'category_ids' => [$category->id],
        'brand_id' => $brand->id,
        'image' => UploadedFile::fake()->create('xss.svg', 10, 'image/svg+xml'),
    ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors(['image']);

    $this->post('/api/admin/products', [
        'name_ar' => 'منتج',
        'name_en' => 'Product',
        'price' => 100,
        'category_ids' => [$category->id],
        'brand_id' => $brand->id,
        'image' => UploadedFile::fake()->create('big.jpg', 5121, 'image/jpeg'),
    ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors(['image']);

    // Create product with 4MB image (previously failed >2MB, now passes <=5MB)
    $createRes = $this->post('/api/admin/products', [
        'name_ar' => 'سيروم',
        'name_en' => 'Serum',
        'price' => 250,
        'category_ids' => [$category->id],
        'brand_id' => $brand->id,
        'image' => UploadedFile::fake()->image('hero.jpg', 400, 400),
    ], ['Accept' => 'application/json']);

    $createRes->assertStatus(201);
    $productId = $createRes->json('data.id');
    $product = Product::findOrFail($productId);

    $firstPrimary = $product->media()->first();
    expect($firstPrimary)->not->toBeNull()
        ->and($firstPrimary->is_primary)->toBeTrue()
        ->and($firstPrimary->path)->toStartWith("products/{$product->id}/")
        ->and($product->image)->toBe($firstPrimary->path);
    Storage::disk('public')->assertExists($firstPrimary->path);

    // Add a second media item so we verify deleting product cleans up multiple files
    $extraUpload = $this->post("/api/admin/products/{$product->id}/media", [
        'files' => [UploadedFile::fake()->image('gallery.png', 200, 200)],
    ], ['Accept' => 'application/json'])->assertStatus(201);
    $extraPath = ProductMedia::find($extraUpload->json('data.0.id'))->path;

    // Update product with new single image -> replaces primary media row & deletes old file
    $oldPrimaryPath = $firstPrimary->path;
    $this->post("/api/admin/products/{$product->id}", [
        '_method' => 'PUT',
        'name_ar' => 'سيروم محدث',
        'name_en' => 'Updated Serum',
        'price' => 300,
        'category_ids' => [$category->id],
        'brand_id' => $brand->id,
        'image' => UploadedFile::fake()->image('replacement.webp', 500, 500),
    ], ['Accept' => 'application/json'])->assertOk();

    $product->refresh();
    $firstPrimary->refresh();

    expect($firstPrimary->path)->not->toBe($oldPrimaryPath)
        ->and($product->image)->toBe($firstPrimary->path)
        ->and($product->media()->count())->toBe(2);

    Storage::disk('public')->assertMissing($oldPrimaryPath);
    Storage::disk('public')->assertExists($firstPrimary->path);
    Storage::disk('public')->assertExists($extraPath);

    // Delete product -> removes all media files from disk
    $this->deleteJson("/api/admin/products/{$product->id}")
        ->assertStatus(204);

    Storage::disk('public')->assertMissing($firstPrimary->path);
    Storage::disk('public')->assertMissing($extraPath);
    $this->assertDatabaseMissing('products', ['id' => $product->id]);
    $this->assertDatabaseMissing('product_media', ['product_id' => $product->id]);
});

test('video thumbnail extraction job handles missing ffmpeg gracefully without failing upload', function () {
    Storage::fake('public');
    Process::fake([
        '*' => Process::result(output: '', errorOutput: 'ffmpeg: not found', exitCode: 127),
    ]);

    actAsAdmin();
    $product = Product::factory()->create(['image' => null]);

    $response = $this->post("/api/admin/products/{$product->id}/media", [
        'files' => [fakeMp4File('clip.mp4')],
    ], ['Accept' => 'application/json']);

    $response->assertStatus(201)
        ->assertJsonPath('data.0.type', 'video')
        ->assertJsonPath('data.0.thumbnail_url', null);

    $media = ProductMedia::findOrFail($response->json('data.0.id'));
    (new ExtractVideoThumbnailJob($media->id))->handle();

    expect($media->fresh()->thumbnail_path)->toBeNull();
});

test('cross-product media access returns 404 and exact 5MB/50MB boundary uploads succeed', function () {
    Storage::fake('public');
    actAsAdmin();

    $productA = Product::factory()->create(['image' => null]);
    $productB = Product::factory()->create(['image' => null]);

    $mediaA = ProductMedia::factory()->primary()->create(['product_id' => $productA->id]);

    $this->patchJson("/api/admin/products/{$productB->id}/media/{$mediaA->id}", [
        'alt_en' => 'Hack',
    ])->assertStatus(404);

    $this->putJson("/api/admin/products/{$productB->id}/media/{$mediaA->id}/primary")
        ->assertStatus(404);

    $this->deleteJson("/api/admin/products/{$productB->id}/media/{$mediaA->id}")
        ->assertStatus(404);

    // Exact 5MB image (5120 KB) and 50MB video (51200 KB) pass validation
    $this->post("/api/admin/products/{$productB->id}/media", [
        'files' => [
            UploadedFile::fake()->create('exact5mb.jpg', 5120, 'image/jpeg'),
            UploadedFile::fake()->create('exact50mb.mp4', 51200, 'video/mp4'),
        ],
    ], ['Accept' => 'application/json'])
        ->assertStatus(201)
        ->assertJsonCount(2, 'data');
});
