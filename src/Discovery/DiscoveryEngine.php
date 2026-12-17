<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Discovery;

use Closure;
use Illuminate\Contracts\Routing\Registrar;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Routing\ResponseFactory;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionFunction;
use ReflectionMethod;
use ReflectionParameter;
use stdClass;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;
use Turker\LaravelApiSpecs\AST\ResourceParser;
use Turker\LaravelApiSpecs\AST\ResponseMacroParser;
use Turker\LaravelApiSpecs\Attributes\ApiResponse as ApiResponseAttribute;
use Turker\LaravelApiSpecs\Attributes\HeaderParameter;
use Turker\LaravelApiSpecs\Attributes\Operation;
use Turker\LaravelApiSpecs\Attributes\QueryParameter;
use Turker\LaravelApiSpecs\Attributes\RequestBody;
use Turker\LaravelApiSpecs\Attributes\Response as ResponseAttribute;
use Turker\LaravelApiSpecs\Report\DiscoveryReport;

class DiscoveryEngine
{
    private DiscoveryReport $report;
    private RouteDiscovery $routeDiscovery;
    private FormRequestDiscovery $formRequestDiscovery;
    private ModelDiscovery $modelDiscovery;
    private MiddlewareDiscovery $middlewareDiscovery;
    private EventDiscovery $eventDiscovery;
    private ResourceParser $resourceParser;
    private ResponseMacroParser $macroParser;
    private ClassFileScanner $scanner;
    private SchemaRegistry $schemaRegistry;
    private ResponseTemplateRegistry $responseTemplates;
    private bool $autoDiscoveryEnabled;

    /** @var array<string, mixed>|null */
    private ?array $scanConfig;

    /** @var array<string, array<string, mixed>> */
    private array $responseMacros;

    /** @var list<array<string, mixed>> */
    private array $sharedResponses;

    /** @var array<string, list<array{macro: string, status: int|null, data: array<string, mixed>}>> */
    private array $macroCalls = [];

    /**
     * @param array<string, mixed>|null $scanConfig
     * @param array<string, mixed>|null $responseMacros
     * @param list<array<string, mixed>>|null $sharedResponses
     */
    public function __construct(
        Registrar $router,
        ?bool $autoDiscoveryEnabled = null,
        ?array $scanConfig = null,
        ?DiscoveryReport $report = null,
        ?RouteDiscovery $routeDiscovery = null,
        ?FormRequestDiscovery $formRequestDiscovery = null,
        ?ModelDiscovery $modelDiscovery = null,
        ?MiddlewareDiscovery $middlewareDiscovery = null,
        ?EventDiscovery $eventDiscovery = null,
        ?ResourceParser $resourceParser = null,
        ?ClassFileScanner $scanner = null,
        ?array $responseMacros = null,
        ?array $sharedResponses = null,
        ?ResponseMacroParser $macroParser = null,
    ) {
        $this->autoDiscoveryEnabled = $autoDiscoveryEnabled ?? $this->resolveAutoDiscoveryEnabled();
        $this->scanConfig = $scanConfig;
        $this->scanner = $scanner ?? new ClassFileScanner();
        $this->report = $report ?? new DiscoveryReport();
        $this->routeDiscovery = $routeDiscovery ?? new RouteDiscovery(
            $router,
            $this->report,
            autoDiscoveryEnabled: $this->autoDiscoveryEnabled,
        );
        $this->formRequestDiscovery = $formRequestDiscovery ?? new FormRequestDiscovery($this->report);
        $this->modelDiscovery = $modelDiscovery ?? new ModelDiscovery($this->report, $this->scanner);
        $this->middlewareDiscovery = $middlewareDiscovery ?? new MiddlewareDiscovery();
        $this->eventDiscovery = $eventDiscovery ?? new EventDiscovery($this->report, $this->scanner);
        $this->resourceParser = $resourceParser ?? new ResourceParser();
        $this->macroParser = $macroParser ?? new ResponseMacroParser();
        $this->schemaRegistry = new SchemaRegistry(
            $this->report,
            $this->scanner,
            $this->modelDiscovery,
            $this->resourceParser,
            $this->formRequestDiscovery,
        );
        $this->responseTemplates = new ResponseTemplateRegistry(
            $this->report,
            $this->scanner,
            $this->schemaRegistry,
        );
        $this->sharedResponses = array_values(array_filter(
            $sharedResponses ?? $this->resolveSharedResponses(),
            static fn (array $entry): bool => is_int($entry['status'] ?? null),
        ));
        $this->responseMacros = $this->normalizeResponseMacros($responseMacros ?? $this->resolveResponseMacros());
    }

    public function getReport(): DiscoveryReport
    {
        return $this->report;
    }

    /**
     * @return array{
     *     paths: array<string, array<string, array<string, mixed>>>,
     *     components: array<string, array<string, mixed>>,
     *     security?: array<array-key, mixed>
     * }
     */
    public function discoverOpenApi(): array
    {
        $routes = $this->routeDiscovery->discover();
        // ApiResponse attributes resolve during path building, so definitions must be collected first.
        $this->collectSchemaDefinitions($routes);
        $paths = $this->buildPaths($routes);
        $components = $this->buildComponents($routes);

        $securitySchemes = $this->middlewareDiscovery->getSecuritySchemes();
        if ($securitySchemes !== []) {
            $components['securitySchemes'] = $securitySchemes;
        }

        $components = $this->mergeConfiguredComponents($components);
        $this->checkComponentReferences($paths, $components);
        $this->checkComponentReferences($components, $components);

        try {
            $rootSecurity = config('api-spec.openapi.security', []);
        } catch (Throwable) {
            $rootSecurity = [];
        }
        if (is_array($rootSecurity)) {
            $rootSecurity = $this->normalizeSecurity($rootSecurity);
            $this->checkSecurityRequirements($rootSecurity, $components);
        } else {
            $rootSecurity = [];
        }
        foreach ($paths as $methods) {
            foreach ($methods as $operation) {
                if (is_array($operation['security'] ?? null)) {
                    $this->checkSecurityRequirements($operation['security'], $components);
                }
            }
        }

        return [
            'paths' => $paths,
            'components' => $components,
            'security' => $rootSecurity,
        ];
    }

    /**
     * @param array<string, array<string, mixed>> $components
     * @return array<string, array<string, mixed>>
     */
    private function mergeConfiguredComponents(array $components): array
    {
        try {
            $configured = config('api-spec.openapi.components', []);
        } catch (Throwable) {
            return $components;
        }
        if (!is_array($configured)) {
            $this->report->addWarning('components', 'Configured components must be an array');
            return $components;
        }

        foreach ($configured as $category => $entries) {
            if (!in_array($category, ['schemas', 'securitySchemes'], true) || !is_array($entries)) {
                $this->report->addWarning('components', "Unsupported or invalid component category: $category");
                continue;
            }
            foreach ($entries as $name => $definition) {
                $name = (string) $name;
                if (preg_match('/^[a-zA-Z0-9._-]+$/D', $name) !== 1) {
                    $this->report->addWarning('components', "Invalid component name: $name");
                    continue;
                }
                if (
                    !is_array($definition) && !$definition instanceof stdClass
                    && !($category === 'schemas' && is_bool($definition))
                ) {
                    $this->report->addWarning('components', "Invalid component definition: $category/$name");
                    continue;
                }
                if (isset($components[$category][$name])) {
                    $this->report->addWarning('components', "Configured component overrides $category/$name");
                }
                $components[$category][$name] = $definition;
            }
        }
        return $components;
    }

    /**
     * @param array<array-key, mixed> $node
     * @param array<string, array<string, mixed>> $components
     */
    private function checkComponentReferences(array $node, array $components): void
    {
        $ref = $node['$ref'] ?? null;
        if (is_string($ref) && str_starts_with($ref, '#/components/')) {
            $segments = explode('/', rawurldecode(substr($ref, strlen('#/components/'))));
            $current = $components;
            foreach ($segments as $segment) {
                $segment = str_replace(['~1', '~0'], ['/', '~'], $segment);
                if ($current instanceof stdClass) {
                    $current = (array) $current;
                }
                if (!is_array($current) || !array_key_exists($segment, $current)) {
                    $this->report->addWarning('components', "Unresolved component reference: $ref");
                    break;
                }
                $current = $current[$segment];
            }
        }
        foreach ($node as $value) {
            if ($value instanceof stdClass) {
                $value = (array) $value;
            }
            if (is_array($value)) {
                $this->checkComponentReferences($value, $components);
            }
        }
    }

    /**
     * @return array{
     *     channels: array<string, array<string, mixed>>,
     *     operations: array<string, array<string, mixed>>
     * }
     */
    public function discoverAsyncApi(): array
    {
        $scanDirs = $this->getScanConfig();

        $eventsDirs = $this->normalizeDirectories($scanDirs['events'] ?? [$this->defaultAppPath('Events')]);
        $observersDirs = $this->normalizeDirectories(
            $scanDirs['observers'] ?? [$this->defaultAppPath('Observers')]
        );

        $channels = $this->eventDiscovery->discover(
            array_merge($eventsDirs, $observersDirs),
            $this->autoDiscoveryEnabled,
        );

        $operations = [];
        foreach ($channels as $channelId => $channel) {
            $messages = is_array($channel['messages'] ?? null) ? $channel['messages'] : [];
            $hasMultipleMessages = count($messages) > 1;
            $action = is_string($channel['action'] ?? null) ? $channel['action'] : 'receive';

            foreach ($messages as $messageId => $message) {
                $operationKey = $this->resolveAsyncOperationKey(
                    $channelId,
                    (string) $messageId,
                    $hasMultipleMessages,
                    $operations,
                );
                $summary = is_array($message) ? ($message['summary'] ?? null) : null;

                $operations[$operationKey] = [
                    'action' => $action,
                    'channel' => ['$ref' => '#/channels/' . $channelId],
                    'summary' => $summary,
                    'messages' => [['$ref' => '#/channels/' . $channelId . '/messages/' . $messageId]],
                ];
            }
        }

        return [
            'channels' => $channels,
            'operations' => $operations,
        ];
    }

    /**
     * @param list<array<string, mixed>> $routes
     * @return array<string, array<string, array<string, mixed>>>
     */
    private function buildPaths(array $routes): array
    {
        $paths = [];
        /** @var array<string, true> $usedOperationIds */
        $usedOperationIds = [];

        foreach ($routes as $routeInfo) {
            $uri = is_string($routeInfo['uri'] ?? null) ? $routeInfo['uri'] : '/';
            $methods = is_array($routeInfo['methods'] ?? null) ? $routeInfo['methods'] : [];
            $hasMultipleMethods = count($methods) > 1;

            foreach ($methods as $method) {
                if (!is_string($method) || $method === '') {
                    continue;
                }

                $baseOperationId = is_string($routeInfo['operation_id'] ?? null)
                    ? $routeInfo['operation_id']
                    : null;
                $operationId = $this->resolveOperationId(
                    $baseOperationId,
                    $method,
                    $hasMultipleMethods,
                    $usedOperationIds,
                );

                $operation = $this->buildOperation($routeInfo, $method, $operationId);
                $paths[$uri][strtolower($method)] = $operation;
            }
        }

        return $paths;
    }

    /**
     * @param array<string, true> $usedOperationIds
     */
    private function resolveOperationId(
        ?string $baseOperationId,
        string $method,
        bool $hasMultipleMethods,
        array &$usedOperationIds,
    ): ?string {
        if ($baseOperationId === null || $baseOperationId === '') {
            return null;
        }

        $candidate = $hasMultipleMethods
            ? $baseOperationId . '.' . strtolower($method)
            : $baseOperationId;

        if (!isset($usedOperationIds[$candidate])) {
            $usedOperationIds[$candidate] = true;

            return $candidate;
        }

        $suffix = 2;
        while (isset($usedOperationIds[$candidate . '.' . $suffix])) {
            $suffix++;
        }

        $unique = $candidate . '.' . $suffix;
        $usedOperationIds[$unique] = true;

        return $unique;
    }

    /**
     * @param array<string, array<string, mixed>> $operations
     */
    private function resolveAsyncOperationKey(
        string $channelId,
        string $messageId,
        bool $hasMultipleMessages,
        array $operations,
    ): string {
        $baseKey = $hasMultipleMessages
            ? 'on' . ucfirst($channelId) . ucfirst($messageId)
            : 'on' . ucfirst($channelId);

        if (!isset($operations[$baseKey])) {
            return $baseKey;
        }

        $suffix = 2;
        while (isset($operations[$baseKey . $suffix])) {
            $suffix++;
        }

        return $baseKey . $suffix;
    }

    /**
     * @param array<string, mixed> $routeInfo
     * @return array<string, mixed>
     */
    private function buildOperation(array $routeInfo, string $method, ?string $operationId): array
    {
        $operation = [
            'operationId' => $operationId,
            'tags' => is_array($routeInfo['tags'] ?? null) ? $routeInfo['tags'] : [],
        ];

        if (!empty($routeInfo['summary'])) {
            $operation['summary'] = $routeInfo['summary'];
        }
        if (!empty($routeInfo['description'])) {
            $operation['description'] = $routeInfo['description'];
        }
        if (!empty($routeInfo['deprecated'])) {
            $operation['deprecated'] = true;
        }

        $routeParams = is_array($routeInfo['parameters'] ?? null) ? $routeInfo['parameters'] : [];
        $queryParams = $this->extractQueryParams($routeInfo);
        $allParams = array_merge($routeParams, $queryParams, $this->extractHeaderParams($routeInfo));

        if ($allParams !== []) {
            $operation['parameters'] = $allParams;
        }

        $formRequest = is_string($routeInfo['form_request'] ?? null) ? $routeInfo['form_request'] : null;
        $isBodyMethod = in_array($method, ['POST', 'PUT', 'PATCH'], true);
        $explicitBody = $this->getRequestBody($routeInfo);

        if ($explicitBody !== null) {
            if ($explicitBody !== []) {
                $operation['requestBody'] = $explicitBody;
            }
        } elseif ($this->autoDiscoveryEnabled && $isBodyMethod && $formRequest !== null && $formRequest !== '') {
            $schema = $this->formRequestDiscovery->discover($formRequest);
            if ($schema !== null) {
                $operation['requestBody'] = [
                    'required' => true,
                    'content' => [
                        'application/json' => [
                            'schema' => $schema,
                        ],
                    ],
                ];
            }
        } elseif ($this->autoDiscoveryEnabled && $isBodyMethod && ($formRequest === null || $formRequest === '')) {
            $uri = is_string($routeInfo['uri'] ?? null) ? $routeInfo['uri'] : '';
            $controller = is_string($routeInfo['controller'] ?? null) ? $routeInfo['controller'] : '';
            $actionMethod = is_string($routeInfo['method'] ?? null) ? $routeInfo['method'] : '';
            $this->report->addWarning(
                'request_body',
                "No FormRequest for $method $uri ($controller::$actionMethod)",
            );
        }

        $operation['responses'] = $this->buildResponses($routeInfo, $method);
        if (
            $this->sharedResponses !== []
            && $this->getResponseAttributes($routeInfo) === []
            && $this->getApiResponseReflections($routeInfo) === []
        ) {
            $operation['responses'] = $this->addSharedResponses(
                $operation['responses'],
                $routeInfo,
                $method,
                isset($operation['requestBody']),
            );
        }

        $middleware = is_array($routeInfo['middleware'] ?? null) ? $routeInfo['middleware'] : [];
        $reflection = $this->reflectControllerMethod($routeInfo);
        $operationAttributes = $reflection?->getAttributes(Operation::class) ?? [];
        $explicitSecurity = $operationAttributes !== [] ? $operationAttributes[0]->newInstance()->security : null;
        $security = $this->autoDiscoveryEnabled
            ? $this->middlewareDiscovery->discoverSecurity($middleware)
            : [];
        $operation = array_filter($operation, static fn (mixed $v): bool => $v !== null && $v !== []);
        if ($explicitSecurity !== null) {
            $operation['security'] = $this->normalizeSecurity($explicitSecurity);
        } elseif ($security !== []) {
            $operation['security'] = $security;
        }

        return $operation;
    }

    /**
     * @param array<array-key, mixed> $security
     * @return array<array-key, mixed>
     */
    private function normalizeSecurity(array $security): array
    {
        if (!array_is_list($security)) {
            $this->report->addWarning('security', 'Security requirements must be a list');
            return $security;
        }
        return array_map(
            static fn (mixed $item): mixed => is_array($item) && array_is_list($item) ? (object) $item : $item,
            $security,
        );
    }

    /**
     * @param array<array-key, mixed> $security
     * @param array<string, array<string, mixed>> $components
     */
    private function checkSecurityRequirements(array $security, array $components): void
    {
        $schemes = $components['securitySchemes'] ?? [];
        foreach ($security as $requirement) {
            if ($requirement instanceof stdClass) {
                $requirement = (array) $requirement;
            }
            if (!is_array($requirement)) {
                $this->report->addWarning('security', 'Invalid security requirement');
                continue;
            }
            foreach ($requirement as $name => $scopes) {
                $name = (string) $name;
                if (!array_key_exists($name, $schemes)) {
                    $this->report->addWarning('security', "Unknown security scheme: $name");
                }
                if (!is_array($scopes) || !array_is_list($scopes)) {
                    $this->report->addWarning('security', "Invalid security scopes for: $name");
                } elseif (count(array_filter($scopes, 'is_string')) !== count($scopes)) {
                    $this->report->addWarning('security', "Invalid security scopes for: $name");
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $routeInfo
     * @return array<string, mixed>|null
     */
    private function getRequestBody(array $routeInfo): ?array
    {
        $reflection = $this->reflectControllerMethod($routeInfo);
        if ($reflection === null) {
            return null;
        }
        $attributes = $reflection->getAttributes(RequestBody::class);
        if ($attributes === []) {
            return null;
        }
        if (count($attributes) > 1) {
            $this->report->addWarning('request_body', 'Multiple RequestBody attributes found; using the first');
        }
        $body = $attributes[0]->newInstance();
        if ($body->content === []) {
            $this->report->addWarning('request_body', 'RequestBody content must not be empty');
            return [];
        }
        $content = $body->content;
        foreach ($content as $mediaType => $media) {
            if (!is_string($mediaType) || $mediaType === '' || !is_array($media)) {
                $this->report->addWarning('request_body', 'RequestBody content contains an invalid media type');
                return [];
            }
            if ($media === []) {
                $content[$mediaType] = new stdClass();
            } elseif (($media['schema'] ?? null) === []) {
                $content[$mediaType]['schema'] = new stdClass();
            }
        }
        $result = ['content' => $content, 'required' => $body->required];
        if ($body->description !== null) {
            $result['description'] = $body->description;
        }
        return $result;
    }

    /**
     * @param array<string, mixed> $routeInfo
     * @return array<int|string, array<string, mixed>>
     */
    private function buildResponses(array $routeInfo, string $method): array
    {
        $explicitResponses = $this->getExplicitResponses($routeInfo);
        $apiResponses = $this->getApiResponses($routeInfo);
        if ($explicitResponses !== [] || $apiResponses !== []) {
            // Response attributes win over ApiResponse attributes when both declare the same status.
            return array_replace($apiResponses, $explicitResponses);
        }

        $macroResponses = $this->buildMacroResponses($routeInfo);
        $hasSuccessMacro = false;
        foreach (array_keys($macroResponses) as $status) {
            $hasSuccessMacro = $hasSuccessMacro || (int) $status < 400;
        }
        if ($hasSuccessMacro) {
            return $macroResponses;
        }

        return $this->buildDefaultResponses($routeInfo, $method) + $macroResponses;
    }

    /**
     * @param array<string, mixed> $routeInfo
     * @return array<int|string, array<string, mixed>>
     */
    private function buildDefaultResponses(array $routeInfo, string $method): array
    {
        $crudSemantics = is_array($routeInfo['crud_semantics'] ?? null) ? $routeInfo['crud_semantics'] : [];
        $rawStatus = $crudSemantics['success_status'] ?? 200;
        $successStatus = is_int($rawStatus) ? $rawStatus : 200;

        if ($successStatus === 204) {
            return ['204' => ['description' => 'No content']];
        }

        $returnType = is_string($routeInfo['return_type'] ?? null) ? $routeInfo['return_type'] : null;
        $statusKey = (string) $successStatus;
        $responses = [];

        if ($returnType !== null && is_subclass_of($returnType, ResourceCollection::class)) {
            $resourceSchema = $this->parseResourceReturnType($returnType);
            $responses[$statusKey] = [
                'description' => 'Success',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => 'object',
                            'properties' => [
                                'data' => [
                                    'type' => 'array',
                                    'items' => $resourceSchema ?? new stdClass(),
                                ],
                            ],
                        ],
                    ],
                ],
            ];
        } elseif ($returnType !== null && is_subclass_of($returnType, JsonResource::class)) {
            $resourceSchema = $this->parseResourceReturnType($returnType);
            $responses[$statusKey] = [
                'description' => 'Success',
                'content' => [
                    'application/json' => [
                        'schema' => $resourceSchema ?? new stdClass(),
                    ],
                ],
            ];
        } else {
            $responses[$statusKey] = ['description' => 'Success'];
            if ($this->autoDiscoveryEnabled) {
                $uri = is_string($routeInfo['uri'] ?? null) ? $routeInfo['uri'] : '';
                $controller = is_string($routeInfo['controller'] ?? null) ? $routeInfo['controller'] : '';
                $actionMethod = is_string($routeInfo['method'] ?? null) ? $routeInfo['method'] : '';
                $this->report->addWarning(
                    'response',
                    "No JsonResource return type for $method $uri ($controller::$actionMethod)",
                );
            }
        }

        return $responses;
    }

    /**
     * Same status from several calls: distinct schemas are combined with oneOf.
     *
     * @param array<string, mixed> $routeInfo
     * @return array<int|string, array<string, mixed>>
     */
    private function buildMacroResponses(array $routeInfo): array
    {
        $macros = $this->activeMacros();
        $schemas = [];
        foreach ($this->macroCallsFor($routeInfo) as $call) {
            $status = $call['status'];
            if ($status === null || $status < 100 || $status > 599) {
                continue;
            }

            $macro = $macros[$call['macro']] ?? null;
            if ($macro === null) {
                continue;
            }
            $schema = $this->buildMacroSchema($macro, $call['data']);
            $key = (string) $status;
            $known = array_map(
                static fn (mixed $item): string => json_encode($item, JSON_THROW_ON_ERROR),
                $schemas[$key] ?? [],
            );
            if (!in_array(json_encode($schema, JSON_THROW_ON_ERROR), $known, true)) {
                $schemas[$key][] = $schema;
            }
        }

        ksort($schemas, SORT_NUMERIC);
        $responses = [];
        foreach ($schemas as $key => $variants) {
            $schema = count($variants) === 1 ? $variants[0] : ['oneOf' => $variants];
            $responses[(string) $key] = [
                'description' => (int) $key < 400
                    ? 'Success'
                    : (SymfonyResponse::$statusTexts[(int) $key] ?? 'Error'),
                'content' => ['application/json' => ['schema' => $schema]],
            ];
        }

        return $responses;
    }

    /**
     * @param array<string, mixed> $routeInfo
     * @return list<array{macro: string, status: int|null, data: array<string, mixed>}>
     */
    private function macroCallsFor(array $routeInfo): array
    {
        $macros = $this->activeMacros();
        if ($macros === [] || !$this->autoDiscoveryEnabled) {
            return [];
        }

        $reflection = $this->reflectControllerMethod($routeInfo);
        if ($reflection === null) {
            return [];
        }

        $key = $reflection->getDeclaringClass()->getName() . '::' . $reflection->getName();

        return $this->macroCalls[$key] ??= $this->macroParser->parse($reflection, $macros);
    }

    /**
     * Configured response_macros win; ApiResponse templates fill in missing macro names.
     *
     * @return array<string, array<string, mixed>>
     */
    private function activeMacros(): array
    {
        if (!$this->autoDiscoveryEnabled) {
            return $this->responseMacros;
        }

        $macros = $this->responseMacros;
        $templateMacros = $this->responseTemplates->macroConfigs();
        foreach ($templateMacros as $name => $config) {
            if (!isset($macros[$name])) {
                $normalized = $this->normalizeResponseMacros([$name => $config]);
                if (isset($normalized[$name])) {
                    $macros[$name] = $normalized[$name];
                }
            }
        }

        return $macros;
    }

    /**
     * @param array<string, mixed> $macro
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function buildMacroSchema(array $macro, array $data): array
    {
        $envelope = is_array($macro['envelope'] ?? null) ? $macro['envelope'] : [];
        $envelope['type'] ??= 'object';
        $property = $macro['data_property'] ?? null;
        if (is_string($property) && $property !== '') {
            $properties = is_array($envelope['properties'] ?? null) ? $envelope['properties'] : [];
            $properties[$property] = $this->buildDataSchema($data);
            $envelope['properties'] = $properties;
        }

        return $envelope;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>|stdClass
     */
    private function buildDataSchema(array $data): array|stdClass
    {
        $class = is_string($data['class'] ?? null) ? $data['class'] : null;

        switch ($data['kind'] ?? 'unknown') {
            case 'none':
                return ['type' => 'null'];
            case 'scalar':
                return ['type' => $data['type']];
            case 'resource':
            case 'collection':
                if ($class === null || !is_subclass_of($class, JsonResource::class)) {
                    return new stdClass();
                }
                if (is_subclass_of($class, ResourceCollection::class)) {
                    return $this->buildCollectionSchema($class);
                }
                $schema = $this->parseResourceReturnType($class) ?? new stdClass();

                return $data['kind'] === 'collection' ? ['type' => 'array', 'items' => $schema] : $schema;
            case 'model':
                if ($class === null || !is_subclass_of($class, Model::class)) {
                    return new stdClass();
                }
                $modelSchema = $this->schemaRegistry->reference($class) ?? new stdClass();

                return ($data['collection'] ?? false) === true
                    ? ['type' => 'array', 'items' => $modelSchema]
                    : $modelSchema;
            case 'list':
                $item = $data['item'] ?? null;

                return $item === null
                    ? ['type' => 'array']
                    : ['type' => 'array', 'items' => $this->buildDataSchema($item)];
            case 'object':
                $properties = [];
                foreach ($data['properties'] as $name => $property) {
                    $properties[$name] = $this->buildDataSchema($property);
                }

                return ['type' => 'object', 'properties' => $properties];
            default:
                return new stdClass();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function buildCollectionSchema(string $class): array
    {
        $reflection = $this->reflectClassIfExists($class);
        $declaring = $reflection?->getMethod('toArray')->getDeclaringClass()->getName();
        if ($declaring !== null && !in_array($declaring, [ResourceCollection::class, JsonResource::class], true)) {
            $parsed = $this->resourceParser->parse($class);
            if ($parsed !== null) {
                return $parsed;
            }
        }

        $collected = $this->resourceParser->collectedClass($class);
        $items = $collected === null ? null : $this->parseResourceReturnType($collected);

        return ['type' => 'array', 'items' => $items ?? new stdClass()];
    }

    /**
     * @param array<string, mixed> $data
     * @return list<class-string>
     */
    private function macroResourceClasses(array $data): array
    {
        $class = $data['class'] ?? null;
        $classes = is_string($class) && class_exists($class) ? [$class] : [];
        $collected = is_string($class) ? $this->resourceParser->collectedClass($class) : null;
        if ($collected !== null) {
            $classes[] = $collected;
        }
        foreach ([$data['item'] ?? null, ...array_values($data['properties'] ?? [])] as $child) {
            if (is_array($child)) {
                $classes = [...$classes, ...$this->macroResourceClasses($child)];
            }
        }

        return $classes;
    }

    /**
     * @param array<string, mixed> $macros
     * @return array<string, array<string, mixed>>
     */
    private function normalizeResponseMacros(array $macros): array
    {
        $normalized = [];
        foreach ($macros as $name => $config) {
            if ($name === '' || !is_array($config)) {
                continue;
            }

            $config['data_argument'] = array_key_exists('data_argument', $config) ? $config['data_argument'] : 0;
            $config['data_property'] = array_key_exists('data_property', $config) ? $config['data_property'] : 'data';
            $parameters = $this->macroParameterNames($name);
            if (is_int($config['data_argument'])) {
                $config['data_parameter'] ??= $parameters[$config['data_argument']] ?? null;
            }
            if (is_int($config['status_argument'] ?? null)) {
                $config['status_parameter'] ??= $parameters[$config['status_argument']] ?? null;
            }
            $normalized[$name] = $config;
        }

        return $normalized;
    }

    /**
     * Shared responses never replace a status already inferred for the operation.
     *
     * @param array<int|string, array<string, mixed>> $responses
     * @param array<string, mixed> $routeInfo
     * @return array<int|string, array<string, mixed>>
     */
    private function addSharedResponses(array $responses, array $routeInfo, string $method, bool $hasBody): array
    {
        $middleware = is_array($routeInfo['middleware'] ?? null) ? $routeInfo['middleware'] : [];
        foreach ($this->sharedResponses as $entry) {
            $status = $entry['status'];
            if (isset($responses[$status]) || isset($responses[(string) $status])) {
                continue;
            }

            $when = is_array($entry['when'] ?? null) ? $entry['when'] : [];
            if (!$this->sharedResponseApplies($when, $middleware, $method, $hasBody)) {
                continue;
            }

            $description = $entry['description'] ?? null;
            $response = [
                'description' => is_string($description) && $description !== ''
                    ? $description
                    : (SymfonyResponse::$statusTexts[$status] ?? 'Error'),
            ];
            if (is_array($entry['schema'] ?? null)) {
                $response['content'] = ['application/json' => ['schema' => $entry['schema']]];
            }
            $responses[(string) $status] = $response;
        }

        ksort($responses, SORT_NUMERIC);

        return $responses;
    }

    /**
     * @param array<string, mixed> $when
     * @param array<array-key, mixed> $middleware
     */
    private function sharedResponseApplies(array $when, array $middleware, string $method, bool $hasBody): bool
    {
        if (isset($when['methods'])) {
            $methods = array_map('strtoupper', array_map('strval', (array) $when['methods']));
            if (!in_array(strtoupper($method), $methods, true)) {
                return false;
            }
        }

        if (isset($when['request_body']) && (bool) $when['request_body'] !== $hasBody) {
            return false;
        }

        if (isset($when['middleware'])) {
            foreach ((array) $when['middleware'] as $pattern) {
                foreach ($middleware as $name) {
                    // fnmatch treats backslashes as escapes, so class names are escaped to match literally.
                    if (is_string($pattern) && is_string($name) && fnmatch(addcslashes($pattern, '\\'), $name)) {
                        return true;
                    }
                }
            }

            return false;
        }

        return true;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function resolveSharedResponses(): array
    {
        try {
            if (app()->bound('config')) {
                $entries = config('api-spec.shared_responses', []);

                return is_array($entries) ? array_values($entries) : [];
            }
        } catch (Throwable) {
            return [];
        }

        return [];
    }

    /**
     * Parameter names of the registered macro closure, used to map named arguments.
     *
     * @return list<string>
     */
    private function macroParameterNames(string $name): array
    {
        foreach ([ResponseFactory::class, HttpResponse::class, JsonResponse::class] as $class) {
            if (!$class::hasMacro($name)) {
                continue;
            }

            $macros = (new ReflectionClass($class))->getStaticPropertyValue('macros');
            $macro = is_array($macros) ? ($macros[$name] ?? null) : null;
            if ($macro instanceof Closure) {
                return array_map(
                    static fn (ReflectionParameter $parameter): string => $parameter->getName(),
                    (new ReflectionFunction($macro))->getParameters(),
                );
            }
        }

        return [];
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveResponseMacros(): array
    {
        try {
            if (app()->bound('config')) {
                $macros = config('api-spec.response_macros', []);

                return is_array($macros) ? $macros : [];
            }
        } catch (Throwable) {
            return [];
        }

        return [];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function parseResourceReturnType(string $resourceClass): ?array
    {
        $parsed = $this->resourceParser->parse($resourceClass);
        if ($parsed !== null) {
            return $parsed;
        }

        $reflection = $this->reflectClassIfExists($resourceClass);
        if ($reflection === null) {
            return null;
        }

        if ($reflection->hasProperty('wrap')) {
            $wrap = $reflection->getStaticPropertyValue('wrap');
            if (is_string($wrap) && $wrap !== '') {
                return [
                    'type' => 'object',
                    'properties' => [
                        $wrap => new stdClass(),
                    ],
                ];
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $routeInfo
     * @return list<array<string, mixed>>
     */
    private function extractQueryParams(array $routeInfo): array
    {
        $reflection = $this->reflectControllerMethod($routeInfo);
        if ($reflection === null) {
            return [];
        }

        $params = [];
        foreach ($reflection->getAttributes(QueryParameter::class) as $attr) {
            $params[] = $attr->newInstance()->toParameter();
        }

        return $params;
    }

    /**
     * @param array<string, mixed> $routeInfo
     * @return list<array<string, mixed>>
     */
    private function extractHeaderParams(array $routeInfo): array
    {
        $reflection = $this->reflectControllerMethod($routeInfo);
        if ($reflection === null) {
            return [];
        }

        $params = [];
        $seen = [];
        foreach ($reflection->getAttributes(HeaderParameter::class) as $attribute) {
            $header = $attribute->newInstance();
            $name = strtolower($header->name);
            if (
                !$this->validHeaderName($header->name)
                || in_array($name, ['accept', 'content-type', 'authorization'], true)
            ) {
                $this->report->addWarning('headers', "Invalid or reserved request header: {$header->name}");
                continue;
            }
            if (isset($seen[$name])) {
                $this->report->addWarning('headers', "Duplicate request header: {$header->name}");
                continue;
            }
            $seen[$name] = true;
            $params[] = $header->toParameter();
        }
        return $params;
    }

    private function validHeaderName(string $name): bool
    {
        return preg_match('/^[!#$%&\x27*+.^_`|~0-9A-Za-z-]+$/D', $name) === 1;
    }

    /**
     * @param array<array-key, mixed> $headers
     * @return array<string, mixed>
     */
    private function normalizeResponseHeaders(array $headers): array
    {
        $result = [];
        $seen = [];
        foreach ($headers as $name => $header) {
            $name = (string) $name;
            $normalized = strtolower($name);
            if (!$this->validHeaderName($name) || $normalized === 'content-type' || !is_array($header)) {
                $this->report->addWarning('headers', "Invalid or reserved response header: $name");
                continue;
            }
            if (isset($seen[$normalized])) {
                $this->report->addWarning('headers', "Duplicate response header: $name");
                continue;
            }
            $seen[$normalized] = true;
            if (($header['schema'] ?? null) === []) {
                $header['schema'] = new stdClass();
            }
            $result[$name] = $header === [] ? new stdClass() : $header;
        }
        return $result;
    }

    /**
     * @param array<string, mixed> $routeInfo
     * @return array<int|string, array<string, mixed>>
     */
    private function getExplicitResponses(array $routeInfo): array
    {
        $responseAttributes = $this->getResponseAttributes($routeInfo);
        if ($responseAttributes === []) {
            return [];
        }

        $responses = [];
        foreach ($responseAttributes as $instance) {
            $response = [
                'description' => $instance->description !== null && $instance->description !== ''
                    ? $instance->description
                    : 'Success',
            ];
            $headers = $this->normalizeResponseHeaders($instance->headers);
            if ($headers !== []) {
                $response['headers'] = (object) $headers;
            }

            if ($instance->schemaOverride !== null) {
                $response['content'] = [
                    'application/json' => ['schema' => $instance->schemaOverride],
                ];
            } elseif ($instance->resource !== null && $instance->resource !== '') {
                $schema = $this->parseResourceReturnType($instance->resource);
                if ($schema !== null) {
                    $response['content'] = [
                        'application/json' => ['schema' => $schema],
                    ];
                }
            } elseif ($instance->schema !== null && $instance->schema !== '') {
                $schema = $this->schemaRegistry->reference($instance->schema)
                    ?? ['$ref' => '#/components/schemas/' . $instance->schema];
                $response['content'] = [
                    'application/json' => ['schema' => $schema],
                ];
            }

            $responses[(string) $instance->status] = $response;
        }

        return $responses;
    }

    /**
     * @param array<string, mixed> $routeInfo
     * @return array<int|string, array<string, mixed>>
     */
    private function getApiResponses(array $routeInfo): array
    {
        $responses = [];
        foreach ($this->getApiResponseReflections($routeInfo) as $reflectionAttribute) {
            try {
                $instance = $reflectionAttribute->newInstance();
            } catch (Throwable $e) {
                $this->report->addWarning('response', "Could not instantiate ApiResponse: {$e->getMessage()}");
                continue;
            }

            if (trim($instance->ref ?? '') === '') {
                $this->report->addWarning(
                    'response',
                    'Method-level ApiResponse requires a ref to a template',
                );
                continue;
            }

            $resolved = $this->responseTemplates->resolve(
                $instance,
                $reflectionAttribute->getArguments(),
            );

            $description = $resolved['description'];
            if ($description === null || $description === '') {
                $description = 'Success';
            }

            $responses['200'] = [
                'description' => $description,
                'content' => ['application/json' => ['schema' => $resolved['schema']]],
            ];
        }

        return $responses;
    }

    /**
     * @param array<string, mixed> $routeInfo
     * @return list<ReflectionAttribute<ApiResponseAttribute>>
     */
    private function getApiResponseReflections(array $routeInfo): array
    {
        $reflection = $this->reflectControllerMethod($routeInfo);
        if ($reflection === null) {
            return [];
        }

        return $reflection->getAttributes(ApiResponseAttribute::class);
    }

    /**
     * @param array<string, mixed> $routeInfo
     * @return list<ResponseAttribute>
     */
    private function getResponseAttributes(array $routeInfo): array
    {
        $reflection = $this->reflectControllerMethod($routeInfo);
        if ($reflection === null) {
            return [];
        }

        $instances = [];
        foreach ($reflection->getAttributes(ResponseAttribute::class) as $attr) {
            $instances[] = $attr->newInstance();
        }

        return $instances;
    }

    /**
     * @param array<string, mixed> $routeInfo
     */
    private function reflectControllerMethod(array $routeInfo): ?ReflectionMethod
    {
        $controller = $routeInfo['controller'] ?? null;
        $method = $routeInfo['method'] ?? null;

        if (
            !is_string($controller)
            || !is_string($method)
            || !class_exists($controller)
            || !method_exists($controller, $method)
        ) {
            return null;
        }

        return new ReflectionMethod($controller, $method);
    }

    /**
     * @param list<array<string, mixed>> $routes
     */
    private function collectSchemaDefinitions(array $routes): void
    {
        if ($this->autoDiscoveryEnabled) {
            $directories = $this->resolveSchemaDirectories();
            $this->schemaRegistry->collectDirectories($directories);
            $this->responseTemplates->collectDirectories($directories);
        }

        foreach ($routes as $routeInfo) {
            $reflection = $this->reflectControllerMethod($routeInfo);
            if ($reflection === null) {
                continue;
            }

            $controllerClass = $reflection->getDeclaringClass()->getName();
            $this->schemaRegistry->collectClass($controllerClass);
            $this->schemaRegistry->collectMethod($reflection);
            $this->responseTemplates->collectClass($controllerClass);
        }
    }

    /**
     * @param list<array<string, mixed>> $routes
     * @return array<string, array<string, mixed>>
     */
    private function buildComponents(array $routes): array
    {
        $components = [];
        /** @var array<string, array<string, mixed>> $schemas */
        $schemas = [];
        $schemaSources = [];

        if ($this->autoDiscoveryEnabled) {
            $scanConfig = $this->getScanConfig();
            $scanDirs = $this->normalizeDirectories($scanConfig['models'] ?? [$this->defaultAppPath('Models')]);
            $modelSchemas = $this->modelDiscovery->discoverAll($scanDirs);
            foreach ($modelSchemas as $name => $schema) {
                $schemas[$name] = $schema;
                $schemaSources[$name] = 'model';
            }

            foreach ($this->scanResources() as $resourceClass) {
                $this->addResourceSchema($schemas, $schemaSources, $resourceClass);
            }

            $this->schemaRegistry->collectDirectories($this->resolveSchemaDirectories());
        }

        foreach ($routes as $routeInfo) {
            $reflection = $this->reflectControllerMethod($routeInfo);
            if ($reflection !== null) {
                $this->schemaRegistry->collectClass($reflection->getDeclaringClass()->getName());
                $this->schemaRegistry->collectMethod($reflection);
            }

            $returnType = $routeInfo['return_type'] ?? null;
            if (is_string($returnType) && class_exists($returnType)) {
                $this->addResourceSchema($schemas, $schemaSources, $returnType);
            }

            foreach ($this->macroCallsFor($routeInfo) as $call) {
                foreach ($this->macroResourceClasses($call['data']) as $macroClass) {
                    $this->addResourceSchema($schemas, $schemaSources, $macroClass);
                }
            }

            foreach ($this->getResponseAttributes($routeInfo) as $responseAttr) {
                if (
                    $responseAttr->resource !== null
                    && $responseAttr->resource !== ''
                    && class_exists($responseAttr->resource)
                ) {
                    $this->addResourceSchema($schemas, $schemaSources, $responseAttr->resource);
                }
            }
        }

        $this->schemaRegistry->loadBase($schemas, $schemaSources);
        $this->schemaRegistry->resolveAll();
        $schemas = $this->schemaRegistry->schemas();

        if ($schemas !== []) {
            $components['schemas'] = $schemas;
        }

        return $components;
    }

    /**
     * @param array<string, array<string, mixed>> $schemas
     * @param array<string, string> $sources
     */
    private function addResourceSchema(array &$schemas, array &$sources, string $resourceClass): void
    {
        $reflection = $this->reflectClassIfExists($resourceClass);
        if ($reflection === null) {
            return;
        }

        // ResourceCollection wrappers are inlined per-endpoint, not registered as standalone component schemas.
        if (!$reflection->isSubclassOf(JsonResource::class) || $reflection->isSubclassOf(ResourceCollection::class)) {
            return;
        }

        $shortName = $reflection->getShortName();
        if (isset($schemas[$shortName])) {
            if (($sources[$shortName] ?? null) !== $resourceClass) {
                $this->report->addWarning('components', "Schema name $shortName is shared by multiple classes");
            }
            return;
        }

        $parsed = $this->resourceParser->parse($resourceClass);
        if ($parsed !== null) {
            $schemas[$shortName] = $parsed;
            $sources[$shortName] = $resourceClass;
        }
    }

    /**
     * @return list<class-string>
     */
    private function scanResources(): array
    {
        $scanConfig = $this->getScanConfig();
        $directories = $this->normalizeDirectories($scanConfig['resources'] ?? []);
        $resources = [];

        foreach ($directories as $directory) {
            foreach ($this->scanner->phpFiles($directory) as $file) {
                $className = $this->scanner->classFromFile($file);
                if ($className !== null) {
                    $resources[] = $className;
                }
            }
        }

        return array_values(array_unique($resources));
    }

    /**
     * @return list<string>
     */
    private function resolveSchemaDirectories(): array
    {
        $scanConfig = $this->getScanConfig();
        if (!array_key_exists('schemas', $scanConfig)) {
            return [$this->defaultAppPath('')];
        }

        if ($scanConfig['schemas'] === null) {
            return [$this->defaultAppPath('')];
        }

        return $this->normalizeDirectories($scanConfig['schemas']);
    }

    /**
     * @return ReflectionClass<object>|null
     */
    protected function reflectClassIfExists(string $className): ?ReflectionClass
    {
        if (!class_exists($className)) {
            return null;
        }

        return new ReflectionClass($className);
    }

    private function resolveAutoDiscoveryEnabled(): bool
    {
        try {
            if (app()->bound('config')) {
                return (bool) config('api-spec.auto_discovery', true);
            }
        } catch (Throwable) {
            return true;
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    private function getScanConfig(): array
    {
        if ($this->scanConfig !== null) {
            return $this->scanConfig;
        }

        try {
            if (!app()->bound('config')) {
                return [];
            }

            $scan = config('api-spec.scan', []);
        } catch (Throwable) {
            return [];
        }

        if (!is_array($scan)) {
            return [];
        }

        $normalized = [];
        foreach ($scan as $key => $value) {
            if (is_string($key)) {
                $normalized[$key] = $value;
            }
        }

        return $normalized;
    }

    /**
     * @return list<string>
     */
    private function normalizeDirectories(mixed $directories): array
    {
        if (!is_array($directories)) {
            return [];
        }

        $normalized = [];
        foreach ($directories as $directory) {
            if (is_string($directory) && $directory !== '') {
                $normalized[] = $directory;
            }
        }

        return $normalized;
    }

    private function defaultAppPath(string $path): string
    {
        try {
            return app_path($path);
        } catch (Throwable) {
            return $path;
        }
    }
}
