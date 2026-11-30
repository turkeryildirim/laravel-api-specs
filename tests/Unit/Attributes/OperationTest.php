<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Unit\Attributes;

use Attribute;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use Turker\LaravelApiSpecs\Attributes\Operation;

#[CoversClass(Operation::class)]
final class OperationTest extends TestCase
{
    #[Test]
    public function testSetsDefaultValuesWhenConstructedWithoutArguments(): void
    {
        $attribute = new Operation();

        $this->assertNull($attribute->id);
        $this->assertNull($attribute->tags);
        $this->assertFalse($attribute->deprecated);
    }

    #[Test]
    public function testSetsExplicitOperationMetadata(): void
    {
        $attribute = new Operation(
            id: 'listUsers',
            tags: ['Users', 'Admin'],
            deprecated: true,
        );

        $this->assertSame('listUsers', $attribute->id);
        $this->assertSame(['Users', 'Admin'], $attribute->tags);
        $this->assertTrue($attribute->deprecated);
    }

    #[Test]
    public function testPreservesEmptyTagsArrayWhenExplicitlyProvided(): void
    {
        $attribute = new Operation(tags: []);

        $this->assertSame([], $attribute->tags);
    }

    #[Test]
    public function testTargetsOnlyMethodsAndIsNotRepeatable(): void
    {
        $reflection = new ReflectionClass(Operation::class);
        $attributes = $reflection->getAttributes(Attribute::class);

        $this->assertCount(1, $attributes);

        /** @var Attribute $meta */
        $meta = $attributes[0]->newInstance();

        $this->assertSame(Attribute::TARGET_METHOD, $meta->flags);
    }

    #[Test]
    public function testCanBeResolvedFromAControllerMethod(): void
    {
        $target = new class () {
            #[Operation(id: 'showOrder', tags: ['Orders'], deprecated: true)]
            public function show(): void
            {
            }
        };

        $attributes = (new ReflectionMethod($target, 'show'))->getAttributes(Operation::class);

        $this->assertCount(1, $attributes);

        $instance = $attributes[0]->newInstance();
        $this->assertSame('showOrder', $instance->id);
        $this->assertSame(['Orders'], $instance->tags);
        $this->assertTrue($instance->deprecated);
    }
}
