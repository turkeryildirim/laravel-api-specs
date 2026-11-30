<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Unit\Attributes;

use Attribute;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use Turker\LaravelApiSpecs\Attributes\QueryParameter;

#[CoversClass(QueryParameter::class)]
final class QueryParameterTest extends TestCase
{
    #[Test]
    public function testSetsDefaultValuesWhenOnlyNameIsProvided(): void
    {
        $attribute = new QueryParameter('search');

        $this->assertSame('search', $attribute->name);
        $this->assertSame('string', $attribute->type);
        $this->assertNull($attribute->format);
        $this->assertNull($attribute->description);
        $this->assertFalse($attribute->required);
        $this->assertNull($attribute->enum);
        $this->assertNull($attribute->minimum);
        $this->assertNull($attribute->maximum);
        $this->assertNull($attribute->minLength);
        $this->assertNull($attribute->maxLength);
        $this->assertNull($attribute->pattern);
        $this->assertNull($attribute->example);
    }

    #[Test]
    public function testBuildsMinimalSchemaWhenOptionalFieldsAreNull(): void
    {
        $attribute = new QueryParameter(name: 'page', type: 'integer');

        $schema = $attribute->toSchema();

        $this->assertSame(['type' => 'integer'], $schema);
    }

    #[Test]
    public function testBuildsMinimalParameterWithoutDescriptionWhenNull(): void
    {
        $attribute = new QueryParameter(name: 'filter');

        $parameter = $attribute->toParameter();

        $this->assertSame([
            'name' => 'filter',
            'in' => 'query',
            'required' => false,
            'schema' => ['type' => 'string'],
        ], $parameter);
    }

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, mixed> $expectedSchema
     */
    #[Test]
    #[DataProvider('optionalSchemaFieldProvider')]
    public function testIncludesEachOptionalSchemaFieldWhenNonNull(
        array $arguments,
        array $expectedSchema,
    ): void {
        $attribute = new QueryParameter(...$arguments);

        $schema = $attribute->toSchema();

        $this->assertSame($expectedSchema, $schema);
    }

    /**
     * @return array<string, array{arguments: array<string, mixed>, expectedSchema: array<string, mixed>}>
     */
    public static function optionalSchemaFieldProvider(): array
    {
        return [
            'format' => [
                'arguments' => ['name' => 'since', 'type' => 'string', 'format' => 'date-time'],
                'expectedSchema' => ['type' => 'string', 'format' => 'date-time'],
            ],
            'enum' => [
                'arguments' => ['name' => 'status', 'enum' => ['active', 'archived']],
                'expectedSchema' => ['type' => 'string', 'enum' => ['active', 'archived']],
            ],
            'minimum integer zero' => [
                'arguments' => ['name' => 'offset', 'type' => 'integer', 'minimum' => 0],
                'expectedSchema' => ['type' => 'integer', 'minimum' => 0],
            ],
            'minimum float' => [
                'arguments' => ['name' => 'price', 'type' => 'number', 'minimum' => 0.5],
                'expectedSchema' => ['type' => 'number', 'minimum' => 0.5],
            ],
            'maximum integer' => [
                'arguments' => ['name' => 'limit', 'type' => 'integer', 'maximum' => 100],
                'expectedSchema' => ['type' => 'integer', 'maximum' => 100],
            ],
            'maximum float zero' => [
                'arguments' => ['name' => 'delta', 'type' => 'number', 'maximum' => 0.0],
                'expectedSchema' => ['type' => 'number', 'maximum' => 0.0],
            ],
            'minLength zero' => [
                'arguments' => ['name' => 'q', 'minLength' => 0],
                'expectedSchema' => ['type' => 'string', 'minLength' => 0],
            ],
            'maxLength' => [
                'arguments' => ['name' => 'q', 'maxLength' => 255],
                'expectedSchema' => ['type' => 'string', 'maxLength' => 255],
            ],
            'pattern' => [
                'arguments' => ['name' => 'code', 'pattern' => '^[A-Z]{3}$'],
                'expectedSchema' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
            ],
            'example string' => [
                'arguments' => ['name' => 'locale', 'example' => 'en'],
                'expectedSchema' => ['type' => 'string', 'example' => 'en'],
            ],
            'example falsy false' => [
                'arguments' => ['name' => 'active', 'type' => 'boolean', 'example' => false],
                'expectedSchema' => ['type' => 'boolean', 'example' => false],
            ],
            'example zero' => [
                'arguments' => ['name' => 'count', 'type' => 'integer', 'example' => 0],
                'expectedSchema' => ['type' => 'integer', 'example' => 0],
            ],
        ];
    }

    #[Test]
    public function testBuildsCompleteSchemaAndParameterWithAllFieldsPopulated(): void
    {
        $attribute = new QueryParameter(
            name: 'code',
            type: 'string',
            format: 'identifier',
            description: 'Three-letter country code',
            required: true,
            enum: ['TR', 'US', 'DE'],
            minimum: 1,
            maximum: 99,
            minLength: 2,
            maxLength: 3,
            pattern: '^[A-Z]{2,3}$',
            example: 'TR',
        );

        $expectedSchema = [
            'type' => 'string',
            'format' => 'identifier',
            'enum' => ['TR', 'US', 'DE'],
            'minimum' => 1,
            'maximum' => 99,
            'minLength' => 2,
            'maxLength' => 3,
            'pattern' => '^[A-Z]{2,3}$',
            'example' => 'TR',
        ];

        $this->assertSame($expectedSchema, $attribute->toSchema());
        $this->assertSame([
            'name' => 'code',
            'in' => 'query',
            'required' => true,
            'schema' => $expectedSchema,
            'description' => 'Three-letter country code',
        ], $attribute->toParameter());
    }

    #[Test]
    public function testTargetsMethodsAndIsRepeatable(): void
    {
        $reflection = new ReflectionClass(QueryParameter::class);
        $attributes = $reflection->getAttributes(Attribute::class);

        $this->assertCount(1, $attributes);

        /** @var Attribute $meta */
        $meta = $attributes[0]->newInstance();

        $this->assertSame(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE, $meta->flags);

        $target = new class () {
            #[QueryParameter(name: 'page', type: 'integer', minimum: 1)]
            #[QueryParameter(name: 'per_page', type: 'integer', maximum: 100)]
            public function index(): void
            {
            }
        };

        $methodAttributes = (new ReflectionMethod($target, 'index'))->getAttributes(QueryParameter::class);

        $this->assertCount(2, $methodAttributes);
        $this->assertSame('page', $methodAttributes[0]->newInstance()->name);
        $this->assertSame('per_page', $methodAttributes[1]->newInstance()->name);
    }
}
