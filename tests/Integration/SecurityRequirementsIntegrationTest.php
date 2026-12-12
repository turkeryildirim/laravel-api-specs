<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Integration;

use Illuminate\Contracts\Routing\Registrar;
use PHPUnit\Framework\Attributes\Test;
use Turker\LaravelApiSpecs\Discovery\DiscoveryEngine;
use Turker\LaravelApiSpecs\Schema\OpenApi\OpenApiSpec;
use Turker\LaravelApiSpecs\Schema\Postman\PostmanCollection;
use Turker\LaravelApiSpecs\Tests\Fixtures\Integration\Controllers\SecurityController;
use Turker\LaravelApiSpecs\Tests\TestCase;

final class SecurityRequirementsIntegrationTest extends TestCase
{
    #[Test]
    public function itPreservesOverridesAndBuildsCombinedPostmanCredentials(): void
    {
        config([
            'api-spec.openapi.security' => [['bearer' => []]],
            'api-spec.openapi.components.securitySchemes' => [
                'bearer' => ['type' => 'http', 'scheme' => 'bearer'],
                'apiKey' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-Key'],
                'oauth' => ['type' => 'oauth2', 'flows' => []],
                '0' => ['type' => 'http', 'scheme' => 'basic'],
            ],
        ]);
        $router = $this->app->make(Registrar::class);
        foreach (['combined', 'public', 'anonymous', 'inherited', 'unknown', 'numeric'] as $method) {
            $router->get('/security/' . $method, [SecurityController::class, $method]);
        }
        $engine = new DiscoveryEngine($router, autoDiscoveryEnabled: false);
        $spec = (new OpenApiSpec($engine))->build();

        $paths = $spec['paths'];
        $this->assertSame(
            [['bearer' => [], 'apiKey' => []], ['oauth' => ['read']]],
            $paths['/security/combined']['get']['security'],
        );
        $this->assertSame([], $paths['/security/public']['get']['security']);
        $this->assertInstanceOf(\stdClass::class, $paths['/security/anonymous']['get']['security'][0]);
        $this->assertArrayNotHasKey('security', $paths['/security/inherited']['get']);
        $this->assertSame([['bearer' => []]], $spec['security']);
        $securityWarnings = array_filter(
            $engine->getReport()->getWarnings(),
            static fn (array $warning): bool => $warning['category'] === 'security',
        );
        $this->assertSame(['Unknown security scheme: missing'], array_column($securityWarnings, 'message'));

        $collection = (new PostmanCollection($engine))->build();
        $items = $collection['item'][0]['item'];
        $combined = $items[0]['request'];
        $this->assertSame('bearer', $combined['auth']['type']);
        $this->assertSame(['key' => 'X-Key', 'value' => '{{api_key_apiKey}}'], $combined['header'][2]);
        $this->assertArrayNotHasKey('auth', $items[1]['request']);
        $this->assertArrayNotHasKey('auth', $items[2]['request']);
        $this->assertSame('bearer', $items[3]['request']['auth']['type']);
        $this->assertSame('basic', $items[5]['request']['auth']['type']);
    }
}
