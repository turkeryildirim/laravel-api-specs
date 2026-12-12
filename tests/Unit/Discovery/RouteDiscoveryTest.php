<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Unit\Discovery;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollection;
use Illuminate\Routing\Router as ConcreteRouter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Turker\LaravelApiSpecs\Discovery\RouteDiscovery;
use Turker\LaravelApiSpecs\Report\DiscoveryReport;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Controllers\ExcludedController;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Controllers\InvokablePingController;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Controllers\ItemController;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Controllers\NonInvokableClass;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Controllers\PathParameterController;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Requests\StoreItemRequest;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Resources\ItemCollection;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Resources\ItemResource;
use Turker\LaravelApiSpecs\Tests\TestCase;

#[CoversClass(RouteDiscovery::class)]
class RouteDiscoveryTest extends TestCase
{
    #[Test]
    #[DataProvider('restfulRouteProvider')]
    public function itDiscoversRestfulRoutesWithCrudSemanticsAndStripsHead(
        string $httpMethod,
        string $uri,
        string $controllerMethod,
        array $expectedMethods,
        array $expectedSemantics,
        ?string $expectedFormRequest,
        ?string $expectedReturnType,
        string $expectedSummary,
    ): void {
        $router = $this->freshRouter();
        $router->{$httpMethod}($uri, [ItemController::class, $controllerMethod])
            ->where('id', '[0-9]+');

        $report = new DiscoveryReport();
        $discovery = new RouteDiscovery($router, $report, [], true);

        $routes = $discovery->discover();

        $this->assertCount(1, $routes);
        $route = $routes[0];
        $this->assertSame('/' . ltrim($uri, '/'), $route['uri']);
        $this->assertSame($expectedMethods, $route['methods']);
        $this->assertSame(ItemController::class, $route['controller']);
        $this->assertSame($controllerMethod, $route['method']);
        $this->assertSame('Item.' . $controllerMethod, $route['operation_id']);
        $this->assertSame(['Item'], $route['tags']);
        $this->assertSame($expectedSummary, $route['summary']);
        $this->assertFalse($route['deprecated']);
        $this->assertSame($expectedFormRequest, $route['form_request']);
        $this->assertSame($expectedReturnType, $route['return_type']);
        $this->assertSame($expectedSemantics, $route['crud_semantics']);
        $this->assertSame(
            [['type' => 'success', 'category' => 'routes', 'message' => '1 route(s) discovered']],
            $report->getSuccesses(),
        );
    }

    /**
     * @return array<string, array{
     *     httpMethod: string,
     *     uri: string,
     *     controllerMethod: string,
     *     expectedMethods: list<string>,
     *     expectedSemantics: array{success_status: int, is_collection: bool},
     *     expectedFormRequest: class-string|null,
     *     expectedReturnType: class-string|null,
     *     expectedSummary: string
     * }>
     */
    public static function restfulRouteProvider(): array
    {
        return [
            'index' => [
                'httpMethod' => 'get',
                'uri' => 'items',
                'controllerMethod' => 'index',
                'expectedMethods' => ['GET'],
                'expectedSemantics' => ['success_status' => 200, 'is_collection' => true],
                'expectedFormRequest' => null,
                'expectedReturnType' => ItemCollection::class,
                'expectedSummary' => 'List all items',
            ],
            'store' => [
                'httpMethod' => 'post',
                'uri' => 'items',
                'controllerMethod' => 'store',
                'expectedMethods' => ['POST'],
                'expectedSemantics' => ['success_status' => 201, 'is_collection' => false],
                'expectedFormRequest' => StoreItemRequest::class,
                'expectedReturnType' => ItemResource::class,
                'expectedSummary' => 'Create a new item',
            ],
            'show' => [
                'httpMethod' => 'get',
                'uri' => 'items/{id}',
                'controllerMethod' => 'show',
                'expectedMethods' => ['GET'],
                'expectedSemantics' => ['success_status' => 200, 'is_collection' => false],
                'expectedFormRequest' => null,
                'expectedReturnType' => ItemResource::class,
                'expectedSummary' => 'Show a single item',
            ],
            'update' => [
                'httpMethod' => 'put',
                'uri' => 'items/{id}',
                'controllerMethod' => 'update',
                'expectedMethods' => ['PUT'],
                'expectedSemantics' => ['success_status' => 200, 'is_collection' => false],
                'expectedFormRequest' => StoreItemRequest::class,
                'expectedReturnType' => ItemResource::class,
                'expectedSummary' => 'Update an item',
            ],
            'destroy' => [
                'httpMethod' => 'delete',
                'uri' => 'items/{id}',
                'controllerMethod' => 'destroy',
                'expectedMethods' => ['DELETE'],
                'expectedSemantics' => ['success_status' => 204, 'is_collection' => false],
                'expectedFormRequest' => null,
                'expectedReturnType' => JsonResponse::class,
                'expectedSummary' => 'Delete an item',
            ],
        ];
    }

    #[Test]
    public function itExtractsMultilinePhpdocAndTypedParametersWithWheres(): void
    {
        $router = $this->freshRouter();
        $router->get(
            'items/{rate}/{active}/{slug}/{untyped}/{optionalId?}',
            [ItemController::class, 'customAction'],
        )->where('rate', '[0-9.]+');

        $report = new DiscoveryReport();
        $discovery = new RouteDiscovery($router, $report, [], true);

        $routes = $discovery->discover();

        $this->assertCount(1, $routes);
        $route = $routes[0];
        $this->assertSame('Legacy custom action', $route['summary']);
        $this->assertSame("Detailed first line.\nDetailed second line.", $route['description']);
        $this->assertTrue($route['deprecated']);
        $this->assertNull($route['return_type']);
        $this->assertSame(['rate' => '[0-9.]+'], $route['wheres']);
        $this->assertSame([
            [
                'name' => 'rate',
                'in' => 'path',
                'required' => true,
                'schema' => ['type' => 'number', 'pattern' => '[0-9.]+'],
            ],
            [
                'name' => 'active',
                'in' => 'path',
                'required' => true,
                'schema' => ['type' => 'boolean'],
            ],
            [
                'name' => 'slug',
                'in' => 'path',
                'required' => true,
                'schema' => ['type' => 'string'],
            ],
            [
                'name' => 'untyped',
                'in' => 'path',
                'required' => true,
                'schema' => ['type' => 'string'],
            ],
            [
                'name' => 'optionalId',
                'in' => 'path',
                'required' => true,
                'schema' => ['type' => 'integer'],
            ],
        ], $route['parameters']);
    }

    #[Test]
    public function itMarksParameterOptionalWhenRouteParameterNameEndsWithQuestionMark(): void
    {
        $router = $this->freshRouter();
        $optionalRoute = new class (
            'GET',
            'items/{optionalId?}',
            [ItemController::class, 'customAction'],
        ) extends Route {
            /**
             * @return list<string>
             */
            public function parameterNames(): array
            {
                return ['optionalId?'];
            }
        };
        $optionalRoute->setRouter($router);
        $router->getRoutes()->add($optionalRoute);

        $report = new DiscoveryReport();
        $discovery = new RouteDiscovery($router, $report, [], true);

        $routes = $discovery->discover();

        $this->assertCount(1, $routes);
        $this->assertSame([
            [
                'name' => 'optionalId',
                'in' => 'path',
                'required' => false,
                'schema' => ['type' => 'integer'],
            ],
        ], $routes[0]['parameters']);
    }

    #[Test]
    public function itAppliesOperationAttributeOverridesNamedRoutesMiddlewareAndDomain(): void
    {
        $router = $this->freshRouter();
        $router->get('items/attributed', [ItemController::class, 'attributedMethod'])
            ->name('items.ignoredName')
            ->middleware(['auth:sanctum', 'throttle:60,1'])
            ->domain('api.example.com');
        $router->get('items/named', [ItemController::class, 'docOnlyMethod'])
            ->name('items.namedDoc');

        $report = new DiscoveryReport();
        $discovery = new RouteDiscovery($router, $report, [], true);

        $routes = $discovery->discover();

        $this->assertCount(2, $routes);
        $attributed = $routes[0];
        $this->assertSame('items.customOperation', $attributed['operation_id']);
        $this->assertSame(['CustomItems', 'Catalog'], $attributed['tags']);
        $this->assertTrue($attributed['deprecated']);
        $this->assertSame(ItemCollection::class, $attributed['return_type']);
        $this->assertSame(['auth:sanctum', 'throttle:60,1'], $attributed['middleware']);
        $this->assertSame('api.example.com', $attributed['domain']);
        $this->assertSame('items.namedDoc', $routes[1]['operation_id']);
    }

    #[Test]
    public function itDiscoversInvokableControllersBothNormalizedAndUnnormalized(): void
    {
        $router = $this->freshRouter();
        $router->get('ping', InvokablePingController::class);

        $rawRoute = $router->get('raw-ping', static fn (): string => 'ok');
        $rawRoute->setAction(['uses' => InvokablePingController::class]);

        $report = new DiscoveryReport();
        $discovery = new RouteDiscovery($router, $report, [], true);

        $routes = $discovery->discover();

        $this->assertCount(2, $routes);
        $this->assertSame('__invoke', $routes[0]['method']);
        $this->assertSame('InvokablePing.invoke', $routes[0]['operation_id']);
        $this->assertSame('Health ping endpoint', $routes[0]['summary']);
        $this->assertSame('__invoke', $routes[1]['method']);
        $this->assertSame('InvokablePing.invoke', $routes[1]['operation_id']);
    }

    #[Test]
    public function itHandlesEmptyPhpdocMissingReturnTypeAndUnmatchedRouteParameter(): void
    {
        $router = $this->freshRouter();
        $router->get('items/{ghostParam}', [ItemController::class, 'emptyDocMethod']);

        $report = new DiscoveryReport();
        $discovery = new RouteDiscovery($router, $report, [], true);

        $routes = $discovery->discover();

        $this->assertCount(1, $routes);
        $this->assertNull($routes[0]['summary']);
        $this->assertNull($routes[0]['description']);
        $this->assertFalse($routes[0]['deprecated']);
        $this->assertNull($routes[0]['return_type']);
        $this->assertSame([
            [
                'name' => 'ghostParam',
                'in' => 'path',
                'required' => true,
                'schema' => ['type' => 'string'],
            ],
        ], $routes[0]['parameters']);
    }

    #[Test]
    public function itKeepsOnlyDocumentedOrAttributedRoutesWhenAutoDiscoveryIsDisabled(): void
    {
        $router = $this->freshRouter();
        $router->get('items/plain', [ItemController::class, 'plainUndocumentedMethod']);
        $router->get('items/doc', [ItemController::class, 'docOnlyMethod']);
        $router->get('items/query', [ItemController::class, 'queryParamOnlyMethod']);
        $router->get('items/response', [ItemController::class, 'responseOnlyMethod']);
        $router->post('items/store', [ItemController::class, 'store'])->middleware('auth:sanctum');
        $router->get('items/attributed', [ItemController::class, 'attributedMethod']);

        config()->set('api-spec.auto_discovery', false);
        $report = new DiscoveryReport();
        $discovery = new RouteDiscovery($router, $report);

        $routes = $discovery->discover();

        $this->assertCount(5, $routes);
        $methods = array_column($routes, 'method');
        $this->assertSame(
            ['docOnlyMethod', 'queryParamOnlyMethod', 'responseOnlyMethod', 'store', 'attributedMethod'],
            $methods,
        );

        $storeRoute = $routes[3];
        $this->assertNull($storeRoute['operation_id']);
        $this->assertSame([], $storeRoute['tags']);
        $this->assertNull($storeRoute['form_request']);
        $this->assertNull($storeRoute['return_type']);
        $this->assertSame([], $storeRoute['middleware']);
    }

    #[Test]
    public function itSkipsFallbackAndBlocklistedRoutes(): void
    {
        $router = $this->freshRouter();
        $router->fallback([ItemController::class, 'index']);
        $router->get('_debugbar/open', [ItemController::class, 'index']);
        $router->get('items', [ItemController::class, 'index']);

        config()->set('api-spec.route_blocklist', ['_debug*', '', 123]);
        $report = new DiscoveryReport();
        $discovery = new RouteDiscovery($router, $report);

        $routes = $discovery->discover();

        $this->assertCount(1, $routes);
        $this->assertSame('/items', $routes[0]['uri']);
        $this->assertSame([
            [
                'type' => 'warning',
                'category' => 'routes',
                'message' => 'Skipping blocklisted route: _debugbar/open',
            ],
        ], $report->getWarnings());
    }

    #[Test]
    public function itSkipsClosureAndNonInvokableRoutesWithWarnings(): void
    {
        $router = $this->freshRouter();
        $router->get('closure-route', static fn (): string => 'ok');

        $invalidRoute = $router->get('invalid-class', static fn (): string => 'ok');
        $invalidRoute->setAction(['uses' => NonInvokableClass::class]);

        $report = new DiscoveryReport();
        $discovery = new RouteDiscovery($router, $report, [], true);

        $routes = $discovery->discover();

        $this->assertSame([], $routes);
        $this->assertSame([
            [
                'type' => 'warning',
                'category' => 'routes',
                'message' => 'Skipping closure/invalid route: closure-route',
            ],
            [
                'type' => 'warning',
                'category' => 'routes',
                'message' => 'Skipping closure/invalid route: invalid-class',
            ],
        ], $report->getWarnings());
    }

    #[Test]
    public function itSkipsNonExistentControllersAndMissingMethodsGracefully(): void
    {
        $router = $this->freshRouter();
        $router->get('missing-class', ['uses' => 'Turker\\Missing\\NoSuchController@index']);
        $router->get('missing-method', [ItemController::class, 'nonExistentMethod']);

        $missingInvokable = $router->get('missing-invokable', static fn (): string => 'ok');
        $missingInvokable->setAction(['uses' => 'Turker\\Missing\\NoSuchInvokable']);

        $report = new DiscoveryReport();
        $discovery = new RouteDiscovery($router, $report, [], true);

        $routes = $discovery->discover();

        $this->assertSame([], $routes);
        $this->assertSame([
            [
                'type' => 'warning',
                'category' => 'routes',
                'message' => 'Skipping closure/invalid route: missing-invokable',
            ],
        ], $report->getWarnings());
    }

    #[Test]
    public function itSkipsRoutesWithExcludeRouteAttributeOnMethodOrControllerClass(): void
    {
        $router = $this->freshRouter();
        $router->get('excluded-class', [ExcludedController::class, 'index']);
        $router->get('excluded-method', [ItemController::class, 'excludedMethod']);
        $router->get('included', [ItemController::class, 'index']);

        $report = new DiscoveryReport();
        $discovery = new RouteDiscovery($router, $report, [], true);

        $routes = $discovery->discover();

        $this->assertCount(1, $routes);
        $this->assertSame('/included', $routes[0]['uri']);
        $this->assertFalse($report->hasIssues());
    }

    #[Test]
    public function itUsesPhpdocParamTextAsPathParameterDescription(): void
    {
        $router = $this->freshRouter();
        $router->get('items/{id}/{slug}', [PathParameterController::class, 'docDescribed']);

        $routes = (new RouteDiscovery($router, new DiscoveryReport(), [], true))->discover();

        $this->assertSame([
            [
                'name' => 'id',
                'in' => 'path',
                'required' => true,
                'schema' => ['type' => 'integer'],
                'description' => 'The item identifier',
            ],
            [
                'name' => 'slug',
                'in' => 'path',
                'required' => true,
                'schema' => ['type' => 'string'],
            ],
        ], $routes[0]['parameters']);
    }

    #[Test]
    public function itPrefersPathParameterAttributeDescriptionOverPhpdoc(): void
    {
        $router = $this->freshRouter();
        $router->get('items/{id}', [PathParameterController::class, 'attributeBeatsDoc']);

        $routes = (new RouteDiscovery($router, new DiscoveryReport(), [], true))->discover();

        $this->assertSame('Attribute text', $routes[0]['parameters'][0]['description']);
        $this->assertSame(['type' => 'integer'], $routes[0]['parameters'][0]['schema']);
    }

    #[Test]
    public function itAppliesAttributeSchemaOverridesAndWarnsOnUnknownAndDuplicateNames(): void
    {
        $router = $this->freshRouter();
        $router->get('items/{id}', [PathParameterController::class, 'attributeOnly']);
        $report = new DiscoveryReport();

        $routes = (new RouteDiscovery($router, $report, [], true))->discover();

        $this->assertSame([
            'name' => 'id',
            'in' => 'path',
            'required' => true,
            'schema' => ['type' => 'string', 'format' => 'uuid', 'example' => 'abc'],
            'description' => 'Item ID',
        ], $routes[0]['parameters'][0]);

        $warnings = implode("\n", array_column($report->getWarnings(), 'message'));
        $this->assertStringContainsString('"missing" matches no URI placeholder', $warnings);
        $this->assertStringContainsString('Duplicate #[PathParameter] "id"', $warnings);
    }

    #[Test]
    public function itOmitsPathParameterDescriptionWhenParamTextIsEmpty(): void
    {
        $router = $this->freshRouter();
        $router->get('items/{id}', [PathParameterController::class, 'emptyDoc']);

        $routes = (new RouteDiscovery($router, new DiscoveryReport(), [], true))->discover();

        $this->assertArrayNotHasKey('description', $routes[0]['parameters'][0]);
    }

    #[Test]
    public function itIncludesRoutesWithPathParameterAttributeInExplicitMode(): void
    {
        $router = $this->freshRouter();
        $router->get('items/{id}', [PathParameterController::class, 'attributedOnly']);

        $routes = (new RouteDiscovery($router, new DiscoveryReport(), [], false))->discover();

        $this->assertCount(1, $routes);
    }

    #[Test]
    public function itReadsParamDescriptionsFromSingleLineDocblocks(): void
    {
        $router = $this->freshRouter();
        $router->get('items/{id}', [PathParameterController::class, 'inlineParam']);

        $routes = (new RouteDiscovery($router, new DiscoveryReport(), [], true))->discover();

        $this->assertSame('Inline text', $routes[0]['parameters'][0]['description']);
    }

    #[Test]
    public function itReadsParamDescriptionsFromCrlfDocblocks(): void
    {
        $discovery = new RouteDiscovery($this->freshRouter(), new DiscoveryReport(), [], true);
        $method = new \ReflectionMethod($discovery, 'extractParamDescriptions');

        $result = $method->invoke($discovery, "/**\r\n * @param int \$id win\r\n */");

        $this->assertSame(['id' => 'win'], $result);
    }

    #[Test]
    public function itDoesNotRepeatOrMisreportPathParameterWarningsForMethodsOnSeveralRoutes(): void
    {
        $router = $this->freshRouter();
        $router->get('a/{id}', [PathParameterController::class, 'sharedAcrossRoutes']);
        $router->get('b/{other}', [PathParameterController::class, 'sharedAcrossRoutes']);
        $router->get('c/{id}/{other}', [PathParameterController::class, 'sharedAcrossRoutes']);
        $report = new DiscoveryReport();

        (new RouteDiscovery($router, $report, [], true))->discover();

        $messages = array_column($report->getWarnings(), 'message');
        $this->assertCount(1, array_filter($messages, static fn (string $m): bool => str_contains($m, 'Duplicate')));
        $unknown = array_values(array_filter($messages, static fn (string $m): bool => str_contains($m, 'matches no')));
        $this->assertCount(1, $unknown);
        $this->assertStringContainsString('b/{other}', $unknown[0]);
    }

    #[Test]
    #[DataProvider('summaryPeriodProvider')]
    public function itStripsOnlyASingleTrailingPeriodFromSummaries(string $method, string $expected): void
    {
        $router = $this->freshRouter();
        $router->get('x', [PathParameterController::class, $method]);

        $routes = (new RouteDiscovery($router, new DiscoveryReport(), [], true))->discover();

        $this->assertSame($expected, $routes[0]['summary']);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function summaryPeriodProvider(): array
    {
        return [
            'single period' => ['emptyDoc', 'Summary ends here'],
            'ellipsis kept' => ['ellipsis', 'Wait for it...'],
            'no period' => ['noPeriod', 'No period here'],
            'inline docblock' => ['inlineSummary', 'Inline summary'],
        ];
    }

    private function freshRouter(): ConcreteRouter
    {
        /** @var ConcreteRouter $router */
        $router = $this->app->make(ConcreteRouter::class);
        $router->setRoutes(new RouteCollection());

        return $router;
    }
}
