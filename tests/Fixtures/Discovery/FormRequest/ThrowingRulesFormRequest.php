<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\FormRequest;

use Illuminate\Foundation\Http\FormRequest;
use RuntimeException;

class ThrowingRulesFormRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        throw new RuntimeException('Failed to compute rules');
    }
}
