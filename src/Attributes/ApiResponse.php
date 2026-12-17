<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Attributes;

use Attribute;

/**
 * Declares a response template on a class or an inline response on a controller method.
 *
 * Additional named arguments are collected as response body fields.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
class ApiResponse
{
    /** @var array<int|string, mixed> */
    public array $fields;

    public function __construct(
        public ?string $name = null,
        public ?string $ref = null,
        public int $httpCode = 200,
        public ?string $description = null,
        mixed ...$fields,
    ) {
        $this->fields = $fields;
    }
}
