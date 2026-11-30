<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Attributes;

use Attribute;

/**
 * Declares an OpenAPI query parameter on a controller method.
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
class QueryParameter
{
    /**
     * @param list<mixed>|null $enum
     */
    public function __construct(
        public string $name,
        public string $type = 'string',
        public ?string $format = null,
        public ?string $description = null,
        public bool $required = false,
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
     * Build the OpenAPI Schema Object for this parameter.
     *
     * @return array<string, mixed>
     */
    public function toSchema(): array
    {
        $schema = ['type' => $this->type];

        if ($this->format !== null) {
            $schema['format'] = $this->format;
        }
        if ($this->enum !== null) {
            $schema['enum'] = $this->enum;
        }
        if ($this->minimum !== null) {
            $schema['minimum'] = $this->minimum;
        }
        if ($this->maximum !== null) {
            $schema['maximum'] = $this->maximum;
        }
        if ($this->minLength !== null) {
            $schema['minLength'] = $this->minLength;
        }
        if ($this->maxLength !== null) {
            $schema['maxLength'] = $this->maxLength;
        }
        if ($this->pattern !== null) {
            $schema['pattern'] = $this->pattern;
        }
        if ($this->example !== null) {
            $schema['example'] = $this->example;
        }

        return $schema;
    }

    /**
     * Build the OpenAPI Parameter Object for this query parameter.
     *
     * @return array<string, mixed>
     */
    public function toParameter(): array
    {
        $param = [
            'name' => $this->name,
            'in' => 'query',
            'required' => $this->required,
            'schema' => $this->toSchema(),
        ];

        if ($this->description !== null) {
            $param['description'] = $this->description;
        }

        return $param;
    }
}
