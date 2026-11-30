<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\AST;

class FullFeatureResource
{
    public function helperMethod(): void
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(mixed $request): array
    {
        $method = 'dynamicMethod';
        $cls = ItemResource::class;
        $dynKey = 'ignored';
        $factory = new \stdClass();

        return [
            'str_val' => 'hello',
            'int_val' => 42,
            'float_val' => 3.14,
            'bool_true' => true,
            'bool_false' => false,
            'null_val' => null,
            'const_val' => PHP_EOL,
            'cast_id' => (int) $this->x,
            'cast_label' => (string) $this->y,
            'cast_flag' => (bool) $this->z,
            'cast_rate' => (float) $this->r,
            'cast_items' => (array) $this->a,
            'when_loaded_one' => $this->whenLoaded('posts'),
            'when_loaded_two' => $this->whenLoaded('author', ItemResource::make($this->author)),
            'when_loaded_three_null' => $this->whenLoaded('profile', 'bio', null),
            'when_loaded_three_non_null' => $this->whenLoaded('role', 'admin', 'guest'),
            'when_two' => $this->when(true, 123),
            'when_three_null' => $this->when(true, 5, null),
            'when_counted' => $this->whenCounted('comments'),
            'method_count' => $this->count('items'),
            'custom_date' => $this->formattedDate(),
            'dyn_is_ok' => $this->{$method}(),
            'other_obj' => $this->user->getName(),
            'items_collection' => ItemResource::collection($this->items),
            'item_make' => ItemResource::make($this->item),
            'item_resolve' => ItemResource::resolve($this->item),
            'fqn_ref' => \App\Http\Resources\FqnItemResource::make($this->item),
            'fqn_collection' => \App\Http\Resources\FqnItemResource::collection($this->items),
            'dyn_static' => $cls::make($this->item),
            'dyn_static_method' => ItemResource::{$method}($this->item),
            'chained_resolve' => ItemResource::make($this->item)->resolve($request),
            'chained_collection' => ItemResource::make($this->items)->collection($request),
            'non_static_make' => $factory->make($this->item),
            'non_static_collection' => $factory->collection($this->items),
            'new_short' => new ItemResource($this->item),
            'new_fqn' => new \App\Http\Resources\FqnItemResource($this->item),
            'meta' => ['version' => 1, 'nested' => ['a' => 'b']],
            'ternary_else_null' => $this->cond ? 'yes' : null,
            'ternary_if_null' => $this->cond ? null : 42,
            'ternary_both_non_null' => $this->cond ? 1 : 2,
            'elvis_null' => $this->val ?: null,
            'elvis_non_null' => 'abc' ?: 'def',
            'coalesce_null' => $this->nick ?? null,
            'coalesce_non_null' => 10 ?? 20,
            'nullable_ref_ternary' => $this->hasItem ? ItemResource::make($this->item) : null,
            'nullable_ref_coalesce' => ItemResource::make($this->item) ?? null,
            'already_nullable_nested' => ($this->x ?? null) ?? null,
            'id' => $this->id,
            'user_id' => $this->user_id,
            'is_active' => $this->is_active,
            'has_access' => $this->has_access,
            'posts_count' => $this->posts_count,
            'count_orders' => $this->count_orders,
            'count' => $this->count,
            'total_amount' => $this->total_amount,
            'unit_price' => $this->unit_price,
            'created_at' => $this->created_at,
            'birth_date' => $this->birth_date,
            'display_name' => $this->display_name,
            'unkeyed_item',
            $dynKey => 'ignored',
        ];
    }
}
