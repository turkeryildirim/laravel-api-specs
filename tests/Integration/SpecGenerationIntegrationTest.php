<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Integration;

use Illuminate\Contracts\Routing\Registrar;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Yaml\Yaml;
use Turker\LaravelApiSpecs\Tests\Fixtures\Integration\Controllers\OrderController;
use Turker\LaravelApiSpecs\Tests\TestCase;

final class SpecGenerationIntegrationTest extends TestCase
{
    private string $tempDir;

    /**
     * @param \Illuminate\Foundation\Application $app
     */
    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = sys_get_temp_dir() . '/laravel-api-specs-integration-' . uniqid('', true);
        mkdir($this->tempDir, 0755, true);

        Schema::create('customer_orders', static function (Blueprint $table): void {
            $table->id();
            $table->string('email');
            $table->string('status');
            $table->decimal('total_amount', 10, 2);
            $table->boolean('is_priority')->default(false);
            $table->string('internal_notes')->nullable();
            $table->timestamps();
        });

        $fixturesRoot = dirname(__DIR__) . '/Fixtures/Integration';

        config()->set('app.name', 'Commerce');
        config()->set('app.url', 'https://api.example.test');
        config()->set('api-spec.auto_discovery', true);
        config()->set('api-spec.scan', [
            'models' => [$fixturesRoot . '/Models'],
            'events' => [$fixturesRoot . '/Events'],
            'observers' => [$fixturesRoot . '/Observers'],
            'resources' => [$fixturesRoot . '/Resources'],
        ]);
        config()->set('api-spec.middleware_map', [
            'auth:sanctum' => [
                'type' => 'http',
                'scheme' => 'bearer',
                'bearerFormat' => 'JWT',
            ],
        ]);

        $this->registerSliceRoutes();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('customer_orders');
        $this->removeDirectory($this->tempDir);

        parent::tearDown();
    }

    #[Test]
    public function itGeneratesOpenApiJsonSpecEndToEnd(): void
    {
        $outputPath = $this->tempDir . '/openapi/spec.json';
        $this->withoutMockingConsoleOutput();

        $exitCode = $this->artisan('spec:openapi', [
            '--format' => 'json',
            '--output' => $outputPath,
        ]);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertFileExists($outputPath);

        $raw = file_get_contents($outputPath);
        $this->assertIsString($raw);
        /** @var array<string, mixed> $spec */
        $spec = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('3.1.0', $spec['openapi']);
        $this->assertSame('Commerce', $spec['info']['title']);
        $this->assertSame('https://api.example.test', $spec['servers'][0]['url']);

        $this->assertOpenApiPaths($spec['paths']);
        $this->assertOpenApiComponents($spec['components']);
    }

    #[Test]
    public function itGeneratesOpenApiYamlSpecEndToEnd(): void
    {
        $outputPath = $this->tempDir . '/openapi/spec.yaml';
        $this->withoutMockingConsoleOutput();

        $exitCode = $this->artisan('spec:openapi', [
            '--format' => 'yaml',
            '--output' => $outputPath,
        ]);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertFileExists($outputPath);

        $raw = file_get_contents($outputPath);
        $this->assertIsString($raw);
        /** @var array<string, mixed> $spec */
        $spec = Yaml::parse($raw);

        $this->assertSame('3.1.0', $spec['openapi']);
        $this->assertSame('Commerce', $spec['info']['title']);
        $this->assertOpenApiPaths($spec['paths']);
        $this->assertOpenApiComponents($spec['components']);
    }

    #[Test]
    public function itGeneratesAsyncApiJsonSpecEndToEnd(): void
    {
        $outputPath = $this->tempDir . '/asyncapi/spec.json';
        $this->withoutMockingConsoleOutput();

        $exitCode = $this->artisan('spec:asyncapi', [
            '--format' => 'json',
            '--output' => $outputPath,
        ]);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertFileExists($outputPath);

        $raw = file_get_contents($outputPath);
        $this->assertIsString($raw);
        /** @var array<string, mixed> $spec */
        $spec = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('3.1.0', $spec['asyncapi']);
        $this->assertSame('Commerce Async API', $spec['info']['title']);
        $this->assertSame('application/json', $spec['defaultContentType']);

        $channels = $spec['channels'];
        $this->assertArrayHasKey('orderConfirmedEvent', $channels);
        $this->assertSame('broadcast.orderConfirmedEvent', $channels['orderConfirmedEvent']['address']);
        $this->assertSame('receive', $channels['orderConfirmedEvent']['action']);
        $this->assertSame(
            [
                'orderId' => ['type' => 'integer'],
                'status' => ['type' => 'string'],
            ],
            $channels['orderConfirmedEvent']['messages']['orderConfirmedEvent']['payload']['properties'],
        );

        $this->assertArrayHasKey('ordersConfirmed', $channels);
        $this->assertSame('orders.confirmed', $channels['ordersConfirmed']['address']);
        $this->assertSame('send', $channels['ordersConfirmed']['action']);
        $this->assertSame('Order confirmed notification', $channels['ordersConfirmed']['description']);
        $this->assertSame(
            ['$ref' => '#/components/schemas/CustomerOrder'],
            $channels['ordersConfirmed']['messages']['ordersConfirmedMessage']['payload'],
        );

        $this->assertArrayHasKey('CustomerOrder.created', $channels);
        $this->assertSame('customer_orders.created', $channels['CustomerOrder.created']['address']);
        $this->assertSame(
            ['$ref' => '#/components/schemas/CustomerOrder'],
            $channels['CustomerOrder.created']['messages']['CustomerOrderCreated']['payload'],
        );
        $this->assertArrayHasKey('CustomerOrder.updated', $channels);

        $operations = $spec['operations'];
        $this->assertArrayHasKey('onOrderConfirmedEvent', $operations);
        $this->assertSame('#/channels/orderConfirmedEvent', $operations['onOrderConfirmedEvent']['channel']['$ref']);
        $this->assertArrayHasKey('onOrdersConfirmed', $operations);
        $this->assertSame('send', $operations['onOrdersConfirmed']['action']);
        $this->assertSame('#/channels/ordersConfirmed', $operations['onOrdersConfirmed']['channel']['$ref']);
        $this->assertArrayHasKey('onCustomerOrder.created', $operations);
        $this->assertArrayHasKey('onCustomerOrder.updated', $operations);
    }

    #[Test]
    public function itGeneratesPostmanCollectionJsonSpecEndToEnd(): void
    {
        $outputPath = $this->tempDir . '/postman/collection.json';
        $this->withoutMockingConsoleOutput();

        $exitCode = $this->artisan('spec:postman', [
            '--output' => $outputPath,
        ]);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertFileExists($outputPath);

        $raw = file_get_contents($outputPath);
        $this->assertIsString($raw);
        /** @var array<string, mixed> $collection */
        $collection = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('Commerce API', $collection['info']['name']);
        $this->assertSame(
            'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
            $collection['info']['schema'],
        );
        $this->assertSame(
            [['key' => 'base_url', 'value' => 'https://api.example.test']],
            $collection['variable'],
        );

        $requests = $this->indexPostmanRequests($collection['item']);
        $this->assertCount(4, $requests);
        $this->assertArrayNotHasKey('GET {{base_url}}/api/internal/diagnostics', $requests);

        $expectedAuth = [
            'type' => 'bearer',
            'bearer' => [
                ['key' => 'token', 'value' => '{{bearer_token}}', 'type' => 'string'],
            ],
        ];

        $indexRequest = $requests['GET {{base_url}}/api/orders']['request'];
        $this->assertSame($expectedAuth, $indexRequest['auth']);
        $this->assertSame('status', $indexRequest['url']['query'][0]['key']);
        $this->assertSame('per_page', $indexRequest['url']['query'][1]['key']);

        $storeRequest = $requests['POST {{base_url}}/api/orders']['request'];
        $this->assertSame($expectedAuth, $storeRequest['auth']);
        $this->assertSame('raw', $storeRequest['body']['mode']);
        $bodyExample = json_decode($storeRequest['body']['raw'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['email', 'status', 'currency', 'shipping', 'items'], array_keys($bodyExample));
        $this->assertSame('user@example.com', $bodyExample['email']);

        $showRequest = $requests['GET {{base_url}}/api/orders/:id']['request'];
        $this->assertSame($expectedAuth, $showRequest['auth']);
        $this->assertSame([['key' => 'id', 'value' => '']], $showRequest['url']['variable']);

        $destroyRequest = $requests['DELETE {{base_url}}/api/orders/:id']['request'];
        $this->assertSame($expectedAuth, $destroyRequest['auth']);
    }

    private function registerSliceRoutes(): void
    {
        /** @var Router $router */
        $router = $this->app->make(Registrar::class);

        $router->get('/api/orders', [OrderController::class, 'index'])
            ->name('orders.index')
            ->middleware('auth:sanctum');

        $router->post('/api/orders', [OrderController::class, 'store'])
            ->name('orders.store')
            ->middleware('auth:sanctum');

        $router->get('/api/orders/{id}', [OrderController::class, 'show'])
            ->name('orders.show')
            ->middleware('auth:sanctum');

        $router->delete('/api/orders/{id}', [OrderController::class, 'destroy'])
            ->name('orders.destroy')
            ->middleware('auth:sanctum');

        $router->get('/api/internal/diagnostics', [OrderController::class, 'internalDiagnostics'])
            ->name('orders.diagnostics');
    }

    /**
     * @param array<string, mixed> $paths
     */
    private function assertOpenApiPaths(array $paths): void
    {
        $this->assertArrayHasKey('/api/orders', $paths);
        $this->assertArrayHasKey('/api/orders/{id}', $paths);
        $this->assertArrayNotHasKey('/api/internal/diagnostics', $paths);

        $indexOp = $paths['/api/orders']['get'];
        $this->assertSame('orders.index', $indexOp['operationId']);
        $this->assertSame(['Order'], $indexOp['tags']);
        $this->assertSame([['sanctum' => []]], $indexOp['security']);
        $this->assertCount(2, $indexOp['parameters']);
        $this->assertSame('status', $indexOp['parameters'][0]['name']);
        $this->assertSame('query', $indexOp['parameters'][0]['in']);
        $this->assertSame(['pending', 'confirmed', 'shipped'], $indexOp['parameters'][0]['schema']['enum']);
        $this->assertSame('per_page', $indexOp['parameters'][1]['name']);
        $this->assertSame(1, $indexOp['parameters'][1]['schema']['minimum']);
        $this->assertSame(100, $indexOp['parameters'][1]['schema']['maximum']);
        $this->assertSame(
            'array',
            $indexOp['responses']['200']['content']['application/json']['schema']['properties']['data']['type'],
        );
        $this->assertSame(
            '#/components/schemas/OrderResource',
            $indexOp['responses']['200']['content']['application/json']['schema']['properties']['data']
                ['items']['properties']['data']['items']['$ref'],
        );

        $storeOp = $paths['/api/orders']['post'];
        $this->assertSame('orders.create', $storeOp['operationId']);
        $this->assertSame(['Orders'], $storeOp['tags']);
        $this->assertSame([['sanctum' => []]], $storeOp['security']);

        $requestSchema = $storeOp['requestBody']['content']['application/json']['schema'];
        $this->assertSame(['email', 'status', 'currency', 'shipping', 'items'], $requestSchema['required']);
        $this->assertSame('email', $requestSchema['properties']['email']['format']);
        $this->assertSame(['pending', 'confirmed', 'shipped'], $requestSchema['properties']['status']['enum']);
        $this->assertSame(['USD', 'EUR', 'TRY'], $requestSchema['properties']['currency']['enum']);
        $this->assertSame('object', $requestSchema['properties']['shipping']['type']);
        $this->assertSame(['city'], $requestSchema['properties']['shipping']['required']);
        $this->assertSame(100, $requestSchema['properties']['shipping']['properties']['city']['maxLength']);
        $this->assertSame('array', $requestSchema['properties']['items']['type']);
        $this->assertSame(1, $requestSchema['properties']['items']['minItems']);
        $this->assertSame(
            ['sku', 'quantity'],
            $requestSchema['properties']['items']['items']['required'],
        );
        $this->assertSame(
            'string',
            $requestSchema['properties']['items']['items']['properties']['sku']['type'],
        );
        $this->assertSame(
            1,
            $requestSchema['properties']['items']['items']['properties']['quantity']['minimum'],
        );

        $this->assertArrayHasKey('201', $storeOp['responses']);
        $this->assertSame('Order created', $storeOp['responses']['201']['description']);
        $this->assertSame(
            ['$ref' => '#/components/schemas/ShippingAddressResource'],
            $storeOp['responses']['201']['content']['application/json']['schema']['properties']['shipping_address'],
        );
        $this->assertSame(['description' => 'Validation error'], $storeOp['responses']['422']);

        $showOp = $paths['/api/orders/{id}']['get'];
        $this->assertSame('orders.detail', $showOp['operationId']);
        $this->assertSame(['Orders'], $showOp['tags']);
        $this->assertSame([['sanctum' => []]], $showOp['security']);
        $this->assertSame('integer', $showOp['parameters'][0]['schema']['type']);
        $this->assertTrue($showOp['parameters'][0]['required']);
        $this->assertSame(
            ['$ref' => '#/components/schemas/ShippingAddressResource'],
            $showOp['responses']['200']['content']['application/json']['schema']['properties']['shipping_address'],
        );

        $destroyOp = $paths['/api/orders/{id}']['delete'];
        $this->assertSame('orders.destroy', $destroyOp['operationId']);
        $this->assertSame([['sanctum' => []]], $destroyOp['security']);
        $this->assertSame(['204' => ['description' => 'No content']], $destroyOp['responses']);
    }

    /**
     * @param array<string, mixed> $components
     */
    private function assertOpenApiComponents(array $components): void
    {
        $schemas = $components['schemas'];
        $this->assertArrayHasKey('CustomerOrder', $schemas);
        $this->assertArrayHasKey('OrderResource', $schemas);
        $this->assertArrayHasKey('ShippingAddressResource', $schemas);
        $this->assertArrayNotHasKey('OrderCollection', $schemas);
        $this->assertArrayNotHasKey('AddressDtoResource', $schemas);

        $orderProps = $schemas['CustomerOrder']['properties'];
        $this->assertSame(['type' => 'integer'], $orderProps['id']);
        $this->assertSame(['type' => 'string', 'format' => 'email'], $orderProps['email']);
        $this->assertSame(['type' => 'number'], $orderProps['total_amount']);
        $this->assertSame(['type' => 'boolean'], $orderProps['is_priority']);
        $this->assertSame(['type' => 'string', 'format' => 'date-time'], $orderProps['created_at']);
        $this->assertArrayNotHasKey('internal_notes', $orderProps);

        $this->assertSame(
            ['$ref' => '#/components/schemas/ShippingAddressResource'],
            $schemas['OrderResource']['properties']['shipping_address'],
        );
        $this->assertSame(
            [
                'city' => ['type' => 'string'],
                'postal_code' => ['type' => 'string'],
            ],
            $schemas['ShippingAddressResource']['properties'],
        );

        $this->assertSame(
            [
                'sanctum' => [
                    'type' => 'http',
                    'scheme' => 'bearer',
                    'bearerFormat' => 'JWT',
                ],
            ],
            $components['securitySchemes'],
        );
    }

    /**
     * @param list<array<string, mixed>> $folders
     * @return array<string, array<string, mixed>>
     */
    private function indexPostmanRequests(array $folders): array
    {
        $indexed = [];
        foreach ($folders as $folder) {
            $items = is_array($folder['item'] ?? null) ? $folder['item'] : [];
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }

                $method = $item['request']['method'] ?? '';
                $rawUrl = $item['request']['url']['raw'] ?? '';
                if (is_string($method) && is_string($rawUrl)) {
                    $indexed[$method . ' ' . $rawUrl] = $item;
                }
            }
        }

        return $indexed;
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        /** @var SplFileInfo $item */
        foreach ($iterator as $item) {
            if ($item->isDir()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }

        rmdir($dir);
    }
}
