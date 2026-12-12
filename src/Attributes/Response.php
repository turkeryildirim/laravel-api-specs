<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Attributes;

use Attribute;

/**
 * Declares an explicit OpenAPI response definition on a controller method.
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
class Response
{
    /**
     * @param array<string, mixed>|null $schemaOverride
     * @param array<array-key, mixed> $headers
     */
    public function __construct(
        public int $status = 200,
        public ?string $description = null,
        public ?string $resource = null,
        public ?string $schema = null,
        public ?array $schemaOverride = null,
        public array $headers = [],
    ) {
    }
}
