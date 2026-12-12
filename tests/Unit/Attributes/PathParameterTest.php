<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Unit\Attributes;

use Attribute;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Turker\LaravelApiSpecs\Attributes\PathParameter;

#[CoversClass(PathParameter::class)]
final class PathParameterTest extends TestCase
{
    #[Test]
    public function itDefaultsEverythingButNameToNullAndYieldsNoSchemaOverrides(): void
    {
        $attribute = new PathParameter('id');

        $this->assertSame('id', $attribute->name);
        $this->assertNull($attribute->description);
        $this->assertSame([], $attribute->schemaOverrides());
    }

    #[Test]
    public function itExposesOnlyExplicitlySetSchemaKeywords(): void
    {
        $attribute = new PathParameter(
            name: 'id',
            type: 'integer',
            format: 'int64',
            enum: [1, 2],
            minimum: 0,
            maximum: 10,
            minLength: 1,
            maxLength: 5,
            pattern: '[0-9]+',
            example: 3,
        );

        $this->assertSame([
            'type' => 'integer',
            'format' => 'int64',
            'enum' => [1, 2],
            'minimum' => 0,
            'maximum' => 10,
            'minLength' => 1,
            'maxLength' => 5,
            'pattern' => '[0-9]+',
            'example' => 3,
        ], $attribute->schemaOverrides());
    }

    #[Test]
    public function itTargetsMethodsAndIsRepeatable(): void
    {
        $flags = (new ReflectionClass(PathParameter::class))->getAttributes(Attribute::class)[0]
            ->newInstance()->flags;

        $this->assertSame(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE, $flags);
    }
}
