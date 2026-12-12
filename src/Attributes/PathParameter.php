<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Attributes;

use Attribute;

/**
 * Documents a URI placeholder of a controller method as an OpenAPI path parameter.
 *
 * Values given here override what discovery infers from the type hint and route constraints.
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
class PathParameter
{
    /**
     * @param list<mixed>|null $enum
     */
    public function __construct(
        public string $name,
        public ?string $description = null,
        public ?string $type = null,
        public ?string $format = null,
        public ?array $enum = null,
        public int|float|null $minimum = null,
        public int|float|null $maximum = null,
        public ?int $minLength = null,
        public ?int $maxLength = null,
        public ?string $pattern = null,
        public mixed $example = null,
    ) {
    }

    /**
     * Schema keywords explicitly set on the attribute, to be merged over the inferred schema.
     *
     * @return array<string, mixed>
     */
    public function schemaOverrides(): array
    {
        return array_filter([
            'type' => $this->type,
            'format' => $this->format,
            'enum' => $this->enum,
            'minimum' => $this->minimum,
            'maximum' => $this->maximum,
            'minLength' => $this->minLength,
            'maxLength' => $this->maxLength,
            'pattern' => $this->pattern,
            'example' => $this->example,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
