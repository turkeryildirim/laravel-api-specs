<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Engine;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UnparseableNoWrapResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<int|string, mixed>
     */
    public function toArray(Request $request): array
    {
        return parent::toArray($request);
    }
}
