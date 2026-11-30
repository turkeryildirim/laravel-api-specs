<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\AST;

class ItemResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(mixed $request): array
    {
        return [
            'id' => 1,
        ];
    }
}
