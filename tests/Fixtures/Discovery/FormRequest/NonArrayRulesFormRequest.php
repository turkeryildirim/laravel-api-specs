<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\FormRequest;

class NonArrayRulesFormRequest
{
    public function rules(): string
    {
        return 'not-an-array';
    }
}
