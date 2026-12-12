<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Integration;

use Illuminate\Contracts\Routing\Registrar;
use PHPUnit\Framework\Attributes\Test;
use Turker\LaravelApiSpecs\Discovery\DiscoveryEngine;
use Turker\LaravelApiSpecs\Schema\Postman\PostmanCollection;
use Turker\LaravelApiSpecs\Tests\Fixtures\Integration\Controllers\HeaderController;
use Turker\LaravelApiSpecs\Tests\TestCase;

final class HeaderSupportIntegrationTest extends TestCase
{
    #[Test]
    public function explicitHeadersAppearInOpenApiAndPostman(): void
    {
        $router = $this->app->make(Registrar::class);
        $router->post('/api/headers', [HeaderController::class, 'store']);
        $router->get('/api/header-only', [HeaderController::class, 'headerOnly']);
        $engine = new DiscoveryEngine($router, autoDiscoveryEnabled: false);

        $openApi = $engine->discoverOpenApi();
        $operation = $openApi['paths']['/api/headers']['post'];
        $this->assertCount(2, $operation['parameters']);
        $this->assertSame('header', $operation['parameters'][0]['in']);
        $this->assertSame('abc', $operation['parameters'][0]['schema']['example']);
        $this->assertSame(1, $operation['parameters'][1]['schema']['minimum']);
        $headers201 = (array) $operation['responses'][201]['headers'];
        $this->assertArrayHasKey('X-RateLimit', $headers201);
        $this->assertArrayNotHasKey('x-ratelimit', $headers201);
        $this->assertArrayNotHasKey('Content-Type', $headers201);
        $this->assertArrayHasKey('X-Result', (array) $operation['responses'][204]['headers']);
        $numericHeaders = json_decode(json_encode($operation['responses'][203]['headers'], JSON_THROW_ON_ERROR));
        $this->assertInstanceOf(\stdClass::class, $numericHeaders);
        $this->assertSame('string', $numericHeaders->{'0'}->schema->type);
        $this->assertSame('X-Only', $openApi['paths']['/api/header-only']['get']['parameters'][0]['name']);
        $headerWarnings = array_filter(
            $engine->getReport()->getWarnings(),
            static fn (array $warning): bool => $warning['category'] === 'headers',
        );
        $this->assertEqualsCanonicalizing([
            'Duplicate request header: x-retry',
            'Invalid or reserved request header: Authorization',
            'Duplicate response header: x-ratelimit',
            'Invalid or reserved response header: Content-Type',
        ], array_column($headerWarnings, 'message'));

        $collection = (new PostmanCollection($engine))->build();
        $headers = $collection['item'][0]['item'][0]['request']['header'];
        $this->assertSame('X-Request-Id', $headers[2]['key']);
        $this->assertSame('abc', $headers[2]['value']);
        $this->assertFalse($headers[2]['disabled']);
        $this->assertSame('2', $headers[3]['value']);
        $this->assertTrue($headers[3]['disabled']);
    }
}
