<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\FormRequest;

use Illuminate\Foundation\Http\FormRequest;
use RuntimeException;

class ConstructorThrowsFormRequest extends FormRequest
{
    public function __construct()
    {
        throw new RuntimeException('Cannot construct directly');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => 'required|string',
        ];
    }
}
