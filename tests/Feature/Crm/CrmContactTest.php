<?php

use App\Enums\CrmChannelEnum;
use App\Models\CrmContact;
use App\Models\User;
use App\Services\Crm\CrmContactService;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(fn () => $this->contacts = app(CrmContactService::class));

test('every way of typing a number is one contact', function () {
    $first = $this->contacts->findOrCreate('Mona', '+20 101 234 5678', CrmChannelEnum::WHATSAPP);
    $second = $this->contacts->findOrCreate('Other', '٠١٠١٢٣٤٥٦٧٨', CrmChannelEnum::PHONE);

    expect($second->id)->toBe($first->id)
        ->and($second->name)->toBe('Mona')
        ->and($second->channel)->toBe(CrmChannelEnum::WHATSAPP)
        ->and($second->mobile)->toBe('01012345678');
});

test('a messenger contact needs no number', function () {
    $this->contacts->findOrCreate('A', null, CrmChannelEnum::MESSENGER);
    $this->contacts->findOrCreate('B', '', CrmChannelEnum::MESSENGER);

    expect(CrmContact::count())->toBe(2)->and(CrmContact::whereNotNull('mobile')->count())->toBe(0);
});

test('a contact without an egyptian mobile is matched by account', function () {
    $user = User::factory()->create(['mobile' => '+966500000000']);

    $first = $this->contacts->findOrCreate('A', $user->mobile, CrmChannelEnum::WEBSITE, $user->id);
    $second = $this->contacts->findOrCreate('A', $user->mobile, CrmChannelEnum::WEBSITE, $user->id);

    expect($second->id)->toBe($first->id)->and($first->mobile)->toBeNull();
});

test('a contact is tied to the account that holds its number', function () {
    $user = User::factory()->create(['mobile' => '+201012345678']);

    expect($this->contacts->findOrCreate('A', '01012345678', CrmChannelEnum::WHATSAPP)->user_id)->toBe($user->id);
});

test('adopting a number gives it to the phoneless contact', function () {
    $contact = $this->contacts->findOrCreate('A', null, CrmChannelEnum::MESSENGER);

    $result = $this->contacts->adoptMobile($contact, '01012345678');

    expect($result->id)->toBe($contact->id)->and($contact->fresh()->mobile)->toBe('01012345678');
});

test('adopting a number that already exists merges the two', function () {
    $known = $this->contacts->findOrCreate('Known', '01012345678', CrmChannelEnum::WHATSAPP);
    $phoneless = $this->contacts->findOrCreate('A', null, CrmChannelEnum::MESSENGER);
    $phoneless->activities()->create(['type' => 'note', 'outcome' => 'NOTE', 'body' => 'asked about SPF']);
    $phoneless->followUps()->create(['kind' => 'manual', 'due_on' => '2027-01-01']);

    $result = $this->contacts->adoptMobile($phoneless, '01012345678');

    expect($result->id)->toBe($known->id)
        ->and($known->activities()->count())->toBe(1)
        ->and($known->followUps()->count())->toBe(1)
        ->and(CrmContact::find($phoneless->id))->toBeNull();
});
