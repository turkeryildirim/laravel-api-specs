<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\AST;

class OtherFuncReturnResource
{
    /**
     * @return list<string>
     */
    public function toArray(mixed $request): array
    {
        return array_values(['a']);
    }
}
