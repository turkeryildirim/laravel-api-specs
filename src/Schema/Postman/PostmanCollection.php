<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Schema\Postman;

use stdClass;
use Turker\LaravelApiSpecs\Discovery\DiscoveryEngine;

class PostmanCollection
{
    private const DEFAULT_SCHEMA_URL = 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json';

    public function __construct(
        private readonly DiscoveryEngine $engine,
    ) {
    }

    /**
     * @return array{
     *     info: array{name: string, schema: string},
     *     item: list<array{name: string, item: list<array<string, mixed>>}>,
     *     variable: list<array<string, mixed>>
     * }
     */
    public function build(): array
    {
        $openApi = $this->engine->discoverOpenApi();
        $paths = $openApi['paths'];
        /** @var array<string, array<string, mixed>> $securitySchemes */
        $securitySchemes = array_filter(
            $openApi['components']['securitySchemes'] ?? [],
            static fn (mixed $scheme): bool => is_array($scheme),
        );

        /** @var array<string, array{name: string, item: list<array<string, mixed>>}> $taggedItems */
        $taggedItems = [];

        foreach ($paths as $uri => $methods) {
            foreach ($methods as $method => $operation) {
                $item = $this->buildItem($uri, $method, $operation, $securitySchemes);

                $tags = is_array($operation['tags'] ?? null) && $operation['tags'] !== []
                    ? $operation['tags']
                    : ['default'];
                $tag = is_string($tags[0] ?? null) ? $tags[0] : 'default';

                if (!isset($taggedItems[$tag])) {
                    $taggedItems[$tag] = [
                        'name' => $tag,
                        'item' => [],
                    ];
                }
                $taggedItems[$tag]['item'][] = $item;
            }
        }

        $rawBaseUrl = config('app.url', 'http://localhost') ?: 'http://localhost';
        $baseUrl = is_string($rawBaseUrl) ? $rawBaseUrl : 'http://localhost';

        $rawPostmanConfig = config('api-spec.postman', []);
        /** @var array<string, mixed> $postmanConfig */
        $postmanConfig = is_array($rawPostmanConfig) ? $rawPostmanConfig : [];
        $infoConfig = is_array($postmanConfig['info'] ?? null) ? $postmanConfig['info'] : [];

        $configName = is_string($infoConfig['name'] ?? null) ? $infoConfig['name'] : null;
        $appName = config('app.name', 'Laravel API');
        $appNameStr = is_string($appName) && $appName !== '' ? $appName : 'Laravel API';

        $schemaUrl = is_string($infoConfig['schema'] ?? null) && $infoConfig['schema'] !== ''
            ? $infoConfig['schema']
            : self::DEFAULT_SCHEMA_URL;

        return [
            'info' => [
                'name' => $configName === 'Laravel API Collection'
                    ? $appNameStr . ' API'
                    : ($configName ?? 'API Collection'),
                'schema' => $schemaUrl,
            ],
            'item' => array_values($taggedItems),
            'variable' => $this->resolveVariables($postmanConfig['variable'] ?? null, $baseUrl),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function resolveVariables(mixed $variables, string $baseUrl): array
    {
        if (!is_array($variables)) {
            return [['key' => 'base_url', 'value' => $baseUrl]];
        }

        $resolved = [];
        foreach ($variables as $variable) {
            if (!is_array($variable)) {
                continue;
            }

            if (
                ($variable['key'] ?? null) === 'base_url'
                && array_key_exists('value', $variable)
                && $variable['value'] === null
            ) {
                $variable['value'] = $baseUrl;
            }

            /** @var array<string, mixed> $variable */
            $resolved[] = $variable;
        }

        return $resolved;
    }

    /**
     * @param array<string, mixed> $operation
     * @param array<string, array<string, mixed>> $securitySchemes
     * @return array<string, mixed>
     */
    private function buildItem(string $uri, string $method, array $operation, array $securitySchemes = []): array
    {
        $baseUrl = '{{base_url}}';
        $parameters = is_array($operation['parameters'] ?? null) ? $operation['parameters'] : [];

        $pathParams = array_values(array_filter(
            $parameters,
            static fn (mixed $p): bool => is_array($p) && ($p['in'] ?? null) === 'path',
        ));

        $postmanUri = $pathParams !== []
            ? $this->replacePathParameters($uri, $pathParams)
            : $uri;

        $url = [
            'raw' => $baseUrl . $postmanUri,
            'host' => [$baseUrl],
            'path' => array_values(array_filter(
                explode('/', $postmanUri),
                static fn (string $segment): bool => $segment !== '',
            )),
        ];

        $queryParams = array_values(array_filter(
            $parameters,
            static fn (mixed $p): bool => is_array($p) && ($p['in'] ?? null) === 'query',
        ));
        if ($queryParams !== []) {
            $url['query'] = array_map(static fn (array $p): array => [
                'key' => $p['name'] ?? '',
                'value' => '',
                'description' => $p['description'] ?? '',
                'disabled' => !($p['required'] ?? false),
            ], $queryParams);
        }

        if ($pathParams !== []) {
            $url['variable'] = array_map(static fn (array $p): array => [
                'key' => $p['name'] ?? '',
                'value' => '',
            ], $pathParams);
        }

        $name = $operation['summary'] ?? $operation['operationId'] ?? $uri;
        $request = [
            'method' => strtoupper($method),
            'header' => [
                ['key' => 'Content-Type', 'value' => 'application/json'],
                ['key' => 'Accept', 'value' => 'application/json'],
            ],
            'url' => $url,
        ];

        $auth = $this->resolveAuth($operation['security'] ?? null, $securitySchemes);
        if ($auth !== null) {
            $request['auth'] = $auth;
        }

        $requestBody = is_array($operation['requestBody'] ?? null) ? $operation['requestBody'] : null;
        $content = is_array($requestBody['content'] ?? null) ? $requestBody['content'] : null;
        $jsonContent = is_array($content['application/json'] ?? null) ? $content['application/json'] : null;
        $schema = is_array($jsonContent['schema'] ?? null) ? $jsonContent['schema'] : null;

        if ($schema !== null) {
            $request['body'] = [
                'mode' => 'raw',
                'raw' => json_encode(
                    $this->generateExample($schema),
                    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
                ),
                'options' => ['raw' => ['language' => 'json']],
            ];
        }

        return [
            'name' => is_string($name) ? $name : $uri,
            'request' => $request,
            'response' => [],
        ];
    }

    /**
     * @param list<array<array-key, mixed>> $pathParams
     */
    private function replacePathParameters(string $uri, array $pathParams): string
    {
        foreach ($pathParams as $param) {
            $name = $param['name'] ?? null;
            if (!is_string($name) || $name === '') {
                continue;
            }

            $uri = str_replace(
                ['{' . $name . '}', '{' . $name . '?}'],
                ':' . $name,
                $uri,
            );
        }

        return $uri;
    }

    /**
     * @param array<string, mixed> $schema
     * @return array<string, mixed>|stdClass
     */
    private function generateExample(array $schema): array|stdClass
    {
        $type = $schema['type'] ?? 'object';

        if ($type === 'object') {
            $result = [];
            $props = $schema['properties'] ?? [];
            if (is_array($props)) {
                foreach ($props as $name => $prop) {
                    if (!is_array($prop)) {
                        continue;
                    }

                    $propType = $prop['type'] ?? 'string';
                    if (is_array($propType)) {
                        $nonNullTypes = array_values(array_filter(
                            $propType,
                            static fn (mixed $value): bool => is_string($value) && $value !== 'null',
                        ));
                        $propType = $nonNullTypes[0] ?? 'null';
                    }
                    if (array_key_exists('example', $prop)) {
                        $result[(string) $name] = $prop['example'];
                        continue;
                    }
                    $result[(string) $name] = match ($propType) {
                        'string' => ($prop['format'] ?? '') === 'email' ? 'user@example.com' : 'string',
                        'integer' => 0,
                        'number' => 0.0,
                        'boolean' => true,
                        'array' => [],
                        'object' => new stdClass(),
                        'null' => null,
                        default => 'string',
                    };
                }
            }

            return $result !== [] ? $result : new stdClass();
        }

        return new stdClass();
    }

    /**
     * @param array<string, array<string, mixed>> $securitySchemes
     * @return array<string, mixed>|null
     */
    private function resolveAuth(mixed $security, array $securitySchemes): ?array
    {
        if (!is_array($security) || $security === [] || $securitySchemes === []) {
            return null;
        }

        foreach ($security as $requirement) {
            if (!is_array($requirement)) {
                continue;
            }

            foreach ($requirement as $schemeName => $scopes) {
                if (!is_string($schemeName) || !isset($securitySchemes[$schemeName])) {
                    continue;
                }

                $auth = $this->mapSecuritySchemeToPostmanAuth($securitySchemes[$schemeName]);
                if ($auth !== null) {
                    return $auth;
                }
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $scheme
     * @return array<string, mixed>|null
     */
    private function mapSecuritySchemeToPostmanAuth(array $scheme): ?array
    {
        $type = $scheme['type'] ?? null;

        if ($type === 'http') {
            $httpScheme = strtolower(is_string($scheme['scheme'] ?? null) ? $scheme['scheme'] : '');

            if ($httpScheme === 'bearer') {
                return [
                    'type' => 'bearer',
                    'bearer' => [
                        ['key' => 'token', 'value' => '{{bearer_token}}', 'type' => 'string'],
                    ],
                ];
            }

            if ($httpScheme === 'basic') {
                return [
                    'type' => 'basic',
                    'basic' => [
                        ['key' => 'username', 'value' => '{{username}}', 'type' => 'string'],
                        ['key' => 'password', 'value' => '{{password}}', 'type' => 'string'],
                    ],
                ];
            }

            return null;
        }

        if ($type === 'apiKey') {
            $name = is_string($scheme['name'] ?? null) ? $scheme['name'] : '';
            $in = is_string($scheme['in'] ?? null) ? $scheme['in'] : 'header';

            return [
                'type' => 'apikey',
                'apikey' => [
                    ['key' => 'key', 'value' => $name, 'type' => 'string'],
                    ['key' => 'value', 'value' => '{{api_key}}', 'type' => 'string'],
                    ['key' => 'in', 'value' => $in, 'type' => 'string'],
                ],
            ];
        }

        if ($type === 'oauth2') {
            return [
                'type' => 'bearer',
                'bearer' => [
                    ['key' => 'token', 'value' => '{{oauth_token}}', 'type' => 'string'],
                ],
            ];
        }

        return null;
    }
}
