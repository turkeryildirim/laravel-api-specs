<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
class HeaderParameter extends QueryParameter
{
    /**
     * @return array<string, mixed>
     */
    public function toParameter(): array
    {
        $parameter = parent::toParameter();
        $parameter['in'] = 'header';

        return $parameter;
    }
}
