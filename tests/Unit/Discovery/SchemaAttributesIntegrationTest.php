<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Unit\Discovery;

use Illuminate\Contracts\Routing\Registrar;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use stdClass;
use Turker\LaravelApiSpecs\Attributes\ApiResponse;
use Turker\LaravelApiSpecs\Attributes\DefineSchema;
use Turker\LaravelApiSpecs\Attributes\SchemaField;
use Turker\LaravelApiSpecs\Discovery\DiscoveryEngine;
use Turker\LaravelApiSpecs\Discovery\ResponseTemplateRegistry;
use Turker\LaravelApiSpecs\Discovery\SchemaRegistry;
use Turker\LaravelApiSpecs\Tests\Fixtures\Schemas\SchemaController;
use Turker\LaravelApiSpecs\Tests\TestCase;

#[CoversClass(DiscoveryEngine::class)]
#[CoversClass(SchemaRegistry::class)]
#[CoversClass(ResponseTemplateRegistry::class)]
#[CoversClass(DefineSchema::class)]
#[CoversClass(SchemaField::class)]
#[CoversClass(ApiResponse::class)]
final class SchemaAttributesIntegrationTest extends TestCase
{
    /** @return list<string> */
    private function schemaDirectory(): array
    {
        return [dirname(__DIR__, 2) . '/Fixtures/Schemas'];
    }

    #[Test]
    public function itRegistersScannedDefinitionsAndResolvesApiResponseTemplates(): void
    {
        $router = $this->app->make(Registrar::class);
        $router->get('/schemas/summary', [SchemaController::class, 'showOrderSummary']);
        $router->post('/schemas/ping', [SchemaController::class, 'ping']);
        $router->post('/schemas/store', [SchemaController::class, 'store']);
        $router->get('/schemas/precedence', [SchemaController::class, 'precedence']);
        $router->get('/schemas/users', [SchemaController::class, 'listUsers']);
        $router->get('/schemas/users/stats', [SchemaController::class, 'userWithStats']);
        $router->post('/schemas/users', [SchemaController::class, 'createUser']);
        $router->get('/schemas/users/missing', [SchemaController::class, 'notFound']);
        $router->get('/schemas/users/{id}', [SchemaController::class, 'getUser']);
        $router->get('/schemas/auto-users', [SchemaController::class, 'listUsersAutomatically']);
        $router->get('/schemas/missing-ref', [SchemaController::class, 'missingRef']);

        $engine = new DiscoveryEngine(
            $router,
            autoDiscoveryEnabled: true,
            scanConfig: [
                'models' => [],
                'resources' => [],
                'schemas' => $this->schemaDirectory(),
            ],
        );
        $result = $engine->discoverOpenApi();
        $schemas = $result['components']['schemas'];

        foreach (
            ['Address', 'Timestamps', 'AuditMeta', 'OrderSummary', 'DetailedUser', 'AdminUser',
                'PickedUser', 'InlinePing', 'User', 'OrderItem'] as $name
        ) {
            $this->assertArrayHasKey($name, $schemas, "Missing component schema $name");
        }

        $summary = $result['paths']['/schemas/summary']['get']['responses']['200'];
        $this->assertSame('Order summary', $summary['description']);
        $summarySchema = $summary['content']['application/json']['schema'];
        $this->assertSame(['type' => 'integer', 'example' => 200], $summarySchema['properties']['status']);
        $this->assertSame(['nullable' => true, 'example' => null], $summarySchema['properties']['message']);
        $this->assertSame(['$ref' => '#/components/schemas/OrderSummary'], $summarySchema['properties']['data']);

        $ping = $result['paths']['/schemas/ping']['post']['responses']['200'];
        $this->assertSame('Wrapped ping', $ping['description']);
        $wrapped = $ping['content']['application/json']['schema'];
        $this->assertSame('object', $wrapped['type']);
        $this->assertSame(
            ['$ref' => '#/components/schemas/InlinePing'],
            $wrapped['properties']['data'],
        );

        $store = $result['paths']['/schemas/store']['post']['responses']['200'];
        $this->assertSame('Validation failed', $store['description']);
        $storeSchema = $store['content']['application/json']['schema'];
        $this->assertSame(['type' => 'integer', 'example' => 422], $storeSchema['properties']['status']);
        $this->assertSame(['type' => 'string'], $storeSchema['properties']['message']);
        $this->assertSame(['nullable' => true, 'example' => null], $storeSchema['properties']['data']);

        $precedence = $result['paths']['/schemas/precedence']['get']['responses']['200'];
        $this->assertSame('From Response', $precedence['description']);
        $this->assertSame(
            ['$ref' => '#/components/schemas/Address'],
            $precedence['content']['application/json']['schema'],
        );

        $users = $result['paths']['/schemas/users']['get']['responses']['200'];
        $usersData = $users['content']['application/json']['schema']['properties']['data'];
        $this->assertSame(['type' => 'array', 'items' => ['$ref' => '#/components/schemas/User']], $usersData);

        $stats = $result['paths']['/schemas/users/stats']['get']['responses']['200'];
        $statsData = $stats['content']['application/json']['schema']['properties']['data'];
        $this->assertSame('object', $statsData['type']);
        $this->assertArrayHasKey('name', $statsData['properties']);
        $this->assertArrayHasKey('created_by', $statsData['properties']);

        $created = $result['paths']['/schemas/users']['post']['responses'];
        $this->assertSame(['200'], array_map('strval', array_keys($created)));
        $createdSchema = $created['200']['content']['application/json']['schema'];
        $this->assertSame(['type' => 'integer', 'example' => 201], $createdSchema['properties']['status']);
        $this->assertSame(
            ['type' => 'string', 'example' => 'Kullanıcı başarıyla oluşturuldu'],
            $createdSchema['properties']['message'],
        );
        $this->assertSame(['$ref' => '#/components/schemas/User'], $createdSchema['properties']['data']);

        $notFound = $result['paths']['/schemas/users/missing']['get']['responses']['200'];
        $this->assertSame('Error', $notFound['description']);
        $notFoundSchema = $notFound['content']['application/json']['schema'];
        $this->assertSame(['type' => 'integer', 'example' => 404], $notFoundSchema['properties']['status']);
        $this->assertSame(
            ['type' => 'string', 'example' => 'USER_NOT_FOUND'],
            $notFoundSchema['properties']['code'],
        );
        $this->assertSame(
            ['type' => 'string', 'example' => 'Kullanıcı bulunamadı'],
            $notFoundSchema['properties']['message'],
        );
        $this->assertSame(['nullable' => true, 'example' => null], $notFoundSchema['properties']['data']);

        $autoUser = $result['paths']['/schemas/users/{id}']['get']['responses'];
        $this->assertSame(['200'], array_map('strval', array_keys($autoUser)));
        $autoUserSchema = $autoUser['200']['content']['application/json']['schema'];
        $this->assertSame(['type' => 'integer', 'example' => 200], $autoUserSchema['properties']['status']);
        $this->assertSame(['$ref' => '#/components/schemas/User'], $autoUserSchema['properties']['data']);

        $autoList = $result['paths']['/schemas/auto-users']['get']['responses']['200'];
        $autoListData = $autoList['content']['application/json']['schema']['properties']['data'];
        $this->assertSame(['type' => 'array', 'items' => ['$ref' => '#/components/schemas/User']], $autoListData);
        $this->assertArrayHasKey('name', $schemas['User']['properties']);
    }

    #[Test]
    public function itRequiresARefForMethodLevelApiResponseAttributes(): void
    {
        $router = $this->app->make(Registrar::class);
        $router->get('/schemas/missing-ref', [SchemaController::class, 'missingRef']);
        $report = new \Turker\LaravelApiSpecs\Report\DiscoveryReport();

        $engine = new DiscoveryEngine(
            $router,
            autoDiscoveryEnabled: true,
            scanConfig: [
                'models' => [],
                'resources' => [],
                'schemas' => $this->schemaDirectory(),
            ],
            report: $report,
        );
        $result = $engine->discoverOpenApi();

        $this->assertArrayNotHasKey(
            'content',
            $result['paths']['/schemas/missing-ref']['get']['responses']['200'],
        );
        $messages = array_column($report->getWarnings(), 'message');
        $this->assertContains('Method-level ApiResponse requires a ref to a template', $messages);
    }

    #[Test]
    public function itTreatsAnyFieldAsAnUnconstrainedSchema(): void
    {
        $router = $this->app->make(Registrar::class);
        $router->get('/schemas/raw', [SchemaController::class, 'rawPayload']);

        $engine = new DiscoveryEngine(
            $router,
            autoDiscoveryEnabled: true,
            scanConfig: [
                'models' => [],
                'resources' => [],
                'schemas' => $this->schemaDirectory(),
            ],
        );
        $schema = $engine->discoverOpenApi()['paths']['/schemas/raw']['get']['responses']['200']
            ['content']['application/json']['schema'];

        $this->assertEquals(new stdClass(), $schema['properties']['data']);
        $this->assertEquals(new stdClass(), $schema['properties']['meta']);
    }

    #[Test]
    public function itIncludesApiResponseRoutesInExplicitMode(): void
    {
        $router = $this->app->make(Registrar::class);
        $router->post('/schemas/ping', [SchemaController::class, 'ping']);

        $engine = new DiscoveryEngine(
            $router,
            autoDiscoveryEnabled: false,
            scanConfig: [
                'models' => [],
                'resources' => [],
                'schemas' => $this->schemaDirectory(),
            ],
        );
        $result = $engine->discoverOpenApi();

        $this->assertArrayHasKey('/schemas/ping', $result['paths']);
        $this->assertArrayHasKey('InlinePing', $result['components']['schemas']);
        $this->assertArrayNotHasKey('Address', $result['components']['schemas']);
    }

    #[Test]
    public function itDisablesSchemaDirectoryScanningButStillCollectsInlineMethodDefinitions(): void
    {
        $router = $this->app->make(Registrar::class);
        $router->post('/schemas/ping', [SchemaController::class, 'ping']);

        $engine = new DiscoveryEngine(
            $router,
            autoDiscoveryEnabled: true,
            scanConfig: [
                'models' => [],
                'resources' => [],
                'schemas' => [],
            ],
        );
        $result = $engine->discoverOpenApi();

        $this->assertArrayHasKey('InlinePing', $result['components']['schemas']);
        $this->assertArrayNotHasKey('Address', $result['components']['schemas']);
        $this->assertSame(
            ['$ref' => '#/components/schemas/InlinePing'],
            $result['paths']['/schemas/ping']['post']['responses']['200']
                ['content']['application/json']['schema']['properties']['data'],
        );
    }
}
