<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Integration;

use Illuminate\Contracts\Routing\Registrar;
use Illuminate\Support\Facades\Response;
use PHPUnit\Framework\Attributes\Test;
use stdClass;
use Turker\LaravelApiSpecs\Discovery\DiscoveryEngine;
use Turker\LaravelApiSpecs\Tests\Fixtures\Macro\ExtraController;
use Turker\LaravelApiSpecs\Tests\TestCase;

final class ResponseMacroDataTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Response::macro('success', static fn ($data = null, ?string $message = null) => null);
        Response::macro('error', static fn (mixed $data, string $key, int $status, array $replace = []) => null);
    }

    /**
     * @return array<string, mixed>
     */
    private function discover(): array
    {
        $router = $this->app->make(Registrar::class);
        foreach (
            ['chainedResource', 'chainedUnknown', 'conventionCollection', 'explicitCollection', 'metaCollection',
                'orphanCollection', 'namedMessageOnly', 'namedData', 'namedError', 'namedConfiguredError',
                'positionalThenNamed'] as $action
        ) {
            $router->get('/extra/' . $action, [ExtraController::class, $action]);
        }

        $envelope = ['type' => 'object', 'properties' => ['status' => ['type' => 'string']]];

        return (new DiscoveryEngine(
            $router,
            autoDiscoveryEnabled: true,
            scanConfig: ['models' => [], 'resources' => []],
            responseMacros: [
                'success' => ['status' => 200, 'envelope' => $envelope],
                'error' => ['status_argument' => 2, 'envelope' => $envelope],
                'failure' => [
                    'status_argument' => 1,
                    'status_parameter' => 'code',
                    'data_argument' => null,
                    'envelope' => $envelope,
                ],
            ],
        ))->discoverOpenApi();
    }

    /**
     * @param array<string, mixed> $document
     * @return array<string, mixed>
     */
    private function body(array $document, string $action, string $status = '200'): array
    {
        $responses = $document['paths']['/extra/' . $action]['get']['responses'];

        return $responses[$status]['content']['application/json']['schema'];
    }

    #[Test]
    public function methodChainsOnTheDataArgumentAreUnwrapped(): void
    {
        $document = $this->discover();

        $data = $this->body($document, 'chainedResource')['properties']['data'];
        $this->assertArrayHasKey('id', $data['properties']);
        $this->assertEquals(new stdClass(), $this->body($document, 'chainedUnknown')['properties']['data']);
    }

    #[Test]
    public function customResourceCollectionsResolveTheCollectedResource(): void
    {
        $document = $this->discover();

        $convention = $this->body($document, 'conventionCollection')['properties']['data'];
        $this->assertSame('array', $convention['type']);
        $this->assertArrayHasKey('is_active', $convention['items']['properties']);

        $explicit = $this->body($document, 'explicitCollection')['properties']['data'];
        $this->assertSame('array', $explicit['type']);
        $this->assertArrayHasKey('name', $explicit['items']['properties']);

        $meta = $this->body($document, 'metaCollection')['properties']['data'];
        $this->assertSame('object', $meta['type']);
        $this->assertSame('array', $meta['properties']['items']['type']);
        $this->assertSame('#/components/schemas/WalletResource', $meta['properties']['items']['items']['$ref']);
        $this->assertSame('array', $meta['properties']['meta']['type']);
        $this->assertArrayHasKey('WalletResource', $document['components']['schemas']);

        $orphan = $this->body($document, 'orphanCollection')['properties']['data'];
        $this->assertSame('array', $orphan['type']);
        $this->assertEquals(new stdClass(), $orphan['items']);
    }

    #[Test]
    public function namedArgumentsAreMappedToMacroParameters(): void
    {
        $document = $this->discover();

        $this->assertSame(['type' => 'null'], $this->body($document, 'namedMessageOnly')['properties']['data']);
        $named = $this->body($document, 'namedData')['properties']['data'];
        $this->assertSame('integer', $named['properties']['a']['type']);
        $this->assertArrayHasKey('409', $document['paths']['/extra/namedError']['get']['responses']);
        $this->assertArrayHasKey('418', $document['paths']['/extra/namedConfiguredError']['get']['responses']);
        $mixed = $this->body($document, 'positionalThenNamed')['properties']['data'];
        $this->assertArrayHasKey('id', $mixed['properties']);
    }
}
