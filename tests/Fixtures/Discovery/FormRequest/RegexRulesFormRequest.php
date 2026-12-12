<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\FormRequest;

use Illuminate\Foundation\Http\FormRequest;

class RegexRulesFormRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'slash' => 'regex:/^[a-z]+$/',
            'hash' => ['regex:#^a\#b$#'],
            'paired' => ['regex:{^(foo|bar)$}'],
            'escaped_paired' => ['regex:{^a\}b$}'],
            'slash_in_class' => ['regex:/^[a-z\/]+$/'],
            'literal_backslash' => ['regex:/^\\\\A$/'],
            'flags' => ['regex:/^hello$/i'],
            'pcre' => ['regex:/\Ahello\z/'],
            'possessive' => ['regex:/^a++$/'],
            'horizontal_space' => ['regex:/^\h+$/'],
            'posix_class' => ['regex:/^[[:alpha:]]+$/'],
            'pipe_string' => 'regex:/^(a|b)$/',
            'invalid' => ['regex:/[unclosed/'],
        ];
    }
}
