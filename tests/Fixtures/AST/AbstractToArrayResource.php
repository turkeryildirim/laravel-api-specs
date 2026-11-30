<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\AST;

abstract class AbstractToArrayResource
{
    /**
     * @return array<string, mixed>
     */
    abstract public function toArray(mixed $request): array;
}
