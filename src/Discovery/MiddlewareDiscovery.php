<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Discovery;

use stdClass;
use Throwable;

class MiddlewareDiscovery
{
    /** @var array<string, array<string, mixed>> */
    private array $securitySchemes = [];

    /**
     * @param array<string, array<string, mixed>>|null $middlewareMap
     */
    public function __construct(
        private readonly ?array $middlewareMap = null,
    ) {
    }

    /**
     * @param array<int, mixed> $middleware
     * @return list<array<string, list<string>>>
     */
    public function discoverSecurity(array $middleware): array
    {
        $security = [];
        $map = $this->getMiddlewareMap();

        foreach ($middleware as $mw) {
            if (!is_string($mw) || $mw === '') {
                continue;
            }

            if (isset($map[$mw])) {
                $schemeName = $this->getSchemeName($mw);
                $security[] = [$schemeName => []];
                $this->securitySchemes[$schemeName] = $this->buildScheme($map[$mw]);
                continue;
            }

            $prefix = explode(':', $mw)[0];
            foreach ($map as $mwPattern => $schemeDef) {
                $patternPrefix = explode(':', $mwPattern)[0];
                if ($patternPrefix === $prefix && $mw !== $mwPattern) {
                    $schemeName = $this->getSchemeName($mw);
                    $security[] = [$schemeName => []];
                    $this->securitySchemes[$schemeName] = $this->buildScheme($schemeDef);
                    break;
                }
            }
        }

        return $security;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function getSecuritySchemes(): array
    {
        return $this->securitySchemes;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function getMiddlewareMap(): array
    {
        if ($this->middlewareMap !== null) {
            return $this->middlewareMap;
        }

        try {
            if (!app()->bound('config')) {
                return [];
            }

            $map = config('api-spec.middleware_map', []);
        } catch (Throwable) {
            return [];
        }

        if (!is_array($map)) {
            return [];
        }

        $normalized = [];
        foreach ($map as $key => $definition) {
            if (is_string($key) && is_array($definition)) {
                $normalized[$key] = $definition;
            }
        }

        return $normalized;
    }

    private function getSchemeName(string $middleware): string
    {
        if (str_starts_with($middleware, 'auth:')) {
            return explode(':', $middleware)[1] ?? 'default';
        }

        if (str_starts_with($middleware, 'auth.basic')) {
            return 'basic';
        }

        $name = explode(':', $middleware)[0];

        return str_replace(['.', '_'], '-', $name);
    }

    /**
     * @param array<string, mixed> $definition
     * @return array<string, mixed>
     */
    private function buildScheme(array $definition): array
    {
        $scheme = $definition;

        if (($definition['type'] ?? null) === 'oauth2') {
            $tokenUrl = isset($definition['tokenUrl'])
                && is_string($definition['tokenUrl'])
                && $definition['tokenUrl'] !== ''
                ? $definition['tokenUrl']
                : url('/oauth/token');

            unset($scheme['tokenUrl']);
            $scheme['flows'] = $this->buildOAuthFlows($tokenUrl);
        }

        return $scheme;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function buildOAuthFlows(string $tokenUrl): array
    {
        return [
            'clientCredentials' => [
                'tokenUrl' => $tokenUrl,
                'scopes' => new stdClass(),
            ],
        ];
    }
}
