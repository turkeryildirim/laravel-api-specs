<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Integration;

use Illuminate\Contracts\Routing\Registrar;
use PHPUnit\Framework\Attributes\Test;
use Turker\LaravelApiSpecs\Discovery\DiscoveryEngine;
use Turker\LaravelApiSpecs\Tests\Fixtures\Macro\ChainController;
use Turker\LaravelApiSpecs\Tests\Fixtures\Macro\MacroController;
use Turker\LaravelApiSpecs\Tests\TestCase;

final class ResponseMacroIntegrationTest extends TestCase
{
    /**
     * @return array<string, array<string, mixed>>
     */
    private function macros(): array
    {
        return [
            'success' => [
                'status' => 200,
                'envelope' => [
                    'type' => 'object',
                    'properties' => ['status' => ['type' => 'string'], 'message' => ['type' => ['string', 'null']]],
                ],
            ],
            'error' => [
                'status_argument' => 2,
                'envelope' => ['type' => 'object', 'properties' => ['status' => ['type' => 'string']]],
            ],
        ];
    }

    /**
     * @param array<string, array<string, mixed>>|null $macros
     * @return array<string, mixed>
     */
    private function discover(?array $macros, bool $autoDiscovery = true): array
    {
        $router = $this->app->make(Registrar::class);
        $router->get('/items/{id}', [MacroController::class, 'show']);
        $router->get('/items', [MacroController::class, 'index']);
        $router->post('/items', [MacroController::class, 'store']);
        $router->delete('/items/{id}', [MacroController::class, 'destroy']);
        $router->put('/items/{id}', [MacroController::class, 'update']);
        $router->post('/fail', [MacroController::class, 'failOnly']);
        $router->post('/dynamic/{status}', [MacroController::class, 'dynamicStatus']);
        $router->post('/twice/{flag}', [MacroController::class, 'twice']);
        $router->post('/explicit', [MacroController::class, 'explicit']);

        return (new DiscoveryEngine(
            $router,
            autoDiscoveryEnabled: $autoDiscovery,
            scanConfig: ['models' => [], 'resources' => []],
            responseMacros: $macros,
        ))->discoverOpenApi();
    }

    #[Test]
    public function resourceMacroFillsEnvelopeAndErrorStatusComesFromArgument(): void
    {
        $paths = $this->discover($this->macros())['paths'];
        $responses = $paths['/items/{id}']['get']['responses'];

        $this->assertSame(['200', '404'], array_map('strval', array_keys($responses)));
        $success = $responses['200']['content']['application/json']['schema'];
        $this->assertSame('object', $success['type']);
        $this->assertArrayHasKey('status', $success['properties']);
        $this->assertSame('object', $success['properties']['data']['type']);
        $this->assertArrayHasKey('id', $success['properties']['data']['properties']);
        $this->assertSame('Not Found', $responses['404']['description']);
        $error = $responses['404']['content']['application/json']['schema'];
        $this->assertSame(['type' => 'null'], $error['properties']['data']);
    }

    #[Test]
    public function collectionLiteralArrayAndNoDataAreDescribed(): void
    {
        $paths = $this->discover($this->macros())['paths'];

        $list = $paths['/items']['get']['responses']['200']['content']['application/json']['schema'];
        $this->assertSame('array', $list['properties']['data']['type']);
        $this->assertArrayHasKey('id', $list['properties']['data']['items']['properties']);

        $this->assertArrayHasKey('200', $paths['/items']['post']['responses']);
        $this->assertArrayNotHasKey('201', $paths['/items']['post']['responses']);
        $schema = $paths['/items']['post']['responses']['200']['content']['application/json']['schema'];
        $data = $schema['properties']['data'];
        $this->assertSame('array', $data['properties']['items']['type']);
        $this->assertSame('integer', $data['properties']['total']['type']);
        $this->assertSame('string', $data['properties']['name']['type']);
        $this->assertSame('boolean', $data['properties']['flag']['type']);
        $this->assertEquals(new \stdClass(), $data['properties']['dyn']);

        $this->assertArrayNotHasKey('204', $paths['/items/{id}']['delete']['responses']);
        $none = $paths['/items/{id}']['delete']['responses']['200']['content']['application/json']['schema'];
        $this->assertSame(['type' => 'null'], $none['properties']['data']);
    }

    #[Test]
    public function staticFacadeFormIsRecognized(): void
    {
        $paths = $this->discover($this->macros())['paths'];
        $schema = $paths['/items/{id}']['put']['responses']['200']['content']['application/json']['schema'];

        $this->assertSame('boolean', $schema['properties']['data']['properties']['ok']['type']);
    }

    #[Test]
    public function errorOnlyMethodKeepsDefaultSuccessAndNonLiteralStatusIsSkipped(): void
    {
        $paths = $this->discover($this->macros())['paths'];

        $failKeys = array_map('strval', array_keys($paths['/fail']['post']['responses']));
        $dynamicKeys = array_map('strval', array_keys($paths['/dynamic/{status}']['post']['responses']));
        $this->assertEqualsCanonicalizing(['200', '422'], $failKeys);
        $this->assertSame(['200'], $dynamicKeys);
    }

    #[Test]
    public function sameStatusWithDifferentSchemasIsCombinedWithOneOf(): void
    {
        $paths = $this->discover($this->macros())['paths'];
        $schema = $paths['/twice/{flag}']['post']['responses']['200']['content']['application/json']['schema'];

        $this->assertCount(2, $schema['oneOf']);
    }

    #[Test]
    public function explicitResponseAttributesReplaceMacroInference(): void
    {
        $responses = $this->discover($this->macros())['paths']['/explicit']['post']['responses'];

        $this->assertSame(['202'], array_map('strval', array_keys($responses)));
        $this->assertArrayNotHasKey('content', $responses['202']);
    }

    #[Test]
    public function withoutMacroConfigOutputKeepsCrudDefaults(): void
    {
        $paths = $this->discover([])['paths'];

        $this->assertSame(['204'], array_map('strval', array_keys($paths['/items/{id}']['delete']['responses'])));
        $this->assertSame(['200'], array_map('strval', array_keys($paths['/items/{id}']['get']['responses'])));
        $this->assertArrayNotHasKey('content', $paths['/items/{id}']['get']['responses']['200']);
    }

    #[Test]
    public function macroInferenceFollowsAutoDiscoveryMode(): void
    {
        $paths = $this->discover($this->macros(), autoDiscovery: false)['paths'];

        $this->assertSame(['/explicit'], array_keys($paths));
    }

    #[Test]
    public function configIsReadFromApiSpecConfigByDefault(): void
    {
        config(['api-spec.response_macros' => $this->macros()]);

        $paths = $this->discover(null)['paths'];

        $this->assertArrayHasKey('content', $paths['/items/{id}']['get']['responses']['200']);
    }

    /**
     * @return array<string, mixed>
     */
    private function discoverChains(): array
    {
        $router = $this->app->make(Registrar::class);
        foreach (
            ['oneChain', 'longChain', 'chainedTernary', 'delegated', 'delegatedInherited',
                'cyclic', 'notMacro', 'missingHelper'] as $action
        ) {
            $router->get('/chain/' . $action, [ChainController::class, $action]);
        }

        return (new DiscoveryEngine(
            $router,
            autoDiscoveryEnabled: true,
            scanConfig: ['models' => [], 'resources' => []],
            responseMacros: $this->macros(),
        ))->discoverOpenApi()['paths'];
    }

    #[Test]
    public function chainedCallsOnTheMacroResultAreUnwrapped(): void
    {
        $paths = $this->discoverChains();

        $one = $paths['/chain/oneChain']['get']['responses']['200']['content']['application/json']['schema'];
        $this->assertSame('integer', $one['properties']['data']['properties']['a']['type']);
        $long = $paths['/chain/longChain']['get']['responses']['200']['content']['application/json']['schema'];
        $this->assertArrayHasKey('id', $long['properties']['data']['properties']);

        $ternary = $paths['/chain/chainedTernary']['get']['responses'];
        $this->assertSame(['200', '409'], array_map('strval', array_keys($ternary)));
    }

    #[Test]
    public function helperMethodsOfTheControllerAreFollowed(): void
    {
        $paths = $this->discoverChains();

        $deep = $paths['/chain/delegated']['get']['responses']['200']['content']['application/json']['schema'];
        $this->assertSame('string', $deep['properties']['data']['properties']['deep']['type']);
        $inherited = $paths['/chain/delegatedInherited']['get']['responses']['200']['content']['application/json'];
        $this->assertSame('boolean', $inherited['schema']['properties']['data']['properties']['inherited']['type']);
    }

    #[Test]
    public function helperCyclesTerminateAndNonMacroHelpersYieldNothing(): void
    {
        $paths = $this->discoverChains();

        $this->assertEqualsCanonicalizing(
            ['200', '500'],
            array_map('strval', array_keys($paths['/chain/cyclic']['get']['responses'])),
        );
        $this->assertSame(['200'], array_map('strval', array_keys($paths['/chain/notMacro']['get']['responses'])));
        $this->assertArrayNotHasKey('content', $paths['/chain/notMacro']['get']['responses']['200']);
        $this->assertArrayNotHasKey('content', $paths['/chain/missingHelper']['get']['responses']['200']);
    }
}
