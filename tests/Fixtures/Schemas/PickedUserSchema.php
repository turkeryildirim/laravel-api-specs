<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Schemas;

use Turker\LaravelApiSpecs\Attributes\DefineSchema;

#[DefineSchema(name: 'PickedUser', merge: [User::class, 'Timestamps'], pick: ['id', 'name', 'created_at'])]
class PickedUserSchema
{
}
