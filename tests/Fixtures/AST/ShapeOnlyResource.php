<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\AST;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShapeOnlyResource extends JsonResource
{
    /**
     * @return array{id: int, name?: string}
     */
    public function toArray(Request $request): array
    {
        return $this->build($request);
    }

    /**
     * @return array<string, mixed>
     */
    private function build(Request $request): array
    {
        return [];
    }
}
