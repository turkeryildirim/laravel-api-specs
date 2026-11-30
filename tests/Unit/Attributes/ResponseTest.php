<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Unit\Attributes;

use Attribute;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use Turker\LaravelApiSpecs\Attributes\Response;

#[CoversClass(Response::class)]
final class ResponseTest extends TestCase
{
    #[Test]
    public function testSetsDefaultValuesWhenConstructedWithoutArguments(): void
    {
        $attribute = new Response();

        $this->assertSame(200, $attribute->status);
        $this->assertNull($attribute->description);
        $this->assertNull($attribute->resource);
        $this->assertNull($attribute->schema);
        $this->assertNull($attribute->schemaOverride);
    }

    #[Test]
    public function testSetsAllPropertiesWhenExplicitlyProvided(): void
    {
        $override = [
            'type' => 'object',
            'properties' => ['id' => ['type' => 'integer']],
        ];

        $attribute = new Response(
            status: 201,
            description: 'User created',
            resource: 'App\\Http\\Resources\\UserResource',
            schema: 'User',
            schemaOverride: $override,
        );

        $this->assertSame(201, $attribute->status);
        $this->assertSame('User created', $attribute->description);
        $this->assertSame('App\\Http\\Resources\\UserResource', $attribute->resource);
        $this->assertSame('User', $attribute->schema);
        $this->assertSame($override, $attribute->schemaOverride);
    }

    #[Test]
    public function testTargetsMethodsAndIsRepeatable(): void
    {
        $reflection = new ReflectionClass(Response::class);
        $attributes = $reflection->getAttributes(Attribute::class);

        $this->assertCount(1, $attributes);

        /** @var Attribute $meta */
        $meta = $attributes[0]->newInstance();

        $this->assertSame(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE, $meta->flags);

        $target = new class () {
            #[Response(status: 200, description: 'OK')]
            #[Response(status: 422, description: 'Validation error')]
            public function store(): void
            {
            }
        };

        $methodAttributes = (new ReflectionMethod($target, 'store'))->getAttributes(Response::class);

        $this->assertCount(2, $methodAttributes);
        $this->assertSame(200, $methodAttributes[0]->newInstance()->status);
        $this->assertSame(422, $methodAttributes[1]->newInstance()->status);
    }
}
