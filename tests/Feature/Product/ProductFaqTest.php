<?php

use App\Models\Admin;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function faqProductPayload(array $overrides = []): array
{
    return array_merge([
        'name_ar' => 'سيروم فيتامين سي',
        'name_en' => 'Vitamin C Serum',
        'price' => 250,
        'brand_id' => Brand::factory()->create()->id,
        'category_ids' => [Category::factory()->create()->id],
    ], $overrides);
}

beforeEach(function () {
    Sanctum::actingAs(Admin::factory()->create(), ['*']);
});

test('a product saves without FAQs and reads back empty lists', function () {
    $id = $this->postJson('/api/admin/products', faqProductPayload())
        ->assertCreated()
        ->assertJsonPath('data.faqs_ar', [])
        ->assertJsonPath('data.faqs_en', [])
        ->json('data.id');

    $this->getJson("/api/products/{$id}")
        ->assertOk()
        ->assertJsonPath('data.faqsAr', [])
        ->assertJsonPath('data.faqsEn', []);
});

test('FAQs are saved in order and returned by the admin and storefront endpoints', function () {
    $faqs = [
        ['question' => 'هل يناسب البشرة الحساسة؟', 'answer' => "نعم.\nجربيه أولا."],
        ['question' => 'متى أستخدمه؟', 'answer' => 'صباحا'],
    ];

    $id = $this->postJson('/api/admin/products', faqProductPayload(['faqs_ar' => $faqs]))
        ->assertCreated()
        ->assertJsonPath('data.faqs_ar', $faqs)
        ->assertJsonPath('data.faqs_en', [])
        ->json('data.id');

    $this->getJson("/api/products/{$id}")
        ->assertOk()
        ->assertJsonPath('data.faqsAr', $faqs);
});

test('product lists leave the FAQs out', function () {
    Product::factory()->create(['faqs_en' => [['question' => 'Q', 'answer' => 'A']]]);

    $item = $this->getJson('/api/products')->assertOk()->json('data.0');

    expect($item)->not->toHaveKeys(['faqsAr', 'faqsEn']);
});

test('a question without an answer, or an answer without a question, is rejected', function () {
    $this->postJson('/api/admin/products', faqProductPayload([
        'faqs_ar' => [['question' => 'سؤال', 'answer' => '']],
        'faqs_en' => [['question' => '', 'answer' => 'Answer']],
    ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['faqs_ar.0.answer', 'faqs_en.0.question']);
});

test('an update that omits the FAQs keeps them, and the present marker clears them', function () {
    $faqs = [['question' => 'Q', 'answer' => 'A']];
    $product = Product::factory()->create(['faqs_en' => $faqs, 'faqs_ar' => $faqs]);

    $this->putJson("/api/admin/products/{$product->id}", faqProductPayload())
        ->assertOk()
        ->assertJsonPath('data.faqs_en', $faqs);

    $this->post("/api/admin/products/{$product->id}", faqProductPayload([
        '_method' => 'PUT',
        'faqs_en_present' => '1',
    ]), ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.faqs_en', [])
        ->assertJsonPath('data.faqs_ar', $faqs);
});

test('the app gets the FAQs on a product and not in lists', function () {
    $faqs = [['question' => 'Q', 'answer' => 'A']];
    $product = Product::factory()->create(['faqs_en' => $faqs]);

    $this->getJson("/api/app/products/{$product->id}")
        ->assertOk()
        ->assertJsonPath('data.faqsEn', $faqs)
        ->assertJsonPath('data.faqsAr', []);

    expect($this->getJson('/api/app/products')->assertOk()->json('data.0'))->not->toHaveKeys(['faqsAr', 'faqsEn']);
});
