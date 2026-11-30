<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Scanner;

function scannerIgnoredTokensHelper(object $obj): array
{
    $nullable = null;

    return [
        RegularClass::class,
        $obj->class ?? null,
        $nullable?->class,
        new class {
        },
        new readonly class {
        },
    ];
}

class ClassAfterIgnoredTokens
{
}
