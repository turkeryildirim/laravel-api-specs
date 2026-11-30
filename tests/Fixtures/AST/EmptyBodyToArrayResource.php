<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\AST;

class EmptyBodyToArrayResource
{
    public function toArray(mixed $request): void
    {
        $unused = 1;
    }
}
