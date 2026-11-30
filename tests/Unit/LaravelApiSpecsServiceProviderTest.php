<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Unit;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\ServiceProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Turker\LaravelApiSpecs\Console\GenerateAsyncApiCommand;
use Turker\LaravelApiSpecs\Console\GenerateCommand;
use Turker\LaravelApiSpecs\Console\GenerateOpenApiCommand;
use Turker\LaravelApiSpecs\Console\GeneratePostmanCommand;
use Turker\LaravelApiSpecs\LaravelApiSpecsServiceProvider;
use Turker\LaravelApiSpecs\Tests\TestCase;

#[CoversClass(LaravelApiSpecsServiceProvider::class)]
final class LaravelApiSpecsServiceProviderTest extends TestCase
{
    protected function tearDown(): void
    {
        AboutCommand::flushState();

        parent::tearDown();
    }

    #[Test]
    public function testLoadsDefaultPackageConfiguration(): void
    {
        $this->assertTrue(config('api-spec.auto_discovery'));
        $this->assertSame(['_debug*'], config('api-spec.route_blocklist'));
        $this->assertSame('3.1.0', config('api-spec.openapi.version'));
        $this->assertSame('Laravel API', config('api-spec.openapi.info.title'));
        $this->assertSame('3.1.0', config('api-spec.asyncapi.version'));
        $this->assertSame('Laravel API Collection', config('api-spec.postman.info.name'));
    }

    #[Test]
    public function testRecursivelyMergesConfigPreservingDefaultsWhileOverridingScalarsAndLists(): void
    {
        $config = $this->app->make(Repository::class);
        $config->set('api-spec', [
            'auto_discovery' => false,
            'route_blocklist' => ['internal/*', 'telescope*'],
            'openapi' => [
                'info' => [
                    'title' => 'Custom Orders API',
                ],
            ],
            'middleware_map' => [
                'custom:key' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-Api-Key'],
            ],
        ]);

        (new LaravelApiSpecsServiceProvider($this->app))->register();

        $this->assertFalse($config->get('api-spec.auto_discovery'));
        $this->assertSame(['internal/*', 'telescope*'], $config->get('api-spec.route_blocklist'));
        $this->assertSame('Custom Orders API', $config->get('api-spec.openapi.info.title'));
        $this->assertSame('1.0.0', $config->get('api-spec.openapi.info.version'));
        $this->assertSame('3.1.0', $config->get('api-spec.openapi.version'));
        $this->assertSame('Laravel Async API', $config->get('api-spec.asyncapi.info.title'));
        $this->assertSame(
            ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-Api-Key'],
            $config->get('api-spec.middleware_map.custom:key'),
        );
        $this->assertSame(
            ['type' => 'http', 'scheme' => 'bearer', 'bearerFormat' => 'JWT'],
            $config->get('api-spec.middleware_map.auth:sanctum'),
        );
    }

    #[Test]
    public function testHandlesNonArrayExistingConfigGracefullyDuringMerge(): void
    {
        $config = $this->app->make(Repository::class);
        $config->set('api-spec', 'corrupted-scalar');

        (new LaravelApiSpecsServiceProvider($this->app))->register();

        $this->assertTrue($config->get('api-spec.auto_discovery'));
        $this->assertSame('3.1.0', $config->get('api-spec.openapi.version'));
    }

    #[Test]
    public function testSkipsMergingConfigWhenConfigurationIsCached(): void
    {
        $cachedApp = new class () extends Application {
            public function configurationIsCached(): bool
            {
                return true;
            }
        };

        $cachedConfig = $this->app->make(Repository::class);
        $cachedConfig->set('api-spec', ['cached_only' => true]);
        $cachedApp->instance(Repository::class, $cachedConfig);

        (new LaravelApiSpecsServiceProvider($cachedApp))->register();

        $this->assertSame(['cached_only' => true], $cachedConfig->get('api-spec'));
        $this->assertNull($cachedConfig->get('api-spec.openapi'));
    }

    #[Test]
    public function testRegistersAllArtisanConsoleCommands(): void
    {
        $commands = Artisan::all();

        $this->assertArrayHasKey('spec:generate', $commands);
        $this->assertInstanceOf(GenerateCommand::class, $commands['spec:generate']);

        $this->assertArrayHasKey('spec:openapi', $commands);
        $this->assertInstanceOf(GenerateOpenApiCommand::class, $commands['spec:openapi']);

        $this->assertArrayHasKey('spec:asyncapi', $commands);
        $this->assertInstanceOf(GenerateAsyncApiCommand::class, $commands['spec:asyncapi']);

        $this->assertArrayHasKey('spec:postman', $commands);
        $this->assertInstanceOf(GeneratePostmanCommand::class, $commands['spec:postman']);
    }

    #[Test]
    public function testSkipsConsoleCommandRegistrationWhenNotRunningInConsole(): void
    {
        $nonConsoleApp = new class () extends Application {
            public function runningInConsole(): bool
            {
                return false;
            }
        };

        $provider = new LaravelApiSpecsServiceProvider($nonConsoleApp);
        $provider->boot();

        $this->assertFalse($nonConsoleApp->runningInConsole());
    }

    #[Test]
    public function testRegistersPublishableConfigPath(): void
    {
        $paths = ServiceProvider::pathsToPublish(LaravelApiSpecsServiceProvider::class, 'api-spec-config');

        $this->assertCount(1, $paths);

        $source = (string) array_key_first($paths);
        $destination = $paths[$source];

        $this->assertSame(realpath(__DIR__ . '/../../config/api-spec.php'), realpath($source));
        $this->assertSame(config_path('api-spec.php'), $destination);
    }

    #[Test]
    public function testRegistersAboutCommandSectionWithEnabledAutoDiscovery(): void
    {
        $exitCode = Artisan::call('about', [
            '--only' => 'laravel_api_specs',
            '--json' => true,
        ]);

        $this->assertSame(0, $exitCode);

        /** @var array<string, array<string, string>> $decoded */
        $decoded = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('laravel_a_p_i_specs', $decoded);
        $this->assertSame([
            'openapi_version' => '3.1.0',
            'asyncapi_version' => '3.1.0',
            'auto_discovery' => 'ENABLED',
        ], $decoded['laravel_a_p_i_specs']);
    }

    #[Test]
    public function testRendersDisabledAutoDiscoveryInAboutCommandWhenTurnedOff(): void
    {
        config()->set('api-spec.auto_discovery', false);
        config()->set('api-spec.openapi.version', '3.1.1');
        config()->set('api-spec.asyncapi.version', '3.0.0');

        $exitCode = Artisan::call('about', [
            '--only' => 'laravel_api_specs',
            '--json' => true,
        ]);

        $this->assertSame(0, $exitCode);

        /** @var array<string, array<string, string>> $decoded */
        $decoded = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame([
            'openapi_version' => '3.1.1',
            'asyncapi_version' => '3.0.0',
            'auto_discovery' => 'DISABLED',
        ], $decoded['laravel_a_p_i_specs']);
    }
}
