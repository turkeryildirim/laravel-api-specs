<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Unit\Discovery;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use RuntimeException;
use stdClass;
use Turker\LaravelApiSpecs\Discovery\ClassFileScanner;
use Turker\LaravelApiSpecs\Discovery\EventDiscovery;
use Turker\LaravelApiSpecs\Report\DiscoveryReport;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Explicit\ChannelHandler;
use Turker\LaravelApiSpecs\Tests\TestCase;

#[CoversClass(EventDiscovery::class)]
class EventDiscoveryTest extends TestCase
{
    #[Test]
    public function itDiscoversBroadcastAndDirectoryEventsWithTypedConstructorPayloads(): void
    {
        $report = new DiscoveryReport();
        $discovery = new EventDiscovery($report);

        $channels = $discovery->discover([__DIR__ . '/../../Fixtures/Discovery/Events']);

        $this->assertSame(['orderShipped', 'paymentProcessed'], array_keys($channels));

        $shipped = $channels['orderShipped'];
        $this->assertSame('broadcast.orderShipped', $shipped['address']);
        $this->assertSame('receive', $shipped['action']);
        $this->assertSame('OrderShipped', $shipped['messages']['orderShipped']['summary']);
        $this->assertSame([
            'type' => 'object',
            'properties' => [
                'orderId' => ['type' => 'integer'],
                'weight' => ['type' => 'number'],
                'express' => ['type' => 'boolean'],
                'items' => ['type' => 'array'],
                'carrier' => ['type' => 'string'],
                'warehouseId' => ['type' => 'integer'],
                'reference' => ['type' => 'string'],
                'note' => ['type' => 'string'],
            ],
        ], $shipped['messages']['orderShipped']['payload']);

        $processed = $channels['paymentProcessed'];
        $this->assertSame('paymentProcessed', $processed['address']);
        $this->assertSame('receive', $processed['action']);
        $this->assertSame('object', $processed['messages']['paymentProcessed']['payload']['type']);
        $this->assertInstanceOf(stdClass::class, $processed['messages']['paymentProcessed']['payload']['properties']);

        $this->assertSame([
            ['type' => 'success', 'category' => 'asyncapi', 'message' => 'Event: OrderShipped (broadcast)'],
            ['type' => 'success', 'category' => 'asyncapi', 'message' => 'Event: PaymentProcessed'],
            ['type' => 'success', 'category' => 'asyncapi', 'message' => '2 channel(s) discovered'],
        ], $report->getSuccesses());
    }

    #[Test]
    public function itDiscoversEventSuffixClassesAndIgnoresPlainClasses(): void
    {
        $report = new DiscoveryReport();
        $discovery = new EventDiscovery($report);

        $channels = $discovery->discover([__DIR__ . '/../../Fixtures/Discovery/PlainDir']);

        $this->assertSame(['invoicePaidEvent'], array_keys($channels));
        $this->assertSame([
            'address' => 'invoicePaidEvent',
            'action' => 'receive',
            'messages' => [
                'invoicePaidEvent' => [
                    'summary' => 'InvoicePaidEvent',
                    'payload' => [
                        'type' => 'object',
                        'properties' => [
                            'invoiceId' => ['type' => 'string'],
                        ],
                    ],
                ],
            ],
        ], $channels['invoicePaidEvent']);
    }

    #[Test]
    public function itDiscoversObserverLifecycleChannelsWithModelSchemaReferences(): void
    {
        $report = new DiscoveryReport();
        $discovery = new EventDiscovery($report);

        $channels = $discovery->discover([
            __DIR__ . '/../../Fixtures/Discovery/TargetModels',
            __DIR__ . '/../../Fixtures/Discovery/Observers',
        ]);

        $this->assertSame([
            'AuditWatcher.created',
            'AuditWatcher.updated',
            'Category.created',
            'Category.updated',
            'Category.deleted',
            'Category.restored',
            'Category.forceDeleted',
        ], array_keys($channels));

        $this->assertSame([
            'address' => 'categories.created',
            'action' => 'receive',
            'messages' => [
                'CategoryCreated' => [
                    'summary' => 'Category created',
                    'payload' => ['$ref' => '#/components/schemas/Category'],
                ],
            ],
        ], $channels['Category.created']);
        $this->assertSame('categories.forceDeleted', $channels['Category.forceDeleted']['address']);
        $this->assertSame('audit_watcher.created', $channels['AuditWatcher.created']['address']);
        $this->assertSame(
            ['$ref' => '#/components/schemas/AuditWatcher'],
            $channels['AuditWatcher.created']['messages']['AuditWatcherCreated']['payload'],
        );
    }

    #[Test]
    public function itResolvesObserverModelViaParamTypeNonModelClassAndFallback(): void
    {
        $report = new DiscoveryReport();
        $discovery = new EventDiscovery($report);

        $channels = $discovery->discover([
            __DIR__ . '/../../Fixtures/Discovery/Observers',
            __DIR__ . '/../../Fixtures/Discovery/ObserversFallback',
        ]);

        $this->assertSame(
            ['$ref' => '#/components/schemas/Category'],
            $channels['Category.created']['messages']['CategoryCreated']['payload'],
        );
        $this->assertSame(
            ['$ref' => '#/components/schemas/PlainSubject'],
            $channels['PlainSubject.created']['messages']['PlainSubjectCreated']['payload'],
        );
        $this->assertSame(
            ['$ref' => '#/components/schemas/UnknownTarget'],
            $channels['UnknownTarget.created']['messages']['UnknownTargetCreated']['payload'],
        );
    }

    /**
     * @param list<string> $expectedMergeMessageKeys
     */
    #[Test]
    #[DataProvider('autoDiscoveryModeProvider')]
    public function itDiscoversExplicitAsyncApiChannelAttributesInBothModes(
        bool $autoDiscovery,
        array $expectedMergeMessageKeys,
    ): void {
        $report = new DiscoveryReport();
        $discovery = new EventDiscovery($report);

        $channels = $discovery->discover(
            [__DIR__ . '/../../Fixtures/Discovery/Explicit'],
            $autoDiscovery,
        );

        $this->assertArrayHasKey('ordersCreated', $channels);
        $this->assertArrayHasKey('ordersCancelled', $channels);
        $this->assertArrayHasKey('paymentsSettled', $channels);
        $this->assertArrayHasKey('invalidAction', $channels);
        $this->assertArrayHasKey('fallbackChannelIdMethod', $channels);
        $this->assertArrayHasKey('explicitMergeEvent', $channels);

        $this->assertSame([
            'address' => 'orders.created',
            'action' => 'send',
            'messages' => [
                'ordersCreatedMessage' => [
                    'summary' => 'Order created notifications',
                    'payload' => ['$ref' => '#/components/schemas/OrderPayload'],
                ],
            ],
            'description' => 'Order created notifications',
        ], $channels['ordersCreated']);

        $this->assertSame('receive', $channels['ordersCancelled']['action']);
        $this->assertArrayNotHasKey('description', $channels['ordersCancelled']);
        $this->assertInstanceOf(
            stdClass::class,
            $channels['ordersCancelled']['messages']['ordersCancelledMessage']['payload']['properties'],
        );

        $this->assertSame('receive', $channels['paymentsSettled']['action']);
        $this->assertSame('Payment settled event', $channels['paymentsSettled']['description']);
        $this->assertSame('send', $channels['invalidAction']['action']);
        $this->assertSame('...', $channels['fallbackChannelIdMethod']['address']);

        $this->assertSame([
            [
                'type' => 'warning',
                'category' => 'asyncapi',
                'message' => "Invalid AsyncApiChannel action 'publish' on handleInvalidAction; defaulting to 'send'",
            ],
        ], $report->getWarnings());

        $merged = $channels['explicitMergeEvent'];
        $this->assertSame('send', $merged['action']);
        $this->assertSame('Merged channel description', $merged['description']);
        $this->assertSame($expectedMergeMessageKeys, array_keys($merged['messages']));
    }

    /**
     * @return array<string, array{autoDiscovery: bool, expectedMergeMessageKeys: list<string>}>
     */
    public static function autoDiscoveryModeProvider(): array
    {
        return [
            'auto_discovery_enabled' => [
                'autoDiscovery' => true,
                'expectedMergeMessageKeys' => ['explicitMergeEvent', 'explicitMergeEventMessage'],
            ],
            'auto_discovery_disabled' => [
                'autoDiscovery' => false,
                'expectedMergeMessageKeys' => ['explicitMergeEventMessage'],
            ],
        ];
    }

    #[Test]
    public function itIgnoresPlainEventsAndObserversWhenAutoDiscoveryIsDisabled(): void
    {
        $report = new DiscoveryReport();
        $discovery = new EventDiscovery($report);

        $channels = $discovery->discover([
            __DIR__ . '/../../Fixtures/Discovery/Events',
            __DIR__ . '/../../Fixtures/Discovery/PlainDir',
            __DIR__ . '/../../Fixtures/Discovery/Observers',
        ], false);

        $this->assertSame([], $channels);
        $this->assertSame([
            ['type' => 'success', 'category' => 'asyncapi', 'message' => '0 channel(s) discovered'],
        ], $report->getSuccesses());
    }

    #[Test]
    public function itReturnsEmptyArrayForNonExistentDirectory(): void
    {
        $report = new DiscoveryReport();
        $discovery = new EventDiscovery($report);

        $channels = $discovery->discover([__DIR__ . '/non-existent-events-dir']);

        $this->assertSame([], $channels);
        $this->assertSame([
            ['type' => 'success', 'category' => 'asyncapi', 'message' => '0 channel(s) discovered'],
        ], $report->getSuccesses());
    }

    #[Test]
    public function itLogsWarningWhenUnresolvableClassCannotBeReflected(): void
    {
        $scanner = $this->createStub(ClassFileScanner::class);
        $scanner->method('phpFiles')->willReturn(['/fake/GhostEvent.php']);
        $scanner->method('classFromFile')->willReturn('Turker\\Missing\\GhostEvent');

        $report = new DiscoveryReport();
        $discovery = new EventDiscovery($report, $scanner);

        $channels = $discovery->discover(['/fake']);

        $this->assertSame([], $channels);
        $this->assertSame([
            [
                'type' => 'warning',
                'category' => 'asyncapi',
                'message' => 'Could not analyze Turker\\Missing\\GhostEvent: reflection failed',
            ],
            [
                'type' => 'warning',
                'category' => 'asyncapi',
                'message' => 'Could not analyze Turker\\Missing\\GhostEvent: reflection failed',
            ],
        ], $report->getWarnings());
    }

    #[Test]
    public function itLogsWarningWhenExplicitChannelReflectionThrows(): void
    {
        $scanner = $this->createStub(ClassFileScanner::class);
        $scanner->method('phpFiles')->willReturn(['/fake/ChannelHandler.php']);
        $scanner->method('classFromFile')->willReturn(ChannelHandler::class);

        $report = new DiscoveryReport();
        $discovery = new class ($report, $scanner) extends EventDiscovery {
            protected function reflectClassIfExists(string $className): ?ReflectionClass
            {
                throw new RuntimeException('Explicit reflection failure');
            }
        };

        $channels = $discovery->discover(['/fake'], false);

        $this->assertSame([], $channels);
        $this->assertSame([
            [
                'type' => 'warning',
                'category' => 'asyncapi',
                'message' => 'Could not analyze ' . ChannelHandler::class . ': Explicit reflection failure',
            ],
        ], $report->getWarnings());
    }
}
