<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Schemas;

use Turker\LaravelApiSpecs\Attributes\DefineSchema;
use Turker\LaravelApiSpecs\Attributes\SchemaField;

#[DefineSchema(name: 'Address', description: 'Kullanıcı adres bilgisi')]
class AddressSchema
{
    #[SchemaField(example: 'İstanbul')]
    public string $city;

    #[SchemaField(example: 'Kadıköy')]
    public string $district;

    #[SchemaField(nullable: true, example: '34710')]
    public ?string $postalCode;
}
