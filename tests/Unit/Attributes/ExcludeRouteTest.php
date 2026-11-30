<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Unit\Attributes;

use Attribute;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use Turker\LaravelApiSpecs\Attributes\ExcludeRoute;

#[CoversClass(ExcludeRoute::class)]
final class ExcludeRouteTest extends TestCase
{
    #[Test]
    public function testCanBeInstantiated(): void
    {
        $attribute = new ExcludeRoute();

        $this->assertInstanceOf(ExcludeRoute::class, $attribute);
    }

    #[Test]
    public function testTargetsClassesAndMethodsAndIsNotRepeatable(): void
    {
        $reflection = new ReflectionClass(ExcludeRoute::class);
        $attributes = $reflection->getAttributes(Attribute::class);

        $this->assertCount(1, $attributes);

        /** @var Attribute $meta */
        $meta = $attributes[0]->newInstance();

        $this->assertSame(Attribute::TARGET_METHOD | Attribute::TARGET_CLASS, $meta->flags);
        $this->assertSame(0, $meta->flags & Attribute::IS_REPEATABLE);
    }

    #[Test]
    public function testCanBeAppliedToClassesAndMethods(): void
    {
        $target = new #[ExcludeRoute] class () {
            #[ExcludeRoute]
            public function hidden(): void
            {
            }
        };

        $classAttributes = (new ReflectionClass($target))->getAttributes(ExcludeRoute::class);
        $methodAttributes = (new ReflectionMethod($target, 'hidden'))->getAttributes(ExcludeRoute::class);

        $this->assertCount(1, $classAttributes);
        $this->assertInstanceOf(ExcludeRoute::class, $classAttributes[0]->newInstance());
        $this->assertCount(1, $methodAttributes);
        $this->assertInstanceOf(ExcludeRoute::class, $methodAttributes[0]->newInstance());
    }
}
