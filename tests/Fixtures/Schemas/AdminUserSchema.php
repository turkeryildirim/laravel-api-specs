<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Schemas;

use Turker\LaravelApiSpecs\Attributes\DefineSchema;
use Turker\LaravelApiSpecs\Attributes\SchemaField;

#[DefineSchema(name: 'AdminUser', allOf: [User::class, 'AuditMeta'])]
#[SchemaField(name: 'permissions', type: 'array', items: 'string', example: ['users.manage', 'logs.view'])]
class AdminUserSchema
{
}
