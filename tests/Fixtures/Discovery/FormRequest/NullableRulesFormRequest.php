<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\FormRequest;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class NullableRulesFormRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'choice' => 'nullable|string|in:first,second',
            'priority' => ['nullable', Rule::enum(IntPriorityEnum::class)],
            'profile' => 'nullable|array',
            'profile.age' => 'nullable|integer',
            'tags' => 'nullable|array|min:1',
            'tags.*' => 'nullable|string',
            'required_value' => 'required|nullable|string',
            'optional_required' => 'sometimes|required|nullable|string',
        ];
    }
}
