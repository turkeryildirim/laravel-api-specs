<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Attributes;

use Attribute;

/**
 * Overrides OpenAPI operation metadata on a controller method.
 */
#[Attribute(Attribute::TARGET_METHOD)]
class Operation
{
    /**
     * @param list<string>|null $tags
     */
    public function __construct(
        public ?string $id = null,
        public ?array $tags = null,
        public bool $deprecated = false,
    ) {
    }
}
