<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\AST;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Turker\LaravelApiSpecs\Tests\Fixtures\Engine\ItemResource as Item;

class ShapedResource extends JsonResource
{
    /**
     * @return array{
     *     uuid: string,
     *     sort_order: int,
     *     is_enabled: bool,
     *     price: float|null,
     *     translations: list<array{locale: string, title: string}>,
     *     buttons: array<int, Item>,
     *     tags: string[],
     *     labels: array<string, string>,
     *     meta?: array<string, mixed>,
     *     owner: ?Item,
     *     local: ItemResource,
     *     only_in_shape: int,
     *     mixed_value: mixed,
     *     unknown_class: Missing\Thing,
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'sort_order' => $this->sort_order,
            'price' => $this->price,
            'created_at' => $this->created_at,
            'untyped' => $this->untyped,
        ];
    }
}
