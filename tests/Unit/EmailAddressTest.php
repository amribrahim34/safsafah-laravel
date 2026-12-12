<?php

use App\Support\EmailAddress;

test('real addresses are deliverable', function (string $email) {
    expect(EmailAddress::isDeliverable($email))->toBeTrue();
})->with([
    'amr@gmail.com',
    'Customer.Name@Yahoo.com',
    '  someone@outlook.com  ',
    'orders+tag@safsafah.com',
    'name@mail.company.com.eg',
    'testing@gmail.com',
]);

test('missing, malformed and placeholder addresses are not deliverable', function (?string $email) {
    expect(EmailAddress::isDeliverable($email))->toBeFalse();
})->with([
    'null' => [null],
    'empty' => [''],
    'spaces' => ['   '],
    'no at sign' => ['amr.gmail.com'],
    'no domain dot' => ['amr@intranet'],
    'numeric tld' => ['amr@10.0.0.1'],
    'guest placeholder' => ['01012345678@guest.safsafah.com'],
    'guest placeholder uppercase' => ['01012345678@GUEST.SAFSAFAH.COM'],
    'example.com' => ['someone@example.com'],
    'example.org' => ['someone@example.org'],
    'example.net' => ['someone@example.net'],
    'subdomain of nothing reserved tld .test' => ['a@shop.test'],
    '.local' => ['a@printer.local'],
    '.invalid' => ['a@domain.invalid'],
    '.example' => ['a@foo.example'],
    'test.com' => ['a@test.com'],
    'localhost' => ['a@localhost'],
    'noemail' => ['noemail@gmail.com'],
    'no-email' => ['no-email@gmail.com'],
    'none' => ['none@yahoo.com'],
    'test' => ['test@gmail.com'],
    'test with tag' => ['test+1@gmail.com'],
    'dummy' => ['dummy@hotmail.com'],
    'noreply' => ['noreply@company.com'],
]);

test('the guest placeholder helper produces an address the check rejects', function () {
    $placeholder = EmailAddress::guestPlaceholder('01012345678');

    expect($placeholder)->toBe('01012345678@guest.safsafah.com')
        ->and(EmailAddress::isDeliverable($placeholder))->toBeFalse();
});
