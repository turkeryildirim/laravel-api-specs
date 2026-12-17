<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\AST;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DateFieldsResource extends JsonResource
{
    /**
     * @return array{created_at: Carbon, updated_at: \Carbon\CarbonImmutable, shipped_at: string, deleted_at: int}
     */
    public function toArray(Request $request): array
    {
        return [
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'shipped_at' => $this->shipped_at,
            'deleted_at' => $this->deleted_at,
        ];
    }
}
