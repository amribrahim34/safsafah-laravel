<?php

use App\Models\Admin;
use App\Models\Product;
use App\Models\Routine;
use App\Models\SkinConcern;
use App\Models\SkinType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['scout.driver' => 'null']);
});

function routinePayload(array $overrides = []): array
{
    $products = Product::factory()->count(2)->create(['price' => 100, 'discount' => 0]);

    return array_merge([
        'name_en' => 'Acne routine',
        'name_ar' => 'روتين الحبوب',
        'target' => 'skin',
        'hero_intro_en' => 'A simple routine for breakouts.',
        'dos_en' => ['Use sunscreen'],
        'donts_en' => ['Do not pick at spots'],
        'steps' => [
            ['product_id' => $products[0]->id, 'period' => 'both', 'frequency' => 'daily', 'step_label_en' => 'Cleanser'],
            ['product_id' => $products[1]->id, 'period' => 'pm', 'frequency' => 'times_per_week', 'times_per_week' => 3, 'amount_en' => '2 pumps', 'wait_minutes' => 10],
        ],
    ], $overrides);
}

function actingAsAdmin(): void
{
    Sanctum::actingAs(Admin::factory()->create(), ['*']);
}

function makeRoutine(array $attributes = [], int $steps = 2): Routine
{
    $routine = Routine::create(array_merge([
        'name_en' => 'Glow routine',
        'name_ar' => 'روتين النضارة',
        'slug_en' => 'glow-routine',
        'slug_ar' => 'روتين-النضارة',
        'target' => 'skin',
        'hero_intro_en' => 'Intro',
        'is_active' => true,
    ], $attributes));

    foreach (Product::factory()->count($steps)->create(['price' => 100, 'discount' => 0]) as $i => $product) {
        $routine->steps()->create(['product_id' => $product->id, 'position' => $i + 1, 'period' => 'am', 'frequency' => 'daily']);
    }

    return $routine->fresh();
}

test('an admin creates a routine with ordered steps, types and concerns', function () {
    actingAsAdmin();
    $type = SkinType::factory()->create(['target' => 'skin']);
    $concern = SkinConcern::factory()->create(['target' => 'skin']);

    $response = $this->postJson('/api/admin/routines', routinePayload([
        'skin_type_ids' => [$type->id],
        'skin_concern_ids' => [$concern->id],
    ]));

    $response->assertCreated()
        ->assertJsonPath('data.slug_en', 'acne-routine')
        ->assertJsonPath('data.steps_count', 2)
        ->assertJsonPath('data.steps.0.position', 1)
        ->assertJsonPath('data.steps.1.position', 2)
        ->assertJsonPath('data.steps.1.times_per_week', 3)
        ->assertJsonPath('data.skin_type_ids', [$type->id])
        ->assertJsonPath('data.is_indexable', true);

    expect(Routine::first()->skinConcerns()->pluck('skin_concerns.id')->all())->toBe([$concern->id]);
});

test('a times-per-week step needs the number of times', function () {
    actingAsAdmin();
    $payload = routinePayload();
    $payload['steps'][1]['times_per_week'] = null;

    $this->postJson('/api/admin/routines', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['steps.1.times_per_week']);
});

test('types and concerns must match the routine target', function () {
    actingAsAdmin();
    $hairType = SkinType::factory()->create(['target' => 'hair']);
    $hairConcern = SkinConcern::factory()->create(['target' => 'hair']);

    $this->postJson('/api/admin/routines', routinePayload([
        'target' => 'skin',
        'skin_type_ids' => [$hairType->id],
        'skin_concern_ids' => [$hairConcern->id],
    ]))->assertUnprocessable()->assertJsonValidationErrors(['skin_type_ids', 'skin_concern_ids']);

    $this->postJson('/api/admin/routines', routinePayload([
        'target' => 'hair',
        'skin_type_ids' => [$hairType->id],
        'skin_concern_ids' => [$hairConcern->id],
    ]))->assertCreated();
});

test('a routine needs one to twelve steps with a valid period and frequency', function () {
    actingAsAdmin();

    $this->postJson('/api/admin/routines', routinePayload(['steps' => []]))
        ->assertUnprocessable()->assertJsonValidationErrors(['steps']);

    $payload = routinePayload();
    $payload['steps'][0]['period'] = 'noon';
    $payload['steps'][0]['frequency'] = 'hourly';
    $this->postJson('/api/admin/routines', $payload)
        ->assertUnprocessable()->assertJsonValidationErrors(['steps.0.period', 'steps.0.frequency']);
});

test('updating steps replaces them in the new order and keeps untouched fields', function () {
    actingAsAdmin();
    $routine = makeRoutine();
    $first = $routine->steps->first()->product_id;
    $second = $routine->steps->last()->product_id;

    $this->putJson("/api/admin/routines/{$routine->id}", [
        'steps' => [
            ['product_id' => $second, 'period' => 'pm', 'frequency' => 'weekly'],
            ['product_id' => $first, 'period' => 'am', 'frequency' => 'daily'],
        ],
    ])->assertOk()
        ->assertJsonPath('data.steps.0.product_id', $second)
        ->assertJsonPath('data.steps.0.position', 1)
        ->assertJsonPath('data.steps.1.product_id', $first)
        ->assertJsonPath('data.name_en', 'Glow routine');
});

test('changing a slug keeps the old one working as a redirect', function () {
    actingAsAdmin();
    $routine = makeRoutine();

    $this->putJson("/api/admin/routines/{$routine->id}", ['slug_en' => 'new-glow'])->assertOk();

    $this->getJson('/api/routines/new-glow')->assertOk();
    $this->getJson('/api/routines/glow-routine')->assertOk()->assertJsonPath('data.slugEn', 'new-glow');
});

test('the public list only shows active routines with their totals', function () {
    $routine = makeRoutine();
    makeRoutine(['name_en' => 'Hidden', 'slug_en' => 'hidden', 'slug_ar' => 'مخفي', 'is_active' => false]);

    $this->getJson('/api/routines')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.slugEn', 'glow-routine')
        ->assertJsonPath('data.0.stepsCount', 2)
        ->assertJsonPath('data.0.totalPrice', 200)
        ->assertJsonStructure(['data' => [['previewImages']]]);
});

test('a product used in both the morning and the evening is counted once in the total', function () {
    $routine = makeRoutine(steps: 1);
    $product = $routine->steps->first()->product;
    $routine->steps()->create(['product_id' => $product->id, 'position' => 2, 'period' => 'pm', 'frequency' => 'daily']);

    $this->getJson('/api/routines')->assertJsonPath('data.0.stepsCount', 2)->assertJsonPath('data.0.totalPrice', 100);
});

test('concerns are strict, types are lenient, and more matching concerns rank first', function () {
    $oily = SkinType::factory()->create(['target' => 'skin']);
    $dry = SkinType::factory()->create(['target' => 'skin']);
    $acne = SkinConcern::factory()->create(['target' => 'skin']);
    $pores = SkinConcern::factory()->create(['target' => 'skin']);

    $both = makeRoutine(['name_en' => 'Both', 'slug_en' => 'both', 'slug_ar' => 'both-ar', 'sort_order' => 5]);
    $both->skinTypes()->sync([$oily->id]);
    $both->skinConcerns()->sync([$acne->id, $pores->id]);

    $one = makeRoutine(['name_en' => 'One', 'slug_en' => 'one', 'slug_ar' => 'one-ar', 'sort_order' => 1]);
    $one->skinConcerns()->sync([$acne->id]);

    $dryOnly = makeRoutine(['name_en' => 'Dry', 'slug_en' => 'dry', 'slug_ar' => 'dry-ar']);
    $dryOnly->skinTypes()->sync([$dry->id]);
    $dryOnly->skinConcerns()->sync([$acne->id]);

    $slugs = collect($this->getJson("/api/routines?skinTypeIds[]={$oily->id}&skinConcernIds[]={$acne->id}&skinConcernIds[]={$pores->id}")
        ->assertOk()->json('data'))->pluck('slugEn')->all();

    // "dry" is for another type, so it is out; "one" has no types so it suits everyone.
    expect($slugs)->toBe(['both', 'one']);

    $none = SkinConcern::factory()->create(['target' => 'skin']);
    $this->getJson("/api/routines?skinConcernIds[]={$none->id}")->assertOk()->assertJsonCount(0, 'data');
});

test('the target filter separates skin and hair routines', function () {
    makeRoutine();
    makeRoutine(['name_en' => 'Hair', 'slug_en' => 'hair', 'slug_ar' => 'شعر', 'target' => 'hair']);

    $this->getJson('/api/routines?target=hair')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slugEn', 'hair');
});

test('the detail loads by english or arabic slug with steps in order', function () {
    $routine = makeRoutine();
    $routine->steps()->first()->update(['warning_en' => 'Avoid the eye area', 'wait_minutes' => 5]);

    foreach (['glow-routine', 'روتين-النضارة'] as $slug) {
        $this->getJson('/api/routines/'.rawurlencode($slug))
            ->assertOk()
            ->assertJsonPath('data.nameEn', 'Glow routine')
            ->assertJsonCount(2, 'data.steps')
            ->assertJsonPath('data.steps.0.position', 1)
            ->assertJsonPath('data.steps.0.warningEn', 'Avoid the eye area')
            ->assertJsonPath('data.steps.0.waitMinutes', 5)
            ->assertJsonPath('data.steps.0.product.id', $routine->steps->first()->product_id);
    }
});

test('an inactive or unknown routine is a 404', function () {
    makeRoutine(['is_active' => false]);

    $this->getJson('/api/routines/glow-routine')->assertNotFound();
    $this->getJson('/api/routines/nothing-here')->assertNotFound();
});

test('a deleted product drops out of its routines and the routine keeps working', function () {
    $routine = makeRoutine(steps: 3);
    $routine->steps->first()->product->delete();

    $this->getJson('/api/routines/glow-routine')->assertOk()->assertJsonCount(2, 'data.steps');
});

test('a routine is indexable only when active, with two steps and an intro', function () {
    expect(makeRoutine()->is_indexable)->toBeTrue()
        ->and(makeRoutine(['slug_en' => 'a', 'slug_ar' => 'a1'], steps: 1)->is_indexable)->toBeFalse()
        ->and(makeRoutine(['slug_en' => 'b', 'slug_ar' => 'b1', 'hero_intro_en' => null])->is_indexable)->toBeFalse()
        ->and(makeRoutine(['slug_en' => 'c', 'slug_ar' => 'c1', 'is_active' => false])->is_indexable)->toBeFalse();
});

test('the mobile app gets the same routines', function () {
    makeRoutine();

    $this->getJson('/api/app/routines')->assertOk()->assertJsonPath('data.0.slugEn', 'glow-routine');
    $this->getJson('/api/app/routines/glow-routine')->assertOk()->assertJsonCount(2, 'data.steps');
});

test('the admin routes need an admin', function () {
    $this->getJson('/api/admin/routines')->assertUnauthorized();
});
