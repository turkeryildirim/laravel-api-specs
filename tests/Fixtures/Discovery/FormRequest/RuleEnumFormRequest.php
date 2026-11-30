<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\FormRequest;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use stdClass;

class RuleEnumFormRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(StringStatusEnum::class)],
            'priority' => ['required', Rule::enum(IntPriorityEnum::class)],
            'role' => [Rule::enum(PureRoleEnum::class)],
            'status_only' => [Rule::enum(StringStatusEnum::class)->only([
                StringStatusEnum::Draft,
                StringStatusEnum::Published,
            ])],
            'priority_except' => [Rule::enum(IntPriorityEnum::class)->except([IntPriorityEnum::Low])],
            'excluded_all' => [Rule::enum(PureRoleEnum::class)->except(PureRoleEnum::cases())],
            'invalid_non_enum' => [Rule::enum(stdClass::class)],
            'missing_enum_class' => [Rule::enum('Turker\\LaravelApiSpecs\\Tests\\Fixtures\\MissingEnum')],
        ];
    }
}
