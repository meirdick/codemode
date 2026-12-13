<?php

declare(strict_types=1);

use CodeMode\BooleanSetting;

// A boolean setting from a config file or an env line (SPEC.md rule 14.6).

it('reads true, 1, "1" and "true" as on', function (mixed $value): void {
    expect(BooleanSetting::tryFrom($value))->toBeTrue();
})->with([
    'true' => true,
    'integer 1' => 1,
    'string "1"' => '1',
    'string "true"' => 'true',
]);

it('reads false, 0, "0" and "false" as off', function (mixed $value): void {
    expect(BooleanSetting::tryFrom($value))->toBeFalse();
})->with([
    'false' => false,
    'integer 0' => 0,
    'string "0"' => '0',
    'string "false"' => 'false',
]);

it('gives null for each other value, so that the caller fails closed', function (mixed $value): void {
    expect(BooleanSetting::tryFrom($value))->toBeNull();
})->with([
    'null' => null,
    'blank' => '',
    'yes' => 'yes',
    'on' => 'on',
    'off' => 'off',
    'upper case TRUE' => 'TRUE',
    'with a space' => ' 1',
    'integer 2' => 2,
    'integer -1' => -1,
    'float 1.0' => 1.0,
    'float 0.0' => 0.0,
    'array' => [[]],
    'object' => new stdClass,
]);
