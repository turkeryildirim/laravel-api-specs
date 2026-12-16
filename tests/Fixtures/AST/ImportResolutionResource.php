<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\AST;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Turker\LaravelApiSpecs\Tests\Fixtures\Engine\{ItemCollection as GroupedCollection, ItemResource as GroupedItem};

class ImportResolutionResource extends JsonResource
{
    /**
     * @return array{
     *     qualified: \Turker\LaravelApiSpecs\Tests\Fixtures\Engine\ItemResource,
     *     sibling: ShapeOnlyResource,
     *     grouped: GroupedItem,
     *     grouped_collection: GroupedCollection,
     * }
     */
    public function toArray(Request $request): array
    {
        return [];
    }
}
