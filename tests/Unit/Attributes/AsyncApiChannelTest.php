<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Unit\Attributes;

use Attribute;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use Turker\LaravelApiSpecs\Attributes\AsyncApiChannel;

#[CoversClass(AsyncApiChannel::class)]
final class AsyncApiChannelTest extends TestCase
{
    #[Test]
    public function testSetsDefaultValuesWhenOnlyAddressIsProvided(): void
    {
        $attribute = new AsyncApiChannel('orders.created');

        $this->assertSame('orders.created', $attribute->address);
        $this->assertSame('send', $attribute->action);
        $this->assertNull($attribute->description);
        $this->assertNull($attribute->messageSchema);
    }

    #[Test]
    public function testSetsAllPropertiesWhenExplicitlyProvided(): void
    {
        $attribute = new AsyncApiChannel(
            address: 'orders.updated',
            action: 'receive',
            description: 'Receives order status updates',
            messageSchema: 'OrderUpdatedEvent',
        );

        $this->assertSame('orders.updated', $attribute->address);
        $this->assertSame('receive', $attribute->action);
        $this->assertSame('Receives order status updates', $attribute->description);
        $this->assertSame('OrderUpdatedEvent', $attribute->messageSchema);
    }

    #[Test]
    public function testTargetsClassesAndMethodsAndIsRepeatable(): void
    {
        $reflection = new ReflectionClass(AsyncApiChannel::class);
        $attributes = $reflection->getAttributes(Attribute::class);

        $this->assertCount(1, $attributes);

        /** @var Attribute $meta */
        $meta = $attributes[0]->newInstance();
        $expectedFlags = Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE;

        $this->assertSame($expectedFlags, $meta->flags);
    }

    #[Test]
    public function testCanBeRepeatedOnClassesAndMethods(): void
    {
        $target = new #[AsyncApiChannel('users.created')] #[AsyncApiChannel('users.deleted', 'receive')] class () {
            #[AsyncApiChannel('orders.placed')]
            #[AsyncApiChannel('orders.cancelled', 'receive', 'Cancelled order', 'OrderCancelled')]
            public function handle(): void
            {
            }
        };

        $classAttributes = (new ReflectionClass($target))->getAttributes(AsyncApiChannel::class);
        $methodAttributes = (new ReflectionMethod($target, 'handle'))->getAttributes(AsyncApiChannel::class);

        $this->assertCount(2, $classAttributes);
        $this->assertSame('users.created', $classAttributes[0]->newInstance()->address);
        $this->assertSame('receive', $classAttributes[1]->newInstance()->action);

        $this->assertCount(2, $methodAttributes);
        $this->assertSame('orders.placed', $methodAttributes[0]->newInstance()->address);
        $this->assertSame('OrderCancelled', $methodAttributes[1]->newInstance()->messageSchema);
    }
}
