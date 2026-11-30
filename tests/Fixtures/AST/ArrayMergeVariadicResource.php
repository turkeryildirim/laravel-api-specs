<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\AST;

use Closure;

class ArrayMergeVariadicResource
{
    public function toArray(mixed $request): Closure
    {
        return array_merge(...);
    }
}
