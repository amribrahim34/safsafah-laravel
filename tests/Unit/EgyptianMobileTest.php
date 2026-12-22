<?php

use App\Support\EgyptianMobile;

test('it reads the forms WhatsApp pastes', fn (string $raw) =>
    expect(EgyptianMobile::normalize($raw))->toBe('01012345678'))
    ->with(['01012345678', '+20 101 234 5678', '00201012345678', '201012345678', '+20-101-234-5678', '٠١٠١٢٣٤٥٦٧٨', "\u{202A}+20 10 12345678\u{202C}"]);

test('it rejects what is not an Egyptian mobile', fn (?string $raw) =>
    expect(EgyptianMobile::normalize($raw))->toBeNull())
    ->with([null, '', '0101234567', '0223456789', '+966501234567']);
