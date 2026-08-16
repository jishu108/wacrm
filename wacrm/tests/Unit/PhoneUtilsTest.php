<?php

use App\Support\PhoneUtils;

test('normalize strips non-digit characters', function () {
    expect(PhoneUtils::normalize('+1 555-123-4567'))->toBe('15551234567')
        ->and(PhoneUtils::normalize('(555) 123 4567'))->toBe('5551234567')
        ->and(PhoneUtils::normalize(''))->toBe('')
        ->and(PhoneUtils::normalize(null))->toBe('');
});

test('phonesMatch compares normalized and trunk-prefix variants', function () {
    expect(PhoneUtils::phonesMatch('+1 555 123 4567', '15551234567'))->toBeTrue()
        ->and(PhoneUtils::phonesMatch('370063949836', '37063949836'))->toBeTrue()
        ->and(PhoneUtils::phonesMatch('15551234567', '15559999999'))->toBeFalse();
});

test('isValidE164 validates phone numbers', function () {
    expect(PhoneUtils::isValidE164('+15551234567'))->toBeTrue()
        ->and(PhoneUtils::isValidE164('15551234567'))->toBeTrue()
        ->and(PhoneUtils::isValidE164('abc'))->toBeFalse()
        ->and(PhoneUtils::isValidE164(''))->toBeFalse();
});
