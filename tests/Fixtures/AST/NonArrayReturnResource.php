<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\AST;

class NonArrayReturnResource
{
    public function toArray(mixed $request): string
    {
        return 'not-an-array';
    }
}
