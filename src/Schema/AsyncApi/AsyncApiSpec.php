<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Schema\AsyncApi;

use Turker\LaravelApiSpecs\Discovery\DiscoveryEngine;

class AsyncApiSpec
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
        $rawConfig = config('api-spec.asyncapi', []);
        /** @var array<string, mixed> $config */
        $config = is_array($rawConfig) ? $rawConfig : [];
        $discovered = $this->engine->discoverAsyncApi();

        $rawInfo = $config['info'] ?? [];
        /** @var array<string, mixed> $infoConfig */
        $infoConfig = is_array($rawInfo) ? $rawInfo : [];

        $spec = [
            'asyncapi' => is_string($config['version'] ?? null) ? $config['version'] : '3.1.0',
            'info' => $this->buildInfo($infoConfig),
        ];

        if (!empty($config['id'])) {
            $spec['id'] = $config['id'];
        }

        if (!empty($config['default_content_type'])) {
            $spec['defaultContentType'] = $config['default_content_type'];
        }

        $servers = $config['servers'] ?? [];
        if (is_array($servers) && $servers !== []) {
            $spec['servers'] = $servers;
        }

        if ($discovered['channels'] !== []) {
            $spec['channels'] = $discovered['channels'];
        }

        if ($discovered['operations'] !== []) {
            $spec['operations'] = $discovered['operations'];
        }

        return $spec;
    }

    /**
     * @param array<string, mixed> $infoConfig
     * @return array<string, mixed>
     */
    private function buildInfo(array $infoConfig): array
    {
        $appName = config('app.name', 'Laravel API');
        $appNameStr = is_string($appName) && $appName !== '' ? $appName : 'Laravel API';

        $title = $infoConfig['title'] ?? ($appNameStr . ' Async API');
        $info = [
            'title' => $title === 'Laravel Async API' ? ($appNameStr . ' Async API') : $title,
            'version' => $infoConfig['version'] ?? '1.0.0',
        ];

        if (!empty($infoConfig['description'])) {
            $info['description'] = $infoConfig['description'];
        }

        return $info;
    }
}
