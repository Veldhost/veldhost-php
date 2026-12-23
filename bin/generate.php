<?php

// Regenerates src/Idempotent.php from the API's OpenAPI document. `--fetch`
// first refreshes openapi.json from the live API.

declare(strict_types=1);

$root = dirname(__DIR__);
if (in_array('--fetch', $argv, true)) {
    $live = json_decode((string) file_get_contents('https://veldhost.eu/api/v1/openapi.json'), flags: JSON_THROW_ON_ERROR);
    file_put_contents("$root/openapi.json", json_encode($live, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n");
}

/** @var array{paths: array<string, array<string, array{parameters?: list<array<string, mixed>>}>>} $spec */
$spec = json_decode((string) file_get_contents("$root/openapi.json"), true, flags: JSON_THROW_ON_ERROR);

$lines = '';
foreach ($spec['paths'] as $path => $methods) {
    foreach ($methods as $method => $operation) {
        if (in_array('#/components/parameters/IdempotencyKey', array_column($operation['parameters'] ?? [], '$ref'), true)) {
            $lines .= '        '.var_export(strtoupper($method).' '.$path, true)." => true,\n";
        }
    }
}

file_put_contents("$root/src/Idempotent.php", <<<PHP
    <?php

    // Generated from openapi.json by `composer generate`. Do not edit.

    declare(strict_types=1);

    namespace Veldhost;

    /** @internal Writes that accept an Idempotency-Key, so they are safe to retry. */
    final class Idempotent
    {
        public const OPERATIONS = [
    $lines    ];
    }

    PHP);
