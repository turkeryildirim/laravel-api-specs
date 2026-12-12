<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\FormRequest;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConditionalSizeRulesFormRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => 'string|size:3',
            'amount' => 'numeric|size:1.5',
            'codes' => 'array|size:2',
            'profile' => 'nullable|array|size:2',
            'profile.name' => 'string',
            'upload' => 'file|size:1.5',
            'impossible' => 'nullable|string|size:1.5',
            'status' => 'string',
            'detail' => 'nullable|string|required_if:status,published,review',
            'active' => 'boolean',
            'reason' => 'sometimes|string|required_if:active,true',
            'priority' => 'integer',
            'note' => 'string|required_if:priority,1',
            'meta.mode' => 'nullable|string',
            'meta.value' => 'string|required_if:meta.mode,null',
            'items.*.kind' => 'string',
            'items.*.code' => 'string|required_if:items.*.kind,special',
            'cross_field' => 'required_if:meta.mode,yes',
            'dynamic' => [Rule::requiredIf(true)],
        ];
    }
}
