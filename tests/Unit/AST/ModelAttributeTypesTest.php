<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Unit\AST;

use Illuminate\Database\Eloquent\Casts\AsArrayObject;
use Illuminate\Database\Eloquent\Casts\AsCollection;
use Illuminate\Database\Eloquent\Casts\AsEncryptedArrayObject;
use Illuminate\Database\Eloquent\Casts\AsEnumArrayObject;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;
use Turker\LaravelApiSpecs\AST\ModelAttributeTypes;
use Turker\LaravelApiSpecs\Tests\Fixtures\AST\AttributeTypesModel;
use Turker\LaravelApiSpecs\Tests\Fixtures\Integration\Enums\OrderStatus;

#[CoversClass(ModelAttributeTypes::class)]
final class ModelAttributeTypesTest extends TestCase
{
    /**
     * @return array<string, array{string, array<string, mixed>|stdClass}>
     */
    public static function castProvider(): array
    {
        $sequence = ['type' => 'array', 'items' => new stdClass()];

        return [
            'string' => ['string', ['type' => 'string']],
            'hashed' => ['hashed', ['type' => 'string']],
            'int' => ['int', ['type' => 'integer']],
            'integer' => ['integer', ['type' => 'integer']],
            'timestamp' => ['timestamp', ['type' => 'integer']],
            'real' => ['real', ['type' => 'number', 'format' => 'real']],
            'float' => ['float', ['type' => 'number', 'format' => 'float']],
            'double' => ['double', ['type' => 'number', 'format' => 'double']],
            'decimal' => ['decimal:2', ['type' => 'number']],
            'bool' => ['bool', ['type' => 'boolean']],
            'boolean' => ['boolean', ['type' => 'boolean']],
            'array' => ['array', $sequence],
            'json' => ['json', ['type' => 'object']],
            'object' => ['object', ['type' => 'object']],
            'collection' => ['collection', ['type' => 'object']],
            'date' => ['date', ['type' => 'string', 'format' => 'date']],
            'immutable_date' => ['immutable_date', ['type' => 'string', 'format' => 'date']],
            'datetime' => ['datetime', ['type' => 'string', 'format' => 'date-time']],
            'custom_datetime' => ['custom_datetime:Y-m-d', ['type' => 'string', 'format' => 'date-time']],
            'immutable_datetime' => ['immutable_datetime', ['type' => 'string', 'format' => 'date-time']],
            'immutable_custom_datetime' => [
                'immutable_custom_datetime:Y-m-d',
                ['type' => 'string', 'format' => 'date-time'],
            ],
            'encrypted scalar' => ['encrypted', ['type' => 'string']],
            'encrypted array' => ['encrypted:array', $sequence],
            'enum' => [OrderStatus::class, ['type' => 'string', 'enum' => ['pending', 'confirmed', 'shipped']]],
            'AsArrayObject' => [AsArrayObject::class, $sequence],
            'AsCollection' => [AsCollection::class, $sequence],
            'AsEncryptedArrayObject' => [AsEncryptedArrayObject::class, $sequence],
            'AsEnumArrayObject' => [AsEnumArrayObject::class, $sequence],
            'AsEnumCollection' => [AsEnumCollection::class, $sequence],
            'unknown' => ['unsupported', new stdClass()],
        ];
    }

    #[Test]
    #[DataProvider('castProvider')]
    public function itMapsCastsToSchemas(string $cast, array|stdClass $expected): void
    {
        $this->assertEquals($expected, ModelAttributeTypes::castToSchema($cast));
    }

    #[Test]
    public function itReadsModelCastsAndPropertyTagsWithCastsWinning(): void
    {
        $types = (new ModelAttributeTypes())->forModel(AttributeTypesModel::class);

        $this->assertSame(['type' => 'string', 'enum' => ['pending', 'confirmed', 'shipped']], $types['status']);
        $this->assertSame(['type' => 'string'], $types['display_name']);
        $this->assertSame(['type' => ['integer', 'null']], $types['visit_count']);
        $this->assertSame(['type' => 'integer', 'enum' => [1, 2]], $types['priority']);
        $this->assertSame(['type' => 'integer'], $types['score']);
        $this->assertSame(['type' => 'integer'], $types['id']);
        $this->assertEquals(['type' => 'array', 'items' => new stdClass()], $types['options']);
        $this->assertInstanceOf(stdClass::class, $types['flag']);
    }

    #[Test]
    public function itReturnsNoTypesForUnknownOrNonModelClasses(): void
    {
        $types = new ModelAttributeTypes();

        $this->assertSame([], $types->forModel('Missing\\Model'));
        $this->assertSame([], $types->forModel(stdClass::class));
    }
}
