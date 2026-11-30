<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\AST;

class DynamicFuncReturnResource
{
    public function toArray(mixed $request): mixed
    {
        $fn = 'array_merge';

        return $fn(['a' => 1]);
    }
}
