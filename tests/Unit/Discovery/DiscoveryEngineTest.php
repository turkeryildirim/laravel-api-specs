<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Unit\Discovery;

use Illuminate\Contracts\Routing\Registrar;
use Illuminate\Routing\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use stdClass;
use Turker\LaravelApiSpecs\AST\ResourceParser;
use Turker\LaravelApiSpecs\Discovery\ClassFileScanner;
use Turker\LaravelApiSpecs\Discovery\DiscoveryEngine;
use Turker\LaravelApiSpecs\Discovery\EventDiscovery;
use Turker\LaravelApiSpecs\Discovery\FormRequestDiscovery;
use Turker\LaravelApiSpecs\Discovery\MiddlewareDiscovery;
use Turker\LaravelApiSpecs\Discovery\ModelDiscovery;
use Turker\LaravelApiSpecs\Discovery\RouteDiscovery;
use Turker\LaravelApiSpecs\Report\DiscoveryReport;
use Turker\LaravelApiSpecs\Tests\Fixtures\Engine\ItemCollection;
use Turker\LaravelApiSpecs\Tests\Fixtures\Engine\ItemController;
use Turker\LaravelApiSpecs\Tests\Fixtures\Engine\ItemResource;
use Turker\LaravelApiSpecs\Tests\Fixtures\Engine\NoRulesFormRequest;
use Turker\LaravelApiSpecs\Tests\Fixtures\Engine\StoreItemRequest;
use Turker\LaravelApiSpecs\Tests\TestCase;

#[CoversClass(DiscoveryEngine::class)]
final class DiscoveryEngineTest extends TestCase
{
    #[Test]
    public function itMergesConfiguredComponentsAndReportsConflictsAndInvalidReferences(): void
    {
        config(['api-spec.openapi.components' => [
            'schemas' => [
                'ItemResource' => ['type' => 'string'],
                'Node' => ['type' => 'object', 'properties' => [
                    'next' => ['$ref' => '#/components/schemas/Node'],
                    'missing' => ['$ref' => '#/components/schemas/Missing'],
                ]],
                'bad/name' => ['type' => 'string'],
            ],
            'securitySchemes' => ['customKey' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-Key']],
        ]]);
        $router = $this->app->make(Registrar::class);
        $router->get('/item/{id}', [ItemController::class, 'show']);
        $report = new DiscoveryReport();
        $engine = new DiscoveryEngine(
            $router,
            autoDiscoveryEnabled: true,
            scanConfig: ['models' => [], 'resources' => []],
            report: $report,
        );

        $result = $engine->discoverOpenApi();

        $this->assertSame(['type' => 'string'], $result['components']['schemas']['ItemResource']);
        $this->assertArrayHasKey('Node', $result['components']['schemas']);
        $this->assertArrayNotHasKey('bad/name', $result['components']['schemas']);
        $this->assertArrayHasKey('customKey', $result['components']['securitySchemes']);
        $componentWarnings = array_filter(
            $report->getWarnings(),
            static fn (array $warning): bool => $warning['category'] === 'components',
        );
        $this->assertEqualsCanonicalizing([
            'Configured component overrides schemas/ItemResource',
            'Invalid component name: bad/name',
            'Unresolved component reference: #/components/schemas/Missing',
        ], array_column($componentWarnings, 'message'));
    }

    #[Test]
    public function itDiscoversOpenApiFromRealRoutesModelsResourcesAndMiddleware(): void
    {
        /** @var Router $router */
        $router = $this->app->make(Registrar::class);
        $router->get('/api/items', [ItemController::class, 'index'])
            ->name('items.index')
            ->middleware('auth:sanctum');
        $router->get('/api/items/{id}', [ItemController::class, 'show'])->name('items.show');
        $router->post('/api/items', [ItemController::class, 'store'])->name('items.store');
        $router->match(['PUT', 'PATCH'], '/api/items/{id}', [ItemController::class, 'update'])
            ->name('items.update');
        $router->delete('/api/items/{id}', [ItemController::class, 'destroy'])->name('items.destroy');
        $router->delete('/api/items/{id}/soft', [ItemController::class, 'destroyWithResponse'])
            ->name('items.softDelete');
        $router->post('/api/items/explicit-resource', [ItemController::class, 'explicitResource'])
            ->name('items.explicitResource');
        $router->get('/api/items/explicit-override', [ItemController::class, 'explicitOverride'])
            ->name('items.explicitOverride');
        $router->post('/api/items/plain', [ItemController::class, 'plainPost'])->name('items.plain');
        $router->get('/api/items/wrapped', [ItemController::class, 'wrappedResource'])->name('items.wrapped');
        $router->get('/api/items/unparseable', [ItemController::class, 'unparseableResource'])
            ->name('items.unparseable');
        $router->get('/api/items/unparseable-collection', [ItemController::class, 'unparseableCollection'])
            ->name('items.unparseableCollection');
        $router->post('/api/items/no-rules', [ItemController::class, 'storeNoRules'])->name('items.noRules');

        $fixturesPath = dirname(__DIR__, 2) . '/Fixtures/Engine';
        $engine = new DiscoveryEngine(
            router: $router,
            autoDiscoveryEnabled: true,
            scanConfig: [
                'models' => [$fixturesPath . '/Models'],
                'resources' => [$fixturesPath . '/Resources'],
            ],
        );

        $result = $engine->discoverOpenApi();
        $paths = $result['paths'];
        $components = $result['components'];

        $indexOp = $paths['/api/items']['get'];
        $this->assertSame('items.index', $indexOp['operationId']);
        $this->assertSame('List items', $indexOp['summary']);
        $this->assertSame('Paginated list of items.', $indexOp['description']);
        $this->assertSame([['sanctum' => []]], $indexOp['security']);
        $this->assertCount(2, $indexOp['parameters']);
        $this->assertSame('page', $indexOp['parameters'][0]['name']);
        $this->assertSame('query', $indexOp['parameters'][0]['in']);
        $this->assertSame(['type' => 'integer', 'minimum' => 1], $indexOp['parameters'][0]['schema']);
        $this->assertSame(
            'array',
            $indexOp['responses']['200']['content']['application/json']['schema']['properties']['data']['type'],
        );

        $showOp = $paths['/api/items/{id}']['get'];
        $this->assertSame('items.detail', $showOp['operationId']);
        $this->assertSame(['Catalog'], $showOp['tags']);
        $this->assertTrue($showOp['deprecated']);
        $this->assertSame(
            ['id' => ['type' => 'integer'], 'name' => ['type' => 'string']],
            $showOp['responses']['200']['content']['application/json']['schema']['properties'],
        );

        $storeOp = $paths['/api/items']['post'];
        $this->assertSame(
            ['name', 'price'],
            array_keys($storeOp['requestBody']['content']['application/json']['schema']['properties']),
        );
        $this->assertArrayHasKey('201', $storeOp['responses']);

        $this->assertSame('items.update.put', $paths['/api/items/{id}']['put']['operationId']);
        $this->assertSame('items.update.patch', $paths['/api/items/{id}']['patch']['operationId']);

        $this->assertSame(
            ['204' => ['description' => 'No content']],
            $paths['/api/items/{id}']['delete']['responses'],
        );
        $this->assertSame(
            [
                '200' => [
                    'description' => 'Soft deleted',
                    'content' => [
                        'application/json' => [
                            'schema' => ['$ref' => '#/components/schemas/DeleteResult'],
                        ],
                    ],
                ],
            ],
            $paths['/api/items/{id}/soft']['delete']['responses'],
        );

        $explicitResOp = $paths['/api/items/explicit-resource']['post'];
        $this->assertSame('Created via attribute', $explicitResOp['responses']['201']['description']);
        $this->assertSame(
            ['id' => ['type' => 'integer'], 'name' => ['type' => 'string']],
            $explicitResOp['responses']['201']['content']['application/json']['schema']['properties'],
        );
        $this->assertSame('Success', $explicitResOp['responses']['422']['description']);

        $overrideOp = $paths['/api/items/explicit-override']['get'];
        $this->assertSame(
            ['type' => 'object', 'properties' => ['ok' => ['type' => 'boolean']]],
            $overrideOp['responses']['200']['content']['application/json']['schema'],
        );

        $wrappedOp = $paths['/api/items/wrapped']['get'];
        $this->assertSame(
            'object',
            $wrappedOp['responses']['200']['content']['application/json']['schema']['type'],
        );
        $this->assertInstanceOf(
            stdClass::class,
            $wrappedOp['responses']['200']['content']['application/json']['schema']['properties']['item'],
        );

        $this->assertInstanceOf(
            stdClass::class,
            $paths['/api/items/unparseable']['get']['responses']['200']['content']['application/json']['schema'],
        );
        $this->assertInstanceOf(
            stdClass::class,
            $paths['/api/items/unparseable-collection']['get']['responses']['200']
                ['content']['application/json']['schema']['properties']['data']['items'],
        );
        $this->assertArrayNotHasKey('requestBody', $paths['/api/items/no-rules']['post']);

        $this->assertArrayHasKey('EngineProduct', $components['schemas']);
        $this->assertArrayHasKey('ScannedTagResource', $components['schemas']);
        $this->assertArrayHasKey('ItemResource', $components['schemas']);
        $this->assertArrayNotHasKey('ItemCollection', $components['schemas']);
        $this->assertArrayHasKey('sanctum', $components['securitySchemes']);

        $warnings = $engine->getReport()->getWarnings();
        $warningMessages = array_column($warnings, 'message');
        $this->assertContains(
            'No FormRequest for POST /api/items/plain (' . ItemController::class . '::plainPost)',
            $warningMessages,
        );
        $this->assertContains(
            'No JsonResource return type for POST /api/items/plain (' . ItemController::class . '::plainPost)',
            $warningMessages,
        );
        $this->assertContains(
            'No FormRequest for POST /api/items/explicit-resource ('
            . ItemController::class . '::explicitResource)',
            $warningMessages,
        );
    }

    #[Test]
    public function itDisambiguatesDuplicateOperationIdsAndOmitsEmptyIds(): void
    {
        $router = $this->createStub(Registrar::class);
        $report = new DiscoveryReport();

        $routeDiscovery = $this->createStub(RouteDiscovery::class);
        $routeDiscovery->method('discover')->willReturn([
            [
                'uri' => '/api/a',
                'methods' => ['GET', '', 123],
                'controller' => 'MissingController',
                'method' => 'missing',
                'operation_id' => 'shared.op',
                'tags' => [],
                'parameters' => [],
                'middleware' => [],
                'crud_semantics' => ['success_status' => 200, 'is_collection' => false],
            ],
            [
                'uri' => '/api/b',
                'methods' => ['GET'],
                'controller' => 'MissingController',
                'method' => 'missing',
                'operation_id' => 'shared.op',
                'tags' => [],
                'parameters' => [],
                'middleware' => [],
                'crud_semantics' => ['success_status' => 200, 'is_collection' => false],
            ],
            [
                'uri' => '/api/c',
                'methods' => ['GET'],
                'controller' => 'MissingController',
                'method' => 'missing',
                'operation_id' => 'shared.op',
                'tags' => [],
                'parameters' => [],
                'middleware' => [],
                'crud_semantics' => ['success_status' => 200, 'is_collection' => false],
            ],
            [
                'uri' => '/api/d',
                'methods' => ['GET'],
                'controller' => 'MissingController',
                'method' => 'missing',
                'operation_id' => 'shared.op',
                'tags' => [],
                'parameters' => [],
                'middleware' => [],
                'crud_semantics' => ['success_status' => 200, 'is_collection' => false],
            ],
            [
                'uri' => '/api/e',
                'methods' => ['GET'],
                'controller' => 'MissingController',
                'method' => 'missing',
                'operation_id' => '',
                'tags' => [],
                'parameters' => [],
                'middleware' => [],
                'crud_semantics' => ['success_status' => 200, 'is_collection' => false],
            ],
            [
                'uri' => '/api/f',
                'methods' => ['GET'],
                'controller' => 'MissingController',
                'method' => 'missing',
                'tags' => [],
                'parameters' => [],
                'middleware' => [],
                'crud_semantics' => ['success_status' => 200, 'is_collection' => false],
            ],
        ]);

        $engine = new DiscoveryEngine(
            router: $router,
            autoDiscoveryEnabled: true,
            scanConfig: ['models' => [], 'resources' => []],
            report: $report,
            routeDiscovery: $routeDiscovery,
        );

        $result = $engine->discoverOpenApi();

        $this->assertSame('shared.op.get', $result['paths']['/api/a']['get']['operationId']);
        $this->assertSame('shared.op', $result['paths']['/api/b']['get']['operationId']);
        $this->assertSame('shared.op.2', $result['paths']['/api/c']['get']['operationId']);
        $this->assertSame('shared.op.3', $result['paths']['/api/d']['get']['operationId']);
        $this->assertArrayNotHasKey('operationId', $result['paths']['/api/e']['get']);
        $this->assertArrayNotHasKey('operationId', $result['paths']['/api/f']['get']);
        $this->assertSame([], $result['components']);
    }

    #[Test]
    public function itSkipsAutoDiscoveryWhenDisabledButKeepsExplicitResponseResources(): void
    {
        $router = $this->createStub(Registrar::class);
        $report = new DiscoveryReport();

        $routeDiscovery = $this->createStub(RouteDiscovery::class);
        $routeDiscovery->method('discover')->willReturn([
            [
                'uri' => '/api/items',
                'methods' => ['POST'],
                'controller' => ItemController::class,
                'method' => 'explicitResource',
                'operation_id' => 'items.explicitResource',
                'tags' => ['Items'],
                'parameters' => [],
                'form_request' => StoreItemRequest::class,
                'return_type' => null,
                'middleware' => ['auth:sanctum'],
                'crud_semantics' => ['success_status' => 201, 'is_collection' => false],
            ],
            [
                'uri' => '/api/plain',
                'methods' => ['POST'],
                'controller' => ItemController::class,
                'method' => 'plainPost',
                'operation_id' => 'items.plain',
                'tags' => ['Items'],
                'parameters' => [],
                'form_request' => null,
                'return_type' => null,
                'middleware' => ['auth:sanctum'],
                'crud_semantics' => ['success_status' => 200, 'is_collection' => false],
            ],
        ]);

        $formRequestDiscovery = $this->createMock(FormRequestDiscovery::class);
        $formRequestDiscovery->expects($this->never())->method('discover');

        $modelDiscovery = $this->createMock(ModelDiscovery::class);
        $modelDiscovery->expects($this->never())->method('discoverAll');

        $middlewareDiscovery = $this->createMock(MiddlewareDiscovery::class);
        $middlewareDiscovery->expects($this->never())->method('discoverSecurity');
        $middlewareDiscovery->method('getSecuritySchemes')->willReturn([]);

        $scanner = $this->createMock(ClassFileScanner::class);
        $scanner->expects($this->never())->method('phpFiles');

        $engine = new DiscoveryEngine(
            router: $router,
            autoDiscoveryEnabled: false,
            scanConfig: ['models' => ['/some/models'], 'resources' => ['/some/resources']],
            report: $report,
            routeDiscovery: $routeDiscovery,
            formRequestDiscovery: $formRequestDiscovery,
            modelDiscovery: $modelDiscovery,
            middlewareDiscovery: $middlewareDiscovery,
            scanner: $scanner,
        );

        $result = $engine->discoverOpenApi();

        $explicitOp = $result['paths']['/api/items']['post'];
        $this->assertArrayNotHasKey('requestBody', $explicitOp);
        $this->assertArrayNotHasKey('security', $explicitOp);
        $this->assertArrayHasKey('ItemResource', $result['components']['schemas']);
        $this->assertCount(1, $result['components']['schemas']);
        $this->assertSame([], $report->getWarnings());
    }

    #[Test]
    public function itRegistersResourceSchemasOnlyOnceAndIgnoresNonExistentOrCollectionClasses(): void
    {
        $router = $this->createStub(Registrar::class);
        $report = new DiscoveryReport();

        $routeDiscovery = $this->createStub(RouteDiscovery::class);
        $routeDiscovery->method('discover')->willReturn([
            [
                'uri' => '/api/items',
                'methods' => ['GET'],
                'controller' => ItemController::class,
                'method' => 'index',
                'operation_id' => 'items.index',
                'tags' => [],
                'parameters' => [],
                'return_type' => ItemCollection::class,
                'middleware' => [],
                'crud_semantics' => ['success_status' => 200, 'is_collection' => true],
            ],
            [
                'uri' => '/api/items/1',
                'methods' => ['GET'],
                'controller' => ItemController::class,
                'method' => 'show',
                'operation_id' => 'items.show.first',
                'tags' => [],
                'parameters' => [],
                'return_type' => ItemResource::class,
                'middleware' => [],
                'crud_semantics' => ['success_status' => 200, 'is_collection' => false],
            ],
            [
                'uri' => '/api/items/2',
                'methods' => ['GET'],
                'controller' => ItemController::class,
                'method' => 'show',
                'operation_id' => 'items.show.second',
                'tags' => [],
                'parameters' => [],
                'return_type' => ItemResource::class,
                'middleware' => [],
                'crud_semantics' => ['success_status' => 200, 'is_collection' => false],
            ],
            [
                'uri' => '/api/missing-resource',
                'methods' => ['GET'],
                'controller' => 'NonExistentClass',
                'method' => 'run',
                'operation_id' => 'missing',
                'tags' => [],
                'parameters' => [],
                'return_type' => 'App\\Http\\Resources\\MissingResource',
                'middleware' => [],
                'crud_semantics' => ['success_status' => 200, 'is_collection' => false],
            ],
        ]);

        $resourceParser = $this->createMock(ResourceParser::class);
        $resourceParser->expects($this->exactly(4))
            ->method('parse')
            ->willReturnCallback(static fn (string $class): ?array => match ($class) {
                ItemResource::class => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]],
                ItemCollection::class => ['type' => 'object', 'properties' => ['data' => ['type' => 'array']]],
                default => null,
            });

        $engine = new DiscoveryEngine(
            router: $router,
            autoDiscoveryEnabled: true,
            scanConfig: ['models' => [], 'resources' => []],
            report: $report,
            routeDiscovery: $routeDiscovery,
            resourceParser: $resourceParser,
        );

        $result = $engine->discoverOpenApi();

        $this->assertSame(
            ['ItemResource' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]]],
            $result['components']['schemas'],
        );
        $this->assertSame($report, $engine->getReport());
    }

    #[Test]
    public function itDiscoversAsyncApiFromRealEventsAndObservers(): void
    {
        $router = $this->createStub(Registrar::class);
        $fixturesPath = dirname(__DIR__, 2) . '/Fixtures/Engine';

        $engine = new DiscoveryEngine(
            router: $router,
            autoDiscoveryEnabled: true,
            scanConfig: [
                'events' => [$fixturesPath . '/Events'],
                'observers' => [$fixturesPath . '/Observers'],
            ],
        );

        $result = $engine->discoverAsyncApi();

        $this->assertArrayHasKey('ordersPlaced', $result['channels']);
        $this->assertArrayHasKey('notificationEvent', $result['channels']);
        $this->assertArrayHasKey('EngineProduct.created', $result['channels']);

        $this->assertSame('send', $result['operations']['onOrdersPlaced']['action']);
        $this->assertSame('#/channels/ordersPlaced', $result['operations']['onOrdersPlaced']['channel']['$ref']);
        $this->assertSame(
            'Order placed event',
            $result['operations']['onOrdersPlaced']['summary'],
        );

        $this->assertArrayHasKey('onNotificationEventNotificationEvent', $result['operations']);
        $this->assertArrayHasKey('onNotificationEventNotificationEventMessage', $result['operations']);
        $this->assertSame('send', $result['operations']['onNotificationEventNotificationEvent']['action']);
        $this->assertSame(
            'receive',
            $result['operations']['onEngineProduct.created']['action'],
        );
    }

    #[Test]
    public function itPropagatesActionsAndDisambiguatesAsyncOperationKeysForMultiMessageChannels(): void
    {
        $router = $this->createStub(Registrar::class);
        $eventDiscovery = $this->createStub(EventDiscovery::class);
        $eventDiscovery->method('discover')->willReturn([
            'orders' => [
                'address' => 'orders.events',
                'action' => 'send',
                'messages' => [
                    'created' => ['summary' => 'Order created'],
                    'cancelled' => ['summary' => 'Order cancelled'],
                ],
            ],
            'ordersCreated' => [
                'address' => 'orders.created',
                'action' => 123,
                'messages' => [
                    'msg' => ['summary' => 'Duplicate key collision'],
                ],
            ],
            'ordersCreatedDuplicate' => [
                'address' => 'orders.dup',
                'action' => 'receive',
                'messages' => [
                    'msg' => [],
                ],
            ],
            'OrdersCreated' => [
                'address' => 'orders.third',
                'action' => 'send',
                'messages' => [
                    'msg' => ['summary' => 'Third colliding key'],
                ],
            ],
        ]);

        $engine = new DiscoveryEngine(
            router: $router,
            autoDiscoveryEnabled: true,
            scanConfig: ['events' => ['/tmp/none'], 'observers' => 'invalid-not-array'],
            eventDiscovery: $eventDiscovery,
        );

        $result = $engine->discoverAsyncApi();

        $this->assertSame('send', $result['operations']['onOrdersCreated']['action']);
        $this->assertSame('send', $result['operations']['onOrdersCancelled']['action']);
        $this->assertSame(
            [['$ref' => '#/channels/orders/messages/created']],
            $result['operations']['onOrdersCreated']['messages'],
        );
        $this->assertSame(
            [['$ref' => '#/channels/orders/messages/cancelled']],
            $result['operations']['onOrdersCancelled']['messages'],
        );
        $this->assertSame('receive', $result['operations']['onOrdersCreated2']['action']);
        $this->assertNull($result['operations']['onOrdersCreatedDuplicate']['summary']);
        $this->assertSame('Third colliding key', $result['operations']['onOrdersCreated3']['summary']);
    }

    #[Test]
    public function itResolvesAutoDiscoveryAndScanConfigFromLaravelConfigWhenOmitted(): void
    {
        $fixturesPath = dirname(__DIR__, 2) . '/Fixtures/Engine';
        config([
            'api-spec.auto_discovery' => false,
            'api-spec.scan' => [
                'events' => [$fixturesPath . '/Events'],
                'observers' => [$fixturesPath . '/Observers'],
                'models' => [],
                'resources' => [],
                0 => 'ignored-numeric-key',
            ],
        ]);

        $router = $this->createStub(Registrar::class);
        $engine = new DiscoveryEngine(router: $router);

        $async = $engine->discoverAsyncApi();

        $this->assertArrayHasKey('ordersPlaced', $async['channels']);
        $this->assertArrayNotHasKey('EngineProduct.created', $async['channels']);
    }

    #[Test]
    public function itHandlesNonArrayScanConfigAndNullParseForNonExistentResource(): void
    {
        config([
            'api-spec.auto_discovery' => true,
            'api-spec.scan' => 'not-an-array',
        ]);

        $router = $this->createStub(Registrar::class);
        $routeDiscovery = $this->createStub(RouteDiscovery::class);
        $routeDiscovery->method('discover')->willReturn([
            [
                'uri' => '/api/non-existent-resource',
                'methods' => ['GET'],
                'controller' => 'MissingCtrl',
                'method' => 'show',
                'operation_id' => 'missing.show',
                'tags' => [],
                'parameters' => [],
                'return_type' => NoRulesFormRequest::class,
                'middleware' => [],
                'crud_semantics' => ['success_status' => 200, 'is_collection' => false],
            ],
        ]);

        $modelDiscovery = $this->createStub(ModelDiscovery::class);
        $modelDiscovery->method('discoverAll')->willReturn([]);

        $scanner = $this->createStub(ClassFileScanner::class);
        $scanner->method('phpFiles')->willReturn(['/tmp/FakeResource.php']);
        $scanner->method('classFromFile')->willReturn('App\\Http\\Resources\\NonExistentScannedResource');

        $engine = new DiscoveryEngine(
            router: $router,
            routeDiscovery: $routeDiscovery,
            modelDiscovery: $modelDiscovery,
            scanner: $scanner,
        );

        $result = $engine->discoverOpenApi();

        $this->assertSame(
            'Success',
            $result['paths']['/api/non-existent-resource']['get']['responses']['200']['description'],
        );
        $this->assertSame([], $result['components']);
    }

    #[Test]
    public function itHandlesMissingResponseResourceClassGracefully(): void
    {
        $router = $this->createStub(Registrar::class);
        $routeDiscovery = $this->createStub(RouteDiscovery::class);
        $routeDiscovery->method('discover')->willReturn([
            [
                'uri' => '/api/missing-attr-resource',
                'methods' => ['GET'],
                'controller' => ItemController::class,
                'method' => 'missingResponseResource',
                'operation_id' => 'missing.attrResource',
                'tags' => [],
                'parameters' => [],
                'middleware' => [],
                'crud_semantics' => ['success_status' => 200, 'is_collection' => false],
            ],
        ]);

        $engine = new DiscoveryEngine(
            router: $router,
            autoDiscoveryEnabled: false,
            scanConfig: ['models' => [], 'resources' => []],
            routeDiscovery: $routeDiscovery,
        );

        $result = $engine->discoverOpenApi();

        $this->assertSame(
            ['200' => ['description' => 'Missing resource']],
            $result['paths']['/api/missing-attr-resource']['get']['responses'],
        );
        $this->assertSame([], $result['components']);
    }
}
