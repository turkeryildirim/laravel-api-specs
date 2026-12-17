<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Schemas;

use Turker\LaravelApiSpecs\Attributes\DefineSchema;
use Turker\LaravelApiSpecs\Attributes\SchemaField;

#[DefineSchema(name: 'Timestamps')]
#[SchemaField(name: 'created_at', type: 'string', example: '2025-05-01T12:00:00Z')]
#[SchemaField(name: 'updated_at', type: 'string', nullable: true)]
#[DefineSchema(name: 'AuditMeta')]
#[SchemaField(name: 'created_by', type: 'integer', example: 42)]
#[SchemaField(name: 'ip_address', type: 'string', example: '192.168.1.1')]
class CommonSchemas
{
}
