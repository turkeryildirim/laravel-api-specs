<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\AST;

class ArrayMergeResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(mixed $request): array
    {
        $extra = ['ignored' => true];

        return array_merge(
            ['id' => 1],
            $extra,
            ['title' => 'test'],
        );
    }
}
