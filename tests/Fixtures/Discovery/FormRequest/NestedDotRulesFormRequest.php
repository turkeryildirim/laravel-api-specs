<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\FormRequest;

use Illuminate\Foundation\Http\FormRequest;

class NestedDotRulesFormRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'address' => 'required|array',
            'address.city' => 'required|string',
            'address.zip' => 'nullable|string|min:5',
            'address.country' => 'required|nullable|string',
            'items' => 'required|array|min:1',
            'items.*' => 'required|string|max:20',
            'lines' => 'array',
            'lines.*' => 'required|array',
            'lines.*.name' => 'required|string',
            'lines.*.note' => 'required|nullable|string',
            'lines.*.qty' => 'integer|min:1',
            'user.profile.links.*.url' => 'required|url',
            '*' => 'string',
            '...' => 'string',
            'nested..field' => 'integer',
        ];
    }
}
