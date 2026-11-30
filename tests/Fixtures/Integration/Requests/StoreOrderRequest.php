<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Integration\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Turker\LaravelApiSpecs\Tests\Fixtures\Integration\Enums\OrderStatus;

class StoreOrderRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
            'status' => ['required', Rule::enum(OrderStatus::class)],
            'currency' => ['required', Rule::in(['USD', 'EUR', 'TRY'])],
            'shipping' => ['required', 'array'],
            'shipping.city' => ['required', 'string', 'max:100'],
            'shipping.postal_code' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sku' => ['required', 'string'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ];
    }
}
