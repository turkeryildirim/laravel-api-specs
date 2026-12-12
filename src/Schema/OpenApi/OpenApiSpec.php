<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Schema\OpenApi;

use stdClass;
use Turker\LaravelApiSpecs\Discovery\DiscoveryEngine;

class OpenApiSpec
{
    public function __construct(
        private readonly DiscoveryEngine $engine,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $rawConfig = config('api-spec.openapi', []);
        /** @var array<string, mixed> $config */
        $config = is_array($rawConfig) ? $rawConfig : [];
        $discovered = $this->engine->discoverOpenApi();

        $rawInfo = $config['info'] ?? [];
        /** @var array<string, mixed> $infoConfig */
        $infoConfig = is_array($rawInfo) ? $rawInfo : [];

        $spec = [
            'openapi' => is_string($config['version'] ?? null) ? $config['version'] : '3.1.0',
            'info' => $this->buildInfo($infoConfig),
        ];

        $servers = $this->resolveServers($config['servers'] ?? []);
        if ($servers !== []) {
            $spec['servers'] = $servers;
        }

        $spec['paths'] = $discovered['paths'] !== [] ? $discovered['paths'] : new stdClass();

        if ($discovered['components'] !== []) {
            /** @var array<string, mixed> $components */
            $components = $discovered['components'];
            foreach ($components as $category => $entries) {
                if (is_array($entries) && $entries !== [] && array_is_list($entries)) {
                    $components[$category] = (object) $entries;
                }
            }
            $spec['components'] = $components;
        }

        $tags = $this->resolveRootTags($config['tags'] ?? [], $discovered['paths']);
        if ($tags !== []) {
            $spec['tags'] = $tags;
        }

        $security = $discovered['security'] ?? $config['security'] ?? [];
        if (is_array($security) && $security !== []) {
            $spec['security'] = array_map(
                static fn (mixed $item): mixed => $item === [] ? new stdClass() : $item,
                $security,
            );
        }

        return $spec;
    }

    /**
     * Config tags first (verbatim), then operation tags not yet declared, in first-appearance order.
     *
     * @return list<mixed>
     */
    private function resolveRootTags(mixed $configTags, mixed $paths): array
    {
        $tags = is_array($configTags) ? array_values($configTags) : [];

        $declared = [];
        foreach ($tags as $tag) {
            if (is_array($tag) && is_string($tag['name'] ?? null)) {
                $declared[$tag['name']] = true;
            }
        }

        if (!is_array($paths)) {
            return $tags;
        }

        foreach ($paths as $pathItem) {
            if (!is_array($pathItem)) {
                continue;
            }
            foreach ($pathItem as $operation) {
                $operationTags = is_array($operation) ? ($operation['tags'] ?? null) : null;
                if (!is_array($operationTags)) {
                    continue;
                }
                foreach ($operationTags as $name) {
                    if (is_string($name) && $name !== '' && !isset($declared[$name])) {
                        $declared[$name] = true;
                        $tags[] = ['name' => $name];
                    }
                }
            }
        }

        return $tags;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function resolveServers(mixed $servers): array
    {
        if (!is_array($servers) || $servers === []) {
            return [];
        }

        $rawDefaultUrl = config('app.url', 'http://localhost') ?: 'http://localhost';
        $defaultUrl = is_string($rawDefaultUrl) ? $rawDefaultUrl : 'http://localhost';

        $resolved = [];
        foreach ($servers as $server) {
            if (!is_array($server)) {
                continue;
            }

            if (array_key_exists('url', $server) && $server['url'] === null) {
                $server['url'] = $defaultUrl;
            }

            /** @var array<string, mixed> $server */
            $resolved[] = $server;
        }

        return $resolved;
    }

    /**
     * @param array<string, mixed> $infoConfig
     * @return array<string, mixed>
     */
    private function buildInfo(array $infoConfig): array
    {
        $appName = config('app.name', 'Laravel API');
        $appNameStr = is_string($appName) && $appName !== '' ? $appName : 'Laravel API';

        $title = $infoConfig['title'] ?? config('app.name', 'API');
        $info = [
            'title' => $title === 'Laravel API' ? $appNameStr : $title,
            'version' => $infoConfig['version'] ?? '1.0.0',
        ];

        if (!empty($infoConfig['description'])) {
            $info['description'] = $infoConfig['description'];
        }
        if (!empty($infoConfig['termsOfService'])) {
            $info['termsOfService'] = $infoConfig['termsOfService'];
        }
        if (!empty($infoConfig['contact'])) {
            $info['contact'] = $infoConfig['contact'];
        }
        if (!empty($infoConfig['license'])) {
            $info['license'] = $infoConfig['license'];
        }

        return $info;
    }
}
