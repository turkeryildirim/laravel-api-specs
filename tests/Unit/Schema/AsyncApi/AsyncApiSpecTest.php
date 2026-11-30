<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Unit\Schema\AsyncApi;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Turker\LaravelApiSpecs\Discovery\DiscoveryEngine;
use Turker\LaravelApiSpecs\Schema\AsyncApi\AsyncApiSpec;
use Turker\LaravelApiSpecs\Tests\TestCase;

#[CoversClass(AsyncApiSpec::class)]
final class AsyncApiSpecTest extends TestCase
{
    #[Test]
    public function itBuildsAsyncApi31StructureWithAppNameAndDiscoveredSections(): void
    {
        config([
            'app.name' => 'Orders Service',
            'api-spec.asyncapi' => [
                'version' => '3.1.0',
                'id' => 'urn:orders:asyncapi',
                'info' => [
                    'title' => 'Laravel Async API',
                    'version' => '1.2.0',
                    'description' => 'Async event catalog',
                ],
                'servers' => [
                    'production' => ['host' => 'broker.example.com:9092', 'protocol' => 'kafka'],
                ],
                'default_content_type' => 'application/json',
            ],
        ]);

        $channels = [
            'ordersPlaced' => [
                'address' => 'orders.placed',
                'action' => 'send',
                'messages' => [
                    'ordersPlacedMessage' => ['summary' => 'Order placed', 'payload' => ['type' => 'object']],
                ],
            ],
        ];
        $operations = [
            'onOrdersPlaced' => [
                'action' => 'send',
                'channel' => ['$ref' => '#/channels/ordersPlaced'],
                'summary' => 'Order placed',
                'messages' => [['$ref' => '#/channels/ordersPlaced/messages/ordersPlacedMessage']],
            ],
        ];

        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('discoverAsyncApi')->willReturn([
            'channels' => $channels,
            'operations' => $operations,
        ]);

        $spec = (new AsyncApiSpec($engine))->build();

        $this->assertSame('3.1.0', $spec['asyncapi']);
        $this->assertSame(
            [
                'title' => 'Orders Service Async API',
                'version' => '1.2.0',
                'description' => 'Async event catalog',
            ],
            $spec['info'],
        );
        $this->assertSame('urn:orders:asyncapi', $spec['id']);
        $this->assertSame('application/json', $spec['defaultContentType']);
        $this->assertSame(
            ['production' => ['host' => 'broker.example.com:9092', 'protocol' => 'kafka']],
            $spec['servers'],
        );
        $this->assertSame($channels, $spec['channels']);
        $this->assertSame($operations, $spec['operations']);
    }

    #[Test]
    public function itPreservesCustomTitleWhenNotDefault(): void
    {
        config([
            'app.name' => 'Ignored Name',
            'api-spec.asyncapi.info.title' => 'Custom Event Bus',
        ]);

        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('discoverAsyncApi')->willReturn([
            'channels' => [],
            'operations' => [],
        ]);

        $spec = (new AsyncApiSpec($engine))->build();

        $this->assertSame('Custom Event Bus', $spec['info']['title']);
    }

    #[Test]
    public function itOmitsEmptyChannelsOperationsAndOptionalKeys(): void
    {
        config([
            'app.name' => '',
            'api-spec.asyncapi' => [
                'version' => null,
                'id' => null,
                'info' => [
                    'title' => null,
                    'version' => null,
                    'description' => '',
                ],
                'servers' => [],
                'default_content_type' => '',
            ],
        ]);

        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('discoverAsyncApi')->willReturn([
            'channels' => [],
            'operations' => [],
        ]);

        $spec = (new AsyncApiSpec($engine))->build();

        $this->assertSame('3.1.0', $spec['asyncapi']);
        $this->assertSame(
            ['title' => 'Laravel API Async API', 'version' => '1.0.0'],
            $spec['info'],
        );
        $this->assertArrayNotHasKey('id', $spec);
        $this->assertArrayNotHasKey('defaultContentType', $spec);
        $this->assertArrayNotHasKey('servers', $spec);
        $this->assertArrayNotHasKey('channels', $spec);
        $this->assertArrayNotHasKey('operations', $spec);
    }

    #[Test]
    public function itHandlesNonArrayAsyncApiConfigGracefully(): void
    {
        config([
            'app.name' => 'Event Hub',
            'api-spec.asyncapi' => 'invalid',
        ]);

        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('discoverAsyncApi')->willReturn([
            'channels' => [],
            'operations' => [],
        ]);

        $spec = (new AsyncApiSpec($engine))->build();

        $this->assertSame('3.1.0', $spec['asyncapi']);
        $this->assertSame(['title' => 'Event Hub Async API', 'version' => '1.0.0'], $spec['info']);
    }
}
