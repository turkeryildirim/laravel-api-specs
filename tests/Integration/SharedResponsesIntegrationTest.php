<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Integration;

use Illuminate\Contracts\Routing\Registrar;
use PHPUnit\Framework\Attributes\Test;
use Turker\LaravelApiSpecs\Discovery\DiscoveryEngine;
use Turker\LaravelApiSpecs\Tests\Fixtures\Engine\ItemController;
use Turker\LaravelApiSpecs\Tests\Fixtures\Integration\Middleware\BlockRequest;
use Turker\LaravelApiSpecs\Tests\Fixtures\Macro\MacroController;
use Turker\LaravelApiSpecs\Tests\TestCase;

final class SharedResponsesIntegrationTest extends TestCase
{
    /**
     * @param list<array<string, mixed>>|null $shared
     * @return array<string, mixed>
     */
    private function paths(?array $shared): array
    {
        $router = $this->app->make(Registrar::class);
        $router->get('/items/{id}', [MacroController::class, 'show'])->middleware('auth:sanctum');
        $router->get('/public', [MacroController::class, 'index']);
        $router->post('/items', [ItemController::class, 'store'])->middleware('auth:sanctum');
        $router->post('/explicit', [MacroController::class, 'explicit'])->middleware('auth:sanctum');
        $router->get('/class-middleware', [MacroController::class, 'index'])->middleware(BlockRequest::class);

        return (new DiscoveryEngine(
            $router,
            autoDiscoveryEnabled: true,
            scanConfig: ['models' => [], 'resources' => []],
            responseMacros: [
                'success' => ['status' => 200, 'envelope' => ['type' => 'object']],
                'error' => ['status_argument' => 2, 'envelope' => ['type' => 'object']],
            ],
            sharedResponses: $shared,
        ))->discoverOpenApi()['paths'];
    }

    /**
     * @param array<string, mixed> $operation
     * @return list<string>
     */
    private function statuses(array $operation): array
    {
        return array_map('strval', array_keys($operation['responses']));
    }

    #[Test]
    public function withoutConfigurationNothingIsAdded(): void
    {
        $paths = $this->paths([]);

        $this->assertSame(['200'], $this->statuses($paths['/public']['get']));
        $this->assertSame(['200', '404'], $this->statuses($paths['/items/{id}']['get']));
    }

    #[Test]
    public function sharedResponsesApplyByMiddlewareRequestBodyAndMethod(): void
    {
        $paths = $this->paths([
            ['status' => 500, 'description' => 'Server error', 'schema' => ['$ref' => '#/components/schemas/Err']],
            ['status' => 401, 'when' => ['middleware' => ['auth:*', 'verified']]],
            ['status' => 422, 'when' => ['request_body' => true]],
            ['status' => 405, 'when' => ['request_body' => false, 'methods' => ['get']]],
            ['status' => 'bad'],
        ]);

        $this->assertSame(['200', '405', '500'], $this->statuses($paths['/public']['get']));
        $this->assertSame(['200', '401', '404', '405', '500'], $this->statuses($paths['/items/{id}']['get']));
        $this->assertSame(['201', '401', '422', '500'], $this->statuses($paths['/items']['post']));
        $this->assertSame(
            '#/components/schemas/Err',
            $paths['/public']['get']['responses']['500']['content']['application/json']['schema']['$ref'],
        );
        $this->assertSame('Server error', $paths['/public']['get']['responses']['500']['description']);
        $this->assertSame('Unauthorized', $paths['/items/{id}']['get']['responses']['401']['description']);
        $this->assertArrayNotHasKey('content', $paths['/items/{id}']['get']['responses']['401']);
    }

    #[Test]
    public function inferredStatusesWinAndExplicitResponsesAreNotExtended(): void
    {
        $paths = $this->paths([
            ['status' => 404, 'description' => 'Shared not found'],
            ['status' => 200, 'description' => 'Shared ok'],
            ['status' => 500],
        ]);

        $this->assertSame('Not Found', $paths['/items/{id}']['get']['responses']['404']['description']);
        $this->assertSame('Success', $paths['/items/{id}']['get']['responses']['200']['description']);
        $this->assertSame(['202'], $this->statuses($paths['/explicit']['post']));
    }

    #[Test]
    public function sharedResponsesAreReadFromConfigByDefault(): void
    {
        config(['api-spec.shared_responses' => [['status' => 500]]]);

        $paths = $this->paths(null);

        $this->assertContains('500', $this->statuses($paths['/public']['get']));
    }

    #[Test]
    public function classBasedMiddlewareIsMatchedByNameAndNamespacePattern(): void
    {
        $paths = $this->paths([
            ['status' => 403, 'when' => ['middleware' => [BlockRequest::class]]],
            ['status' => 419, 'when' => ['middleware' => ['*\Integration\Middleware\*']]],
        ]);

        $this->assertSame(['200', '403', '419'], $this->statuses($paths['/class-middleware']['get']));
        $this->assertSame(['200'], $this->statuses($paths['/public']['get']));
        $this->assertNotContains('403', $this->statuses($paths['/items/{id}']['get']));
    }
}
