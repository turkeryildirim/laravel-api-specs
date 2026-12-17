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
            ['chainedResource', 'chainedUnknown', 'chainedMake', 'chainedCollection', 'conventionCollection',
                'explicitCollection', 'metaCollection', 'orphanCollection', 'orphanMetaCollection',
                'baseNameCollection', 'namedMessageOnly', 'namedData', 'namedError', 'namedConfiguredError',
                'positionalThenNamed', 'namedNotice'] as $action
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
                'notice' => [
                    'status_argument' => 1,
                    'status_parameter' => 'code',
                    'data_parameter' => 'payload',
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
        $this->assertInstanceOf(stdClass::class, $this->body($document, 'chainedUnknown')['properties']['data']);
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
        $this->assertSame('object', $meta['properties']['meta']['type']);
        $this->assertSame(['type' => 'integer'], $meta['properties']['meta']['properties']['total']);
        $this->assertArrayHasKey('WalletResource', $document['components']['schemas']);

        $orphan = $this->body($document, 'orphanCollection')['properties']['data'];
        $this->assertSame('array', $orphan['type']);
        $this->assertInstanceOf(stdClass::class, $orphan['items']);
    }

    #[Test]
    public function makeAndCollectionChainsOnTheDataArgumentAreUnwrapped(): void
    {
        $document = $this->discover();

        $made = $this->body($document, 'chainedMake')['properties']['data'];
        $this->assertArrayHasKey('is_active', $made['properties']);
        $collected = $this->body($document, 'chainedCollection')['properties']['data'];
        $this->assertSame('array', $collected['type']);
        $this->assertArrayHasKey('is_active', $collected['items']['properties']);
    }

    #[Test]
    public function collectionsResolveTheirCollectedResourceByBaseNameOrYieldUnspecifiedItems(): void
    {
        $document = $this->discover();

        $ledger = $this->body($document, 'baseNameCollection')['properties']['data'];
        $this->assertSame('array', $ledger['type']);
        $this->assertArrayHasKey('code', $ledger['items']['properties']);
        $this->assertArrayHasKey('Ledger', $document['components']['schemas']);

        $orphan = $this->body($document, 'orphanMetaCollection')['properties']['data'];
        $this->assertSame('object', $orphan['type']);
        $this->assertSame('array', $orphan['properties']['items']['type']);
        $this->assertInstanceOf(stdClass::class, $orphan['properties']['items']['items']);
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

    #[Test]
    public function namedDataAndStatusParametersComeFromConfigurationForUnregisteredMacros(): void
    {
        $document = $this->discover();

        $data = $this->body($document, 'namedNotice', '409')['properties']['data'];
        $this->assertSame('integer', $data['properties']['b']['type']);
    }
}
