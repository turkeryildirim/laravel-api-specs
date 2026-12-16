<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Unit\AST;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use stdClass;
use Turker\LaravelApiSpecs\AST\PhpDocShapeParser;
use Turker\LaravelApiSpecs\AST\ResourceParser;
use Turker\LaravelApiSpecs\Tests\Fixtures\AST\ShapedResource;
use Turker\LaravelApiSpecs\Tests\Fixtures\AST\ShapeOnlyResource;
use Turker\LaravelApiSpecs\Tests\Fixtures\Engine\ItemResource;
use Turker\LaravelApiSpecs\Tests\TestCase;

#[CoversClass(PhpDocShapeParser::class)]
#[CoversClass(ResourceParser::class)]
final class PhpDocShapeParserTest extends TestCase
{
    private function shape(string $type): mixed
    {
        $resolve = static fn (string $name): string => $name === 'Item' ? ItemResource::class : $name;
        $result = (new PhpDocShapeParser())->parse("/** @return array{value: $type} */", $resolve);

        return $result['properties']['value'] ?? null;
    }

    #[Test]
    public function scalarsUnionsAndCollectionsAreMapped(): void
    {
        $this->assertSame(['type' => 'string'], $this->shape('non-empty-string'));
        $this->assertSame(['type' => 'integer'], $this->shape('positive-int'));
        $this->assertSame(['type' => 'number'], $this->shape('float'));
        $this->assertSame(['type' => 'boolean'], $this->shape('true'));
        $this->assertSame(['type' => ['integer', 'null']], $this->shape('?int'));
        $this->assertSame(['type' => ['number', 'null']], $this->shape('float|null'));
        $this->assertSame(['anyOf' => [['type' => 'string'], ['type' => 'integer']]], $this->shape('string|int'));
        $this->assertSame(
            ['anyOf' => [['type' => 'string'], ['type' => 'integer'], ['type' => 'null']]],
            $this->shape('string|int|null'),
        );
        $this->assertSame(['type' => 'null'], $this->shape('null'));
        $this->assertSame(['type' => 'array', 'items' => ['type' => 'integer']], $this->shape('int[]'));
        $this->assertSame(['type' => 'array', 'items' => ['type' => 'string']], $this->shape('list<string>'));
        $this->assertSame(['type' => 'array', 'items' => ['type' => 'string']], $this->shape('array<string>'));
        $this->assertSame(['type' => 'array', 'items' => ['type' => 'string']], $this->shape('array<int, string>'));
        $this->assertSame(
            ['type' => 'object', 'additionalProperties' => ['type' => 'integer']],
            $this->shape('array<string, int>'),
        );
        $this->assertSame(['type' => 'array'], $this->shape('array'));
        $this->assertSame(['type' => 'object'], $this->shape('object'));
        $this->assertSame(
            ['type' => 'array', 'items' => ['anyOf' => [['type' => 'string'], ['type' => 'integer']]]],
            $this->shape('list{string, int}'),
        );
        $this->assertSame(['type' => 'array'], $this->shape('list{}'));
        $this->assertEquals(new stdClass(), $this->shape('mixed'));
        $this->assertEquals(new stdClass(), $this->shape('callable'));
        $this->assertEquals(new stdClass(), $this->shape('Missing'));
        $this->assertEquals(new stdClass(), $this->shape('array<int, string, bool>'));
        $this->assertSame(['$ref' => '#/components/schemas/ItemResource'], $this->shape('Item'));
        $this->assertSame(
            ['anyOf' => [['$ref' => '#/components/schemas/ItemResource'], ['type' => 'null']]],
            $this->shape('Item|null'),
        );
    }

    #[Test]
    public function nestedShapesTrackRequiredKeys(): void
    {
        $schema = $this->shape('array{a: int, b?: string, 3: bool}');

        $this->assertSame(['a', '3'], $schema['required']);
        $this->assertSame(['a', 'b', '3'], array_map('strval', array_keys($schema['properties'])));
        $this->assertEquals(new stdClass(), $this->shape('array{}')['properties']);
    }

    #[Test]
    public function nonShapeOrMalformedDocblocksYieldNull(): void
    {
        $parser = new PhpDocShapeParser();
        $resolve = static fn (string $name): string => $name;

        $this->assertNull($parser->parse('/** @return array<string, mixed> */', $resolve));
        $this->assertNull($parser->parse('/** just text */', $resolve));
        $this->assertNull($parser->parse('/** @return array{a: */', $resolve));
        $this->assertNull($parser->parse('/** @return array{a: int, "b c": }', $resolve));
    }

    #[Test]
    public function resourceShapeWinsOverKeyGuessesAndKeepsUnlistedKeys(): void
    {
        $schema = (new ResourceParser())->parse(ShapedResource::class);

        $this->assertIsArray($schema);
        $properties = $schema['properties'];
        $this->assertSame(['type' => 'string'], $properties['uuid']);
        $this->assertSame(['type' => 'integer'], $properties['sort_order']);
        $this->assertSame(['type' => ['number', 'null']], $properties['price']);
        $this->assertSame('array', $properties['translations']['type']);
        $this->assertSame('string', $properties['translations']['items']['properties']['locale']['type']);
        $this->assertSame(
            ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/ItemResource']],
            $properties['buttons'],
        );
        $this->assertEquals(new stdClass(), $properties['local']);
        $this->assertSame(['type' => 'array', 'items' => ['type' => 'string']], $properties['tags']);
        $this->assertSame('object', $properties['labels']['type']);
        $this->assertSame('object', $properties['meta']['type']);
        $this->assertSame(['type' => 'boolean'], $properties['is_enabled']);
        $this->assertSame(['type' => 'integer'], $properties['only_in_shape']);
        $this->assertEquals(new stdClass(), $properties['mixed_value']);
        $this->assertEquals(new stdClass(), $properties['unknown_class']);
        $this->assertSame(['type' => 'string', 'format' => 'date-time'], $properties['created_at']);
        $this->assertEquals(new stdClass(), $properties['untyped']);
        $this->assertNotContains('meta', $schema['required']);
        $this->assertContains('uuid', $schema['required']);
    }

    #[Test]
    public function shapeAloneDescribesAResourceWithNonLiteralToArray(): void
    {
        $schema = (new ResourceParser())->parse(ShapeOnlyResource::class);

        $this->assertSame(['type' => 'integer'], $schema['properties']['id'] ?? null);
        $this->assertSame(['id'], $schema['required'] ?? null);
    }
}
