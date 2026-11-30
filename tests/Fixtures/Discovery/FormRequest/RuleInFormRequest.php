<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\FormRequest;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use stdClass;

class RuleInFormRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(['draft', 'published'])],
            'enum_status' => ['required', Rule::in([StringStatusEnum::Draft, StringStatusEnum::Published])],
            'pure_role' => [Rule::in([PureRoleEnum::Admin, PureRoleEnum::Viewer])],
            'priority' => ['integer', Rule::in([1, 2, 3])],
            'empty_in' => ['string', Rule::in([])],
            'non_scalar_in' => ['string', Rule::in([new stdClass()])],
        ];
    }
}
