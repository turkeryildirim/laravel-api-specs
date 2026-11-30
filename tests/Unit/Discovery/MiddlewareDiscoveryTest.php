<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Unit\Discovery;

use Illuminate\Container\Container;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use stdClass;
use Turker\LaravelApiSpecs\Discovery\MiddlewareDiscovery;
use Turker\LaravelApiSpecs\Tests\TestCase;

#[CoversClass(MiddlewareDiscovery::class)]
final class MiddlewareDiscoveryTest extends TestCase
{
    #[Test]
    public function discoverSecurityMatchesExactBearerMiddleware(): void
    {
        $discovery = new MiddlewareDiscovery([
            'auth:sanctum' => ['type' => 'http', 'scheme' => 'bearer', 'bearerFormat' => 'JWT'],
        ]);

        $security = $discovery->discoverSecurity(['auth:sanctum']);

        $this->assertSame([['sanctum' => []]], $security);
        $this->assertSame([
            'sanctum' => ['type' => 'http', 'scheme' => 'bearer', 'bearerFormat' => 'JWT'],
        ], $discovery->getSecuritySchemes());
    }

    #[Test]
    public function discoverSecurityMatchesParameterizedMiddlewareByPrefix(): void
    {
        $discovery = new MiddlewareDiscovery([
            'auth:sanctum' => ['type' => 'http', 'scheme' => 'bearer'],
        ]);

        $security = $discovery->discoverSecurity(['auth:sanctum:read,write', 'auth:api-token']);

        $this->assertSame([
            ['sanctum' => []],
            ['api-token' => []],
        ], $security);
        $this->assertSame([
            'sanctum' => ['type' => 'http', 'scheme' => 'bearer'],
            'api-token' => ['type' => 'http', 'scheme' => 'bearer'],
        ], $discovery->getSecuritySchemes());
    }

    #[Test]
    public function discoverSecurityBuildsBearerApiKeyBasicAndOAuth2Schemes(): void
    {
        $discovery = new MiddlewareDiscovery([
            'auth:sanctum' => ['type' => 'http', 'scheme' => 'bearer', 'bearerFormat' => 'JWT'],
            'auth.basic' => ['type' => 'http', 'scheme' => 'basic'],
            'auth.session' => ['type' => 'apiKey', 'in' => 'cookie', 'name' => 'laravel_session'],
            'custom.api_key' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-API-Key'],
            'auth:api' => ['type' => 'oauth2'],
        ]);

        $security = $discovery->discoverSecurity([
            'auth:sanctum',
            'auth.basic',
            'auth.session',
            'custom.api_key:v1',
            'auth:api',
        ]);

        $this->assertSame([
            ['sanctum' => []],
            ['basic' => []],
            ['auth-session' => []],
            ['custom-api-key' => []],
            ['api' => []],
        ], $security);

        $schemes = $discovery->getSecuritySchemes();
        $this->assertSame(['type' => 'http', 'scheme' => 'bearer', 'bearerFormat' => 'JWT'], $schemes['sanctum']);
        $this->assertSame(['type' => 'http', 'scheme' => 'basic'], $schemes['basic']);
        $this->assertSame(
            ['type' => 'apiKey', 'in' => 'cookie', 'name' => 'laravel_session'],
            $schemes['auth-session'],
        );
        $this->assertSame(
            ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-API-Key'],
            $schemes['custom-api-key'],
        );
        $this->assertSame('oauth2', $schemes['api']['type']);
        $this->assertSame(url('/oauth/token'), $schemes['api']['flows']['clientCredentials']['tokenUrl']);
        $this->assertInstanceOf(stdClass::class, $schemes['api']['flows']['clientCredentials']['scopes']);
    }

    #[Test]
    public function discoverSecurityUsesCustomOAuth2TokenUrlWithoutTopLevelLeak(): void
    {
        $discovery = new MiddlewareDiscovery([
            'auth:api' => [
                'type' => 'oauth2',
                'tokenUrl' => 'https://auth.example.com/oauth/token',
                'description' => 'OAuth2 client credentials',
            ],
        ]);

        $security = $discovery->discoverSecurity(['auth:api']);
        $schemes = $discovery->getSecuritySchemes();

        $this->assertSame([['api' => []]], $security);
        $this->assertArrayNotHasKey('tokenUrl', $schemes['api']);
        $this->assertSame('OAuth2 client credentials', $schemes['api']['description']);
        $this->assertSame(
            'https://auth.example.com/oauth/token',
            $schemes['api']['flows']['clientCredentials']['tokenUrl'],
        );
        $this->assertInstanceOf(stdClass::class, $schemes['api']['flows']['clientCredentials']['scopes']);
    }

    #[Test]
    #[DataProvider('invalidOAuthTokenUrlProvider')]
    public function discoverSecurityFallsBackToDefaultTokenUrlWhenOAuth2TokenUrlIsInvalid(mixed $tokenUrl): void
    {
        $discovery = new MiddlewareDiscovery([
            'auth:api' => [
                'type' => 'oauth2',
                'tokenUrl' => $tokenUrl,
            ],
        ]);

        $security = $discovery->discoverSecurity(['auth:api']);
        $schemes = $discovery->getSecuritySchemes();

        $this->assertSame([['api' => []]], $security);
        $this->assertArrayNotHasKey('tokenUrl', $schemes['api']);
        $this->assertSame(url('/oauth/token'), $schemes['api']['flows']['clientCredentials']['tokenUrl']);
        $this->assertInstanceOf(stdClass::class, $schemes['api']['flows']['clientCredentials']['scopes']);
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function invalidOAuthTokenUrlProvider(): array
    {
        return [
            'empty string tokenUrl' => [''],
            'integer tokenUrl' => [12345],
            'null tokenUrl' => [null],
            'array tokenUrl' => [['https://auth.example.com/oauth/token']],
        ];
    }

    #[Test]
    public function discoverSecurityReadsAndNormalizesMiddlewareMapFromConfig(): void
    {
        config()->set('api-spec.middleware_map', [
            'auth:sanctum' => ['type' => 'http', 'scheme' => 'bearer'],
            10 => ['type' => 'http', 'scheme' => 'basic'],
            'invalid_def' => 'not-an-array',
        ]);

        $discovery = new MiddlewareDiscovery();

        $security = $discovery->discoverSecurity(['auth:sanctum', 'invalid_def']);

        $this->assertSame([['sanctum' => []]], $security);
        $this->assertSame([
            'sanctum' => ['type' => 'http', 'scheme' => 'bearer'],
        ], $discovery->getSecuritySchemes());
    }

    #[Test]
    public function discoverSecurityReturnsEmptyArrayForEmptyMiddlewareList(): void
    {
        $discovery = new MiddlewareDiscovery([
            'auth:sanctum' => ['type' => 'http', 'scheme' => 'bearer'],
        ]);

        $security = $discovery->discoverSecurity([]);

        $this->assertSame([], $security);
        $this->assertSame([], $discovery->getSecuritySchemes());
    }

    #[Test]
    public function discoverSecurityIgnoresUnmappedAndNonStringMiddleware(): void
    {
        $discovery = new MiddlewareDiscovery([
            'auth:sanctum' => ['type' => 'http', 'scheme' => 'bearer'],
        ]);

        $closure = static fn (): string => 'noop';
        $security = $discovery->discoverSecurity([$closure, '', 123, null, 'throttle:60,1', 'bindings']);

        $this->assertSame([], $security);
        $this->assertSame([], $discovery->getSecuritySchemes());
    }

    #[Test]
    public function discoverSecurityPreservesDefinitionsMissingTypeOrWithUnknownAuthType(): void
    {
        $discovery = new MiddlewareDiscovery([
            'auth:empty' => [],
            'auth:custom' => ['type' => 'mutualTLS', 'description' => 'Custom cert auth'],
        ]);

        $security = $discovery->discoverSecurity(['auth:empty', 'auth:custom']);

        $this->assertSame([
            ['empty' => []],
            ['custom' => []],
        ], $security);
        $this->assertSame([
            'empty' => [],
            'custom' => ['type' => 'mutualTLS', 'description' => 'Custom cert auth'],
        ], $discovery->getSecuritySchemes());
    }

    #[Test]
    public function discoverSecurityReturnsEmptyArrayWhenConfigMapIsNotArray(): void
    {
        config()->set('api-spec.middleware_map', 'invalid-map');

        $discovery = new MiddlewareDiscovery();

        $security = $discovery->discoverSecurity(['auth:sanctum']);

        $this->assertSame([], $security);
    }

    #[Test]
    public function discoverSecurityReturnsEmptyArrayWhenConfigServiceIsNotBound(): void
    {
        $originalContainer = Container::getInstance();
        Container::setInstance(new Container());

        try {
            $discovery = new MiddlewareDiscovery();
            $security = $discovery->discoverSecurity(['auth:sanctum']);
        } finally {
            Container::setInstance($originalContainer);
        }

        $this->assertSame([], $security);
    }

    #[Test]
    public function discoverSecurityReturnsEmptyArrayWhenConfigResolutionThrows(): void
    {
        $originalContainer = Container::getInstance();
        $container = new Container();
        $container->bind('config', static fn (): never => throw new RuntimeException('Config unavailable'));
        Container::setInstance($container);

        try {
            $discovery = new MiddlewareDiscovery();
            $security = $discovery->discoverSecurity(['auth:sanctum']);
        } finally {
            Container::setInstance($originalContainer);
        }

        $this->assertSame([], $security);
    }
}
