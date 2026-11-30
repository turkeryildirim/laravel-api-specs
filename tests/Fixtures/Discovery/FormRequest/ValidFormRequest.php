<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\FormRequest;

use Illuminate\Foundation\Http\FormRequest;

class ValidFormRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => 'required|string|min:3|max:50',
            'age' => ['required', 'min:5', 'integer', 'max:120'],
            'score' => ['numeric', 'between:1.5,9.5'],
            'discount' => 'numeric|min:0.5|max:99.5',
            'active' => 'required|boolean',
            'tags' => ['array', 'min:1', 'max:10'],
            'avatar' => 'file',
            'banner' => 'image',
            'published_at' => 'date',
            'email' => 'required|email',
            'website' => 'url',
            'external_id' => 'uuid',
            'ip_address' => 'ip',
            'payload' => 'json',
            'status' => 'in:draft, published, archived',
            'slug' => 'regex:/^[a-z0-9-]+$/',
            'pin' => 'digits:6',
            'password' => 'required|string|confirmed',
            'nickname' => 'required|nullable|string',
            'custom_obj' => [new CustomValidationRule()],
            'scalar_fallback' => 'required',
            'non_array_rule' => new CustomValidationRule(),
            'array_item_ignored' => [['nested']],
        ];
    }
}
