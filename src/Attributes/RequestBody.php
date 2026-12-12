<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
class RequestBody
{
    /**
     * @param array<array-key, mixed> $content
     */
    public function __construct(
        public array $content,
        public bool $required = false,
        public ?string $description = null,
    ) {
    }
}
