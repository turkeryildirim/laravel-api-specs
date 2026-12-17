<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\AST;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AttributeTypesModel
 * @property string $computed
 */
class InferredResource extends JsonResource
{
    public function toArray(mixed $request): array
    {
        return [
            'status' => $this->status,
            'state' => $this->status,
            'meta' => $this->meta,
            'wrapped_total' => $this->resource->total,
            'computed' => $this->computed,
            'visit_count' => $this->when(true, fn () => 1),
            'cast_int' => (int) $this->score,
            'cast_string' => (string) $this->status,
            'cast_array' => (array) $this->meta,
            'cast_bool' => (bool) $this->flag,
            'cast_float' => (float) $this->total,
            'cast_object' => (object) $this->meta,
            'created_now' => now(),
            'today_value' => \Carbon\Carbon::today(),
            'parsed_date' => \Illuminate\Support\Carbon::parse('2020-01-01'),
            'new_date' => new \DateTimeImmutable('2020-01-01'),
            'new_carbon' => new \Carbon\Carbon('2020-01-01'),
            'formatted' => $this->published_at->format('d.m.Y'),
            'iso' => $this->published_at->toIso8601String(),
            'date_only' => $this->published_at->toDateString(),
            'count_value' => $this->items->count(),
            'total_sum' => $this->items->sum('price'),
            'is_empty' => $this->items->isEmpty(),
            'keys' => $this->items->keys(),
            'json' => $this->items->toJson(),
            'concat' => 'a' . 'b',
            'sum_arith' => $this->score + 1,
            'remainder' => $this->score % 2,
            'compared' => $this->score > 1,
            'logical' => $this->flag && true,
            'negated' => !$this->flag,
            'negative' => -$this->score,
            'negative_literal' => -5,
            'interpolated' => "Hello {$this->name}",
            'status_const' => AttributeTypesModel::STATUS_CONST,
            'priority_case' => Priority::High,
            'tags' => ['a', 'b'],
            'mixed_list' => ['a', 1],
            'settings' => ['theme' => 'dark', 'size' => 10],
            'empty_list' => [],
            'nested' => ['x' => ['y' => 1]],
            'tomorrow_value' => tomorrow(),
            'yesterday_value' => yesterday(),
            'timestamp' => $this->published_at->getTimestamp(),
            'human' => $this->published_at->diffForHumans(),
            'average_value' => $this->items->average('price'),
            'values_list' => $this->items->values(),
            'all_items' => $this->items->all(),
            'filtered' => $this->items->filter(),
            'mapped' => $this->items->map(fn ($item) => $item),
            'flattened' => $this->items->flatten(),
            'plucked' => $this->items->pluck('id'),
            'op_minus' => $this->score - 1,
            'op_mul' => $this->score * 2,
            'op_div' => $this->score / 2,
            'op_pow' => $this->score ** 2,
            'op_spaceship' => $this->score <=> 1,
            'op_bit_and' => $this->score & 1,
            'op_bit_or' => $this->score | 1,
            'op_bit_xor' => $this->score ^ 1,
            'op_shift_left' => $this->score << 1,
            'op_shift_right' => $this->score >> 1,
            'op_or' => ($this->flag || false),
            'op_and' => ($this->flag and true),
            'op_logic_xor' => ($this->flag xor true),
            'op_gte' => $this->score >= 1,
            'op_lt' => $this->score < 1,
            'op_lte' => $this->score <= 1,
            'op_eq' => $this->score == 1,
            'op_neq' => $this->score != 1,
            'op_identical' => $this->score === 1,
            'op_not_identical' => $this->score !== 1,
        ];
    }
}
