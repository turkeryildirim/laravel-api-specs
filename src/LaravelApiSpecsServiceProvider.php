<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\CachesConfiguration;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Support\ServiceProvider;
use Turker\LaravelApiSpecs\Console\GenerateAsyncApiCommand;
use Turker\LaravelApiSpecs\Console\GenerateCommand;
use Turker\LaravelApiSpecs\Console\GenerateOpenApiCommand;
use Turker\LaravelApiSpecs\Console\GeneratePostmanCommand;

/**
 * Registers configuration, Artisan commands, and package metadata for Laravel API Specs.
 */
class LaravelApiSpecsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if ($this->app instanceof CachesConfiguration && $this->app->configurationIsCached()) {
            return;
        }

        $this->mergeRecursive(__DIR__ . '/../config/api-spec.php', 'api-spec');
    }

    /**
     * Load the package configuration once and recursively merge it with existing user config.
     */
    private function mergeRecursive(string $path, string $key): void
    {
        $config = $this->app->make(Repository::class);

        $package = require $path;
        if (!is_array($package)) {
            return;
        }

        $published = $config->get($key, []);
        if (!is_array($published)) {
            $published = [];
        }

        $config->set($key, $this->arrayMergeRecursive($package, $published));
    }

    /**
     * Recursively merge associative arrays while replacing list values wholesale.
     *
     * @param array<array-key, mixed> $base
     * @param array<array-key, mixed> $override
     * @return array<array-key, mixed>
     */
    private function arrayMergeRecursive(array $base, array $override): array
    {
        foreach ($override as $key => $value) {
            if (is_array($value) && isset($base[$key]) && is_array($base[$key]) && !array_is_list($value)) {
                $base[$key] = $this->arrayMergeRecursive($base[$key], $value);
            } else {
                $base[$key] = $value;
            }
        }

        return $base;
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                GenerateCommand::class,
                GenerateOpenApiCommand::class,
                GenerateAsyncApiCommand::class,
                GeneratePostmanCommand::class,
            ]);
        }

        $this->publishes([
            __DIR__ . '/../config/api-spec.php' => config_path('api-spec.php'),
        ], 'api-spec-config');

        AboutCommand::add('Laravel API Specs', static function (): array {
            $autoDiscovery = (bool) config('api-spec.auto_discovery', true);

            return [
                'OpenAPI Version' => config('api-spec.openapi.version', '3.1.0'),
                'AsyncAPI Version' => config('api-spec.asyncapi.version', '3.1.0'),
                'Auto Discovery' => $autoDiscovery
                    ? '<fg=green;options=bold>ENABLED</>'
                    : '<fg=yellow;options=bold>DISABLED</>',
            ];
        });
    }
}
