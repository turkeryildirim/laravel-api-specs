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
        $schemas = is_array($openApi['components']['schemas'] ?? null) ? $openApi['components']['schemas'] : [];
        $rootSecurity = $openApi['security'] ?? config('api-spec.openapi.security', []);

        /** @var array<string, array{name: string, item: list<array<string, mixed>>}> $taggedItems */
        $taggedItems = [];

        foreach ($paths as $uri => $methods) {
            foreach ($methods as $method => $operation) {
                $item = $this->buildItem($uri, $method, $operation, $securitySchemes, $schemas, $rootSecurity);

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
     * @param array<string, mixed> $schemas
     * @return array<string, mixed>
     */
    private function buildItem(
        string $uri,
        string $method,
        array $operation,
        array $securitySchemes = [],
        array $schemas = [],
        mixed $rootSecurity = [],
    ): array {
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
            $url['variable'] = array_map(static function (array $p): array {
                $variable = ['key' => $p['name'] ?? '', 'value' => ''];
                if (is_string($p['description'] ?? null) && $p['description'] !== '') {
                    $variable['description'] = $p['description'];
                }

                return $variable;
            }, $pathParams);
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

        foreach ($parameters as $parameter) {
            if (!is_array($parameter) || ($parameter['in'] ?? null) !== 'header') {
                continue;
            }
            $headerName = $parameter['name'] ?? null;
            if (
                !is_string($headerName)
                || in_array(strtolower($headerName), ['content-type', 'accept', 'authorization'], true)
            ) {
                continue;
            }
            $headerSchema = is_array($parameter['schema'] ?? null) ? $parameter['schema'] : [];
            $example = array_key_exists('example', $parameter)
                ? $parameter['example']
                : ($headerSchema['example'] ?? null);
            $request['header'][] = [
                'key' => $headerName,
                'value' => $this->formatHeaderExample($example),
                'description' => is_string($parameter['description'] ?? null) ? $parameter['description'] : '',
                'disabled' => !($parameter['required'] ?? false),
            ];
        }

        $security = array_key_exists('security', $operation) ? $operation['security'] : $rootSecurity;
        $request = $this->applySecurity($request, $security, $securitySchemes, $method, $uri);

        $requestBody = is_array($operation['requestBody'] ?? null) ? $operation['requestBody'] : null;
        $content = is_array($requestBody['content'] ?? null) ? $requestBody['content'] : null;
        $jsonContent = is_array($content['application/json'] ?? null) ? $content['application/json'] : null;
        $rawSchema = $jsonContent['schema'] ?? null;
        $schema = $rawSchema instanceof stdClass ? (array) $rawSchema : $rawSchema;
        if (!is_array($schema) && !is_bool($schema)) {
            $schema = null;
        }

        $hasExample = $jsonContent !== null && array_key_exists('example', $jsonContent);
        $exampleValue = $hasExample ? $jsonContent['example'] : null;
        if (!$hasExample && is_array($jsonContent['examples'] ?? null)) {
            foreach ($jsonContent['examples'] as $namedExample) {
                if (is_array($namedExample) && array_key_exists('value', $namedExample)) {
                    $hasExample = true;
                    $exampleValue = $namedExample['value'];
                    break;
                }
            }
            if (!$hasExample) {
                $this->engine->getReport()->addWarning('postman', "No inline example available for $method $uri");
            }
        }
        if ($jsonContent !== null && ($hasExample || $schema !== null)) {
            if ($hasExample) {
                $example = ['success' => true, 'value' => $exampleValue];
            } elseif (is_bool($schema)) {
                $example = ['success' => $schema, 'value' => new stdClass()];
            } else {
                $example = $this->generateExample($schema, $schemas, []);
            }
            if ($example['success']) {
                $request['body'] = [
                    'mode' => 'raw',
                    'raw' => json_encode(
                        $example['value'],
                        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
                    ),
                    'options' => ['raw' => ['language' => 'json']],
                ];
            } else {
                $this->engine->getReport()->addWarning(
                    'postman',
                    "Could not generate request example for $method $uri",
                );
            }
        }

        return [
            'name' => is_string($name) ? $name : $uri,
            'request' => $request,
            'response' => [],
        ];
    }

    private function formatHeaderExample(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_scalar($value)) {
            return (string) $value;
        }
        if (!is_array($value) && !$value instanceof stdClass) {
            return '';
        }
        $values = (array) $value;
        $isList = array_is_list($values) && !$value instanceof stdClass;
        $parts = [];
        foreach ($values as $key => $item) {
            if (!is_scalar($item)) {
                return '';
            }
            if (!$isList) {
                $parts[] = (string) $key;
            }
            $parts[] = is_bool($item) ? ($item ? 'true' : 'false') : (string) $item;
        }
        return implode(',', $parts);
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
     * @param array<string, mixed> $schemas
     * @param list<string> $references
     * @return array{success: bool, value: mixed}
     */
    private function generateExample(array $schema, array $schemas, array $references): array
    {
        if (array_key_exists('example', $schema)) {
            return ['success' => true, 'value' => $schema['example']];
        }

        $ref = $schema['$ref'] ?? null;
        if (is_string($ref)) {
            if (!str_starts_with($ref, '#/components/schemas/')) {
                return ['success' => false, 'value' => null];
            }
            $siblings = array_diff(array_keys($schema), [
                '$ref', 'title', 'description', 'summary', 'deprecated', 'readOnly', 'writeOnly',
            ]);
            if ($siblings !== []) {
                $this->engine->getReport()->addWarning('postman', "Cannot generate example for $ref with constraints");
                return ['success' => false, 'value' => null];
            }
            if (in_array($ref, $references, true)) {
                return ['success' => false, 'value' => null];
            }
            $segments = explode('/', rawurldecode(substr($ref, strlen('#/components/schemas/'))));
            $target = $schemas;
            foreach ($segments as $segment) {
                $segment = str_replace(['~1', '~0'], ['/', '~'], $segment);
                if ($target instanceof stdClass) {
                    $target = (array) $target;
                }
                if (!is_array($target) || !array_key_exists($segment, $target)) {
                    return ['success' => false, 'value' => null];
                }
                $target = $target[$segment];
            }
            if ($target === true) {
                return ['success' => true, 'value' => new stdClass()];
            }
            if ($target instanceof stdClass) {
                $target = (array) $target;
            }
            return is_array($target)
                ? $this->generateExample($target, $schemas, [...$references, $ref])
                : ['success' => false, 'value' => null];
        }

        if (is_array($schema['anyOf'] ?? null)) {
            $siblings = array_diff(array_keys($schema), ['anyOf', 'title', 'description', 'example']);
            if ($siblings !== []) {
                return ['success' => false, 'value' => null];
            }
            foreach ($schema['anyOf'] as $branch) {
                if (is_array($branch)) {
                    $example = $this->generateExample($branch, $schemas, $references);
                    if ($example['success']) {
                        return $example;
                    }
                }
            }
            return ['success' => false, 'value' => null];
        }

        if (is_array($schema['oneOf'] ?? null)) {
            foreach ($schema['oneOf'] as $branch) {
                if (!is_array($branch)) {
                    continue;
                }
                $candidate = $this->generateExample($branch, $schemas, $references);
                if (!$candidate['success']) {
                    continue;
                }
                $matches = 0;
                foreach ($schema['oneOf'] as $alternative) {
                    if (!is_array($alternative)) {
                        return ['success' => false, 'value' => null];
                    }
                    $match = $this->matchesExample($candidate['value'], $alternative, $schemas, 0);
                    if ($match === null) {
                        return ['success' => false, 'value' => null];
                    }
                    $matches += (int) $match;
                }
                $outer = $schema;
                unset($outer['oneOf']);
                if ($matches === 1 && $this->matchesExample($candidate['value'], $outer, $schemas, 0) === true) {
                    return $candidate;
                }
            }
            return ['success' => false, 'value' => null];
        }

        if (is_array($schema['allOf'] ?? null)) {
            $result = [];
            foreach ($schema['allOf'] as $branch) {
                if (!is_array($branch)) {
                    return ['success' => false, 'value' => null];
                }
                $example = $this->generateExample($branch, $schemas, $references);
                $value = $example['value'] instanceof stdClass ? (array) $example['value'] : $example['value'];
                if (!$example['success'] || !is_array($value) || ($value !== [] && array_is_list($value))) {
                    return ['success' => false, 'value' => null];
                }
                foreach ($value as $key => $item) {
                    if (array_key_exists($key, $result) && $result[$key] !== $item) {
                        return ['success' => false, 'value' => null];
                    }
                    $result[$key] = $item;
                }
            }
            $result = $result !== [] ? $result : new stdClass();
            foreach ($schema['allOf'] as $branch) {
                if ($this->matchesExample($result, $branch, $schemas, 0) !== true) {
                    return ['success' => false, 'value' => null];
                }
            }
            $outer = $schema;
            unset($outer['allOf']);
            if ($this->matchesExample($result, $outer, $schemas, 0) !== true) {
                return ['success' => false, 'value' => null];
            }
            return ['success' => true, 'value' => $result];
        }

        if (array_key_exists('const', $schema)) {
            return ['success' => true, 'value' => $schema['const']];
        }

        if (is_array($schema['enum'] ?? null) && $schema['enum'] !== []) {
            return ['success' => true, 'value' => reset($schema['enum'])];
        }

        $type = $schema['type'] ?? 'object';
        if (is_array($type)) {
            $types = array_values(array_filter(
                $type,
                static fn (mixed $value): bool => is_string($value) && $value !== 'null',
            ));
            $type = $types[0] ?? 'null';
        }

        if ($type === 'object') {
            $result = [];
            $props = $schema['properties'] ?? [];
            if (is_array($props)) {
                foreach ($props as $name => $prop) {
                    if (!is_array($prop)) {
                        continue;
                    }

                    $example = $this->generateExample($prop, $schemas, $references);
                    if (!$example['success']) {
                        $required = is_array($schema['required'] ?? null) ? $schema['required'] : [];
                        if (in_array($name, $required, true)) {
                            return ['success' => false, 'value' => null];
                        }
                        continue;
                    }
                    $result[(string) $name] = $example['value'];
                }
            }

            return ['success' => true, 'value' => $result !== [] ? $result : new stdClass()];
        }

        if ($type === 'array' && is_int($schema['minItems'] ?? null) && $schema['minItems'] > 0) {
            if ($schema['minItems'] > 10 || !is_array($schema['items'] ?? null)) {
                return ['success' => false, 'value' => null];
            }
            $item = $this->generateExample($schema['items'], $schemas, $references);
            return $item['success']
                ? ['success' => true, 'value' => array_fill(0, $schema['minItems'], $item['value'])]
                : $item;
        }

        $value = match ($type) {
            'string' => ($schema['format'] ?? '') === 'email' ? 'user@example.com' : 'string',
            'integer' => 0,
            'number' => 0.0,
            'boolean' => true,
            'array' => [],
            'null' => null,
            default => 'string',
        };

        return ['success' => true, 'value' => $value];
    }

    /**
     * Returns null when this limited validator cannot determine whether an example matches.
     *
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $schemas
     */
    private function matchesExample(mixed $value, array $schema, array $schemas, int $depth): ?bool
    {
        if ($depth > 30) {
            return null;
        }
        $supported = ['type', 'properties', 'required', 'enum', 'const', '$ref', 'title', 'description', 'example'];
        if (array_diff(array_keys($schema), $supported) !== []) {
            return null;
        }
        if (is_string($schema['$ref'] ?? null)) {
            $ref = $schema['$ref'];
            if (!str_starts_with($ref, '#/components/schemas/')) {
                return null;
            }
            $target = $schemas;
            foreach (explode('/', rawurldecode(substr($ref, strlen('#/components/schemas/')))) as $part) {
                $part = str_replace(['~1', '~0'], ['/', '~'], $part);
                if ($target instanceof stdClass) {
                    $target = (array) $target;
                }
                if (!is_array($target) || !array_key_exists($part, $target)) {
                    return null;
                }
                $target = $target[$part];
            }
            if (is_bool($target)) {
                if (!$target) {
                    return false;
                }
            } else {
                $target = $target instanceof stdClass ? (array) $target : $target;
                if (!is_array($target)) {
                    return null;
                }
                $match = $this->matchesExample($value, $target, $schemas, $depth + 1);
                if ($match !== true) {
                    return $match;
                }
            }
            unset($schema['$ref']);
        }

        if (isset($schema['type'])) {
            $types = is_array($schema['type']) ? $schema['type'] : [$schema['type']];
            $actualType = match (true) {
                $value instanceof stdClass => 'object',
                is_array($value) => array_is_list($value) ? 'array' : 'object',
                is_string($value) => 'string',
                is_int($value) => 'integer',
                is_float($value) => 'number',
                is_bool($value) => 'boolean',
                $value === null => 'null',
                default => '',
            };
            if (
                !in_array($actualType, $types, true)
                && !($actualType === 'integer' && in_array('number', $types, true))
            ) {
                return false;
            }
        }
        if (array_key_exists('const', $schema) && !$this->sameJsonValue($value, $schema['const'])) {
            return false;
        }
        if (is_array($schema['enum'] ?? null)) {
            $found = false;
            foreach ($schema['enum'] as $option) {
                if ($this->sameJsonValue($value, $option)) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                return false;
            }
        }
        $object = $value instanceof stdClass ? (array) $value : $value;
        if (is_array($object) && (!array_is_list($object) || $value instanceof stdClass)) {
            foreach (is_array($schema['required'] ?? null) ? $schema['required'] : [] as $name) {
                if (!is_string($name) || !array_key_exists($name, $object)) {
                    return false;
                }
            }
            foreach (is_array($schema['properties'] ?? null) ? $schema['properties'] : [] as $name => $property) {
                if (array_key_exists($name, $object)) {
                    if (!is_array($property)) {
                        return null;
                    }
                    $match = $this->matchesExample($object[$name], $property, $schemas, $depth + 1);
                    if ($match !== true) {
                        return $match;
                    }
                }
            }
        }
        return true;
    }

    private function sameJsonValue(mixed $left, mixed $right): bool
    {
        if ((is_int($left) || is_float($left)) && (is_int($right) || is_float($right))) {
            return $left == $right;
        }
        if ($left instanceof stdClass || $right instanceof stdClass) {
            $leftObject = $left instanceof stdClass || (is_array($left) && $left !== [] && !array_is_list($left));
            $rightObject = $right instanceof stdClass || (is_array($right) && $right !== [] && !array_is_list($right));
            if (!$leftObject || !$rightObject) {
                return false;
            }
            $left = (array) $left;
            $right = (array) $right;
        }
        if (is_array($left) && is_array($right)) {
            if (count($left) !== count($right) || array_is_list($left) !== array_is_list($right)) {
                return false;
            }
            foreach ($left as $key => $item) {
                if (!array_key_exists($key, $right) || !$this->sameJsonValue($item, $right[$key])) {
                    return false;
                }
            }
            return true;
        }
        return $left === $right;
    }

    /**
     * @param array<string, mixed> $request
     * @param array<string, array<string, mixed>> $securitySchemes
     * @return array<string, mixed>
     */
    private function applySecurity(
        array $request,
        mixed $security,
        array $securitySchemes,
        string $method,
        string $uri,
    ): array {
        if (!is_array($security) || $security === []) {
            return $request;
        }

        foreach ($security as $requirement) {
            if ($requirement instanceof stdClass) {
                $requirement = (array) $requirement;
            }
            if (!is_array($requirement)) {
                continue;
            }
            $candidate = $this->applySecurityRequirement($request, $requirement, $securitySchemes);
            if ($candidate !== null) {
                return $candidate;
            }
        }

        $this->engine->getReport()->addWarning('postman', "Cannot represent security requirements for $method $uri");
        return $request;
    }

    /**
     * @param array<string, mixed> $request
     * @param array<array-key, mixed> $requirement
     * @param array<string, array<string, mixed>> $schemes
     * @return array<string, mixed>|null
     */
    private function applySecurityRequirement(array $request, array $requirement, array $schemes): ?array
    {
        $primary = null;
        $primaryKey = null;
        $keys = [];
        foreach ($requirement as $schemeName => $scopes) {
            $schemeName = (string) $schemeName;
            $scheme = $schemes[$schemeName] ?? null;
            if (!is_array($scheme) || !is_array($scopes)) {
                return null;
            }
            if (($scheme['type'] ?? null) === 'apiKey') {
                $name = $scheme['name'] ?? null;
                $in = $scheme['in'] ?? 'header';
                if (!is_string($name) || $name === '' || !in_array($in, ['header', 'query'], true)) {
                    return null;
                }
                $keys[] = ['scheme' => $scheme, 'name' => $name, 'in' => $in, 'id' => $schemeName];
                continue;
            }
            $auth = $this->mapSecuritySchemeToPostmanAuth($scheme);
            if ($auth === null || $primary !== null) {
                return null;
            }
            $primary = $auth;
        }

        if ($primary === null && $keys !== []) {
            $first = array_shift($keys);
            $primaryKey = $first;
            $primary = $this->mapSecuritySchemeToPostmanAuth($first['scheme']);
        }
        if ($primary !== null) {
            $request['auth'] = $primary;
        }

        $headers = is_array($request['header'] ?? null) ? $request['header'] : [];
        $url = is_array($request['url'] ?? null) ? $request['url'] : [];
        $query = is_array($url['query'] ?? null) ? $url['query'] : [];
        if ($primaryKey !== null) {
            $entries = $primaryKey['in'] === 'header' ? $headers : $query;
            foreach ($entries as $entry) {
                $existing = is_array($entry) && is_string($entry['key'] ?? null) ? $entry['key'] : '';
                $sameName = $primaryKey['in'] === 'header'
                    ? strcasecmp($existing, $primaryKey['name']) === 0
                    : $existing === $primaryKey['name'];
                if ($sameName) {
                    return null;
                }
            }
        }
        foreach ($keys as $key) {
            $name = $key['name'];
            if ($primaryKey !== null && $primaryKey['in'] === $key['in']) {
                $sameName = $key['in'] === 'header'
                    ? strcasecmp($primaryKey['name'], $name) === 0
                    : $primaryKey['name'] === $name;
                if ($sameName) {
                    return null;
                }
            }
            $entries = $key['in'] === 'header' ? $headers : $query;
            foreach ($entries as $entry) {
                $existing = is_array($entry) && is_string($entry['key'] ?? null) ? $entry['key'] : '';
                if ($key['in'] === 'header' ? strcasecmp($existing, $name) === 0 : $existing === $name) {
                    return null;
                }
            }
            if (
                $key['in'] === 'header' && strtolower($name) === 'authorization'
                && $primary !== null && $primaryKey === null
            ) {
                return null;
            }
            $entry = ['key' => $name, 'value' => '{{api_key_' . $key['id'] . '}}'];
            if ($key['in'] === 'header') {
                $headers[] = $entry;
            } else {
                $query[] = $entry;
            }
        }
        $request['header'] = $headers;
        if ($query !== []) {
            $url['query'] = $query;
        }
        $request['url'] = $url;
        return $request;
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
