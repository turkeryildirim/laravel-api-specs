<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Schemas;

use Turker\LaravelApiSpecs\Attributes\DefineSchema;
use Turker\LaravelApiSpecs\Attributes\SchemaField;

#[DefineSchema(
    name: 'DetailedUser',
    merge: [User::class, 'Timestamps', 'AuditMeta'],
    omit: ['remember_token', 'email_verified_at'],
)]
#[SchemaField(name: 'full_name', type: 'string', example: 'Ahmet Yılmaz')]
#[SchemaField(name: 'email', type: 'string', description: 'Güncellenmiş açıklama')]
class DetailedUserSchema
{
}
