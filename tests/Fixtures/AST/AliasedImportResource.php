<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\AST;

use Turker\LaravelApiSpecs\Tests\Fixtures\AST\ItemResource as AliasedItemResource;

class AliasedImportResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(mixed $request): array
    {
        return [
            'aliased_new' => new AliasedItemResource($this->item),
            'aliased_collection' => AliasedItemResource::collection($this->items),
            'aliased_make' => AliasedItemResource::make($this->item),
            'aliased_resolve' => AliasedItemResource::resolve($this->item),
            'aliased_chained_resolve' => AliasedItemResource::make($this->item)->resolve($request),
            'aliased_nullable_new' => $this->hasItem ? new AliasedItemResource($this->item) : null,
        ];
    }
}
