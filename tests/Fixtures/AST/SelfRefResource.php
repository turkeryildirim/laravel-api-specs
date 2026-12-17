<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\AST;

use Illuminate\Http\Resources\Json\JsonResource;

class SelfRefResource extends JsonResource
{
    /**
     * @return array{id: int, parent?: self, next?: static}
     */
    public function toArray(mixed $request): array
    {
        return [];
    }
}
