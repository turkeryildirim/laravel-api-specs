<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Unit\Schema\OpenApi;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use stdClass;
use Turker\LaravelApiSpecs\Discovery\DiscoveryEngine;
use Turker\LaravelApiSpecs\Schema\OpenApi\OpenApiSpec;
use Turker\LaravelApiSpecs\Tests\TestCase;

#[CoversClass(OpenApiSpec::class)]
final class OpenApiSpecTest extends TestCase
{
    #[Test]
    public function itSerializesNumericComponentNamesAsObjectKeys(): void
    {
        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('discoverOpenApi')->willReturn([
            'paths' => [],
            'components' => ['schemas' => [0 => ['type' => 'string']]],
        ]);

        $spec = (new OpenApiSpec($engine))->build();
        $encoded = json_encode($spec, JSON_THROW_ON_ERROR);
        $decoded = json_decode($encoded, false, 512, JSON_THROW_ON_ERROR);

        $this->assertInstanceOf(stdClass::class, $decoded->components->schemas);
        $this->assertSame('string', $decoded->components->schemas->{'0'}->type);
    }

    #[Test]
    public function itBuildsDefaultOpenApi31StructureWithAppNameAndAppUrl(): void
    {
        config([
            'app.name' => 'Billing Service',
            'app.url' => 'https://billing.example.com',
        ]);

        $paths = [
            '/api/items' => [
                'get' => ['operationId' => 'items.index', 'responses' => ['200' => ['description' => 'Success']]],
            ],
        ];
        $components = [
            'schemas' => [
                'Item' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]],
            ],
        ];

        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('discoverOpenApi')->willReturn([
            'paths' => $paths,
            'components' => $components,
        ]);

        $spec = (new OpenApiSpec($engine))->build();

        $this->assertSame('3.1.0', $spec['openapi']);
        $this->assertSame(['title' => 'Billing Service', 'version' => '1.0.0'], $spec['info']);
        $this->assertSame(
            [['url' => 'https://billing.example.com', 'description' => 'Default']],
            $spec['servers'],
        );
        $this->assertSame($paths, $spec['paths']);
        $this->assertSame($components, $spec['components']);
        $this->assertArrayNotHasKey('tags', $spec);
        $this->assertArrayNotHasKey('security', $spec);
    }

    #[Test]
    public function itPreservesCustomTitleAndIncludesOptionalMetadata(): void
    {
        config([
            'app.name' => 'Ignored App Name',
            'api-spec.openapi' => [
                'version' => '3.1.1',
                'info' => [
                    'title' => 'Custom Public API',
                    'version' => '2.4.0',
                    'description' => 'Comprehensive API docs',
                    'termsOfService' => 'https://example.com/tos',
                    'contact' => ['name' => 'API Team', 'email' => 'api@example.com'],
                    'license' => ['name' => 'MIT', 'url' => 'https://opensource.org/licenses/MIT'],
                ],
                'servers' => [
                    ['url' => 'https://prod.example.com', 'description' => 'Production'],
                    'invalid-entry',
                ],
                'tags' => [
                    ['name' => 'Items', 'description' => 'Item operations'],
                ],
                'security' => [
                    ['sanctum' => []],
                ],
            ],
        ]);

        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('discoverOpenApi')->willReturn([
            'paths' => ['/api/ping' => ['get' => ['responses' => ['200' => ['description' => 'OK']]]]],
            'components' => [],
        ]);

        $spec = (new OpenApiSpec($engine))->build();

        $this->assertSame('3.1.1', $spec['openapi']);
        $this->assertSame(
            [
                'title' => 'Custom Public API',
                'version' => '2.4.0',
                'description' => 'Comprehensive API docs',
                'termsOfService' => 'https://example.com/tos',
                'contact' => ['name' => 'API Team', 'email' => 'api@example.com'],
                'license' => ['name' => 'MIT', 'url' => 'https://opensource.org/licenses/MIT'],
            ],
            $spec['info'],
        );
        $this->assertSame(
            [['url' => 'https://prod.example.com', 'description' => 'Production']],
            $spec['servers'],
        );
        $this->assertSame([['name' => 'Items', 'description' => 'Item operations']], $spec['tags']);
        $this->assertSame([['sanctum' => []]], $spec['security']);
        $this->assertArrayNotHasKey('components', $spec);
    }

    #[Test]
    public function itOmitsEmptyComponentsAndEncodesEmptyPathsAsStdClass(): void
    {
        config([
            'app.name' => '',
            'api-spec.openapi.servers' => [],
        ]);

        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('discoverOpenApi')->willReturn([
            'paths' => [],
            'components' => [],
        ]);

        $spec = (new OpenApiSpec($engine))->build();
        $json = json_encode($spec, JSON_THROW_ON_ERROR);

        $this->assertInstanceOf(stdClass::class, $spec['paths']);
        $this->assertSame('Laravel API', $spec['info']['title']);
        $this->assertArrayNotHasKey('servers', $spec);
        $this->assertArrayNotHasKey('components', $spec);
        $this->assertStringContainsString('"paths":{}', $json);
    }

    #[Test]
    #[DataProvider('emptyAppUrlProvider')]
    public function itFallsBackToLocalhostWhenAppUrlIsEmptyOrInvalid(mixed $appUrl): void
    {
        config([
            'app.url' => $appUrl,
            'api-spec.openapi.servers' => [
                ['url' => null, 'description' => 'Default'],
            ],
        ]);

        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('discoverOpenApi')->willReturn([
            'paths' => [],
            'components' => [],
        ]);

        $spec = (new OpenApiSpec($engine))->build();

        $this->assertSame(
            [['url' => 'http://localhost', 'description' => 'Default']],
            $spec['servers'],
        );
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function emptyAppUrlProvider(): array
    {
        return [
            'empty string' => [''],
            'null' => [null],
            'non-string' => [12345],
        ];
    }

    #[Test]
    public function itHandlesMissingAndMalformedOptionalConfigKeysSafely(): void
    {
        config([
            'app.name' => 'Fallback App',
            'api-spec.openapi' => 'not-an-array',
        ]);

        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('discoverOpenApi')->willReturn([
            'paths' => [],
            'components' => [],
        ]);

        $spec = (new OpenApiSpec($engine))->build();

        $this->assertSame('3.1.0', $spec['openapi']);
        $this->assertSame(['title' => 'Fallback App', 'version' => '1.0.0'], $spec['info']);
        $this->assertArrayNotHasKey('servers', $spec);
        $this->assertArrayNotHasKey('tags', $spec);
        $this->assertArrayNotHasKey('security', $spec);
    }

    #[Test]
    public function itAppendsOperationTagsAfterConfigTagsWithoutDuplicates(): void
    {
        config(['api-spec.openapi.tags' => [
            ['name' => 'Orders', 'description' => 'Order ops', 'externalDocs' => ['url' => 'https://example.com']],
            ['description' => 'malformed, no name'],
            'junk',
        ]]);

        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('discoverOpenApi')->willReturn([
            'paths' => [
                '/a' => [
                    'get' => ['tags' => ['Users', 'Orders']],
                    'post' => ['tags' => ['Users', 'users', 5, '']],
                    'parameters' => [['name' => 'x']],
                ],
                '/b' => ['get' => ['tags' => ['Billing']], 'put' => ['summary' => 'no tags']],
            ],
            'components' => [],
        ]);

        $spec = (new OpenApiSpec($engine))->build();

        $this->assertSame([
            ['name' => 'Orders', 'description' => 'Order ops', 'externalDocs' => ['url' => 'https://example.com']],
            ['description' => 'malformed, no name'],
            'junk',
            ['name' => 'Users'],
            ['name' => 'users'],
            ['name' => 'Billing'],
        ], $spec['tags']);
    }

    #[Test]
    public function itDeclaresOperationTagsWhenConfigTagsAreMissingOrInvalid(): void
    {
        config(['api-spec.openapi.tags' => 'nope']);

        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('discoverOpenApi')->willReturn([
            'paths' => ['/a' => ['get' => ['tags' => ['Users']]]],
            'components' => [],
        ]);

        $spec = (new OpenApiSpec($engine))->build();

        $this->assertSame([['name' => 'Users']], $spec['tags']);
    }
}
