<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\FormRequest;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class CustomValidationRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
    }
}
