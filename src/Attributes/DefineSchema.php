<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Attributes;

use Attribute;

/**
 * Declares a reusable OpenAPI component schema on a class or controller method.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
class DefineSchema
{
    /**
     * @param list<class-string|string> $merge
     * @param list<string> $omit
     * @param list<string>|null $pick
     * @param list<class-string|string> $allOf
     */
    public function __construct(
        public string $name,
        public ?string $description = null,
        public array $merge = [],
        public array $omit = [],
        public ?array $pick = null,
        public array $allOf = [],
    ) {
    }
}
