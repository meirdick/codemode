<?php

declare(strict_types=1);

use CodeMode\ToolDefinition;
use CodeMode\Tools\ToolNames;

it('maps host names to program names (rule 14.20)', function (string $host, string $program): void {
    expect(ToolNames::identifier($host))->toBe($program)
        ->and(ToolDefinition::isValidName($program))->toBeTrue();
})->with([
    'snake case stays' => ['get_order', 'get_order'],
    'kebab case' => ['get-order-tool', 'get_order_tool'],
    'dots' => ['orders.list', 'orders_list'],
    'leading digit' => ['3d-render', '_3d_render'],
    'reserved word' => ['delete', 'delete_'],
    'strict mode word' => ['package', 'package_'],
    'await' => ['await', 'await_'],
    'prototype key' => ['__proto__', '__proto___'],
    'spaces and symbols' => ['Send Mail!', 'Send_Mail_'],
    'dollar is valid' => ['$query', '$query'],
    'pascal case stays' => ['CreateInvoice', 'CreateInvoice'],
    'not reserved' => ['constructor', 'constructor'],
    'one _ for each character' => ['bücher', 'b_cher'],
    'one _ for each character, two of them' => ['naïve-tool', 'na_ve_tool'],
    'invalid UTF-8: one _ for each byte' => ["b\xffx", 'b_x'],
    'empty' => ['', '_'],
]);

it('keeps the map and resolves collisions over the catalog in order', function (): void {
    $names = new ToolNames(['get-order', 'get_order', 'get.order', 'get-order']);

    expect($names->all())->toBe([
        'get_order_2' => 'get-order',
        'get_order' => 'get_order',
        'get_order_3' => 'get.order',
    ])
        ->and($names->hostName('get_order'))->toBe('get_order')
        ->and($names->programName('get.order'))->toBe('get_order_3')
        ->and($names->hostName('missing'))->toBeNull()
        ->and($names->programName('missing'))->toBeNull();
});

it('gives a host name that is a valid program name to that tool, whatever the order (rule 14.20)', function (array $catalog): void {
    $names = new ToolNames($catalog);

    expect($names->hostName('get_order'))->toBe('get_order')
        ->and($names->hostName('get_order_2'))->toBe('get_order_2')
        ->and($names->programName('get-order'))->toBe('get_order_3');
})->with([
    'valid names after' => [['get-order', 'get_order', 'get_order_2']],
    'valid names before' => [['get_order_2', 'get_order', 'get-order']],
]);
