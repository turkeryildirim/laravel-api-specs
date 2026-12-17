<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Attributes;

use Attribute;

/**
 * Describes a property of a schema declared with DefineSchema.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
class SchemaField
{
    /**
     * @param list<mixed>|null $enum
     * @param class-string|string|null $ref
     * @param class-string|string|null $items
     */
    public function __construct(
        public ?string $name = null,
        public ?string $type = null,
        public ?string $format = null,
        public ?string $description = null,
        public ?bool $required = null,
        public bool $nullable = false,
        public mixed $example = null,
        public ?string $ref = null,
        public ?string $items = null,
        public ?array $enum = null,
        public int|float|null $minimum = null,
        public int|float|null $maximum = null,
        public ?int $minLength = null,
        public ?int $maxLength = null,
        public ?string $pattern = null,
    ) {
    }
}
