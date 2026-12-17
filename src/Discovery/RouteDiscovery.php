<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Discovery;

use Illuminate\Contracts\Routing\Registrar as Router;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionUnionType;
use Throwable;
use Turker\LaravelApiSpecs\Attributes\ApiResponse;
use Turker\LaravelApiSpecs\Attributes\ExcludeRoute;
use Turker\LaravelApiSpecs\Attributes\HeaderParameter;
use Turker\LaravelApiSpecs\Attributes\Operation as OperationAttribute;
use Turker\LaravelApiSpecs\Attributes\PathParameter;
use Turker\LaravelApiSpecs\Attributes\QueryParameter;
use Turker\LaravelApiSpecs\Attributes\RequestBody;
use Turker\LaravelApiSpecs\Attributes\Response;
use Turker\LaravelApiSpecs\Report\DiscoveryReport;

class RouteDiscovery
{
    /**
     * Warnings already emitted, so a method shared by several routes does not repeat them.
     *
     * @var array<string, true>
     */
    private array $emittedAttributeWarnings = [];

    /**
     * @param array<int|string, mixed>|null $blocklist
     */
    public function __construct(
        private readonly Router $router,
        private readonly DiscoveryReport $report,
        private readonly ?array $blocklist = null,
        private readonly ?bool $autoDiscoveryEnabled = null,
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function discover(): array
    {
        $autoDiscovery = $this->isAutoDiscoveryEnabled();
        $discovered = [];

        foreach ($this->router->getRoutes()->getRoutes() as $route) {
            if ($route->isFallback || $this->isBlockedRoute($route)) {
                continue;
            }

            $action = $this->resolveControllerAction($route);
            if ($action === null) {
                continue;
            }

            [$class, $method] = $action;
            $reflection = new ReflectionMethod($class, $method);

            if (
                $reflection->getDeclaringClass()->getAttributes(ExcludeRoute::class) !== []
                || $reflection->getAttributes(ExcludeRoute::class) !== []
            ) {
                continue;
            }

            if (!$autoDiscovery && !$this->hasExplicitMetadata($reflection)) {
                continue;
            }

            $discovered[] = $this->analyzeRoute($route, $class, $method, $reflection, $autoDiscovery);
        }

        $count = count($discovered);
        $this->report->addSuccess('routes', "$count route(s) discovered");

        return $discovered;
    }

    /**
     * @return array{0: class-string, 1: string}|null
     */
    private function resolveControllerAction(Route $route): ?array
    {
        $action = $route->getAction('uses');

        if (is_string($action) && str_contains($action, '@')) {
            [$class, $method] = explode('@', $action, 2);

            if (!class_exists($class) || !method_exists($class, $method)) {
                return null;
            }

            return [$class, $method];
        }

        if (
            is_string($action)
            && !str_contains($action, '@')
            && class_exists($action)
            && method_exists($action, '__invoke')
        ) {
            return [$action, '__invoke'];
        }

        $this->report->addWarning('routes', "Skipping closure/invalid route: {$route->uri()}");

        return null;
    }

    /**
     * @param class-string $controllerClass
     * @return array<string, mixed>
     */
    private function analyzeRoute(
        Route $route,
        string $controllerClass,
        string $methodName,
        ReflectionMethod $reflection,
        bool $autoDiscovery,
    ): array {
        $methods = array_values(array_filter(
            $route->methods(),
            static fn (string $m): bool => $m !== 'HEAD',
        ));

        $crudSemantics = $this->getCrudSemantics($methodName);
        $parameters = $this->extractParameters($route, $reflection);
        $formRequest = $this->findFormRequest($reflection);
        $returnType = $this->findReturnType($reflection);
        $middleware = $this->extractMiddleware($route);
        $rawDoc = $reflection->getDocComment();
        $docComment = is_string($rawDoc) && $rawDoc !== '' ? $rawDoc : null;

        $operationAttribute = null;
        $opAttrs = $reflection->getAttributes(OperationAttribute::class);
        if ($opAttrs !== []) {
            $operationAttribute = $opAttrs[0]->newInstance();
        }

        $tag = $autoDiscovery ? $this->extractTagFromController($controllerClass) : null;
        $operationMethod = $methodName === '__invoke' ? 'invoke' : $methodName;
        $operationId = $autoDiscovery
            ? ($route->getName() ?? ($tag . '.' . $operationMethod))
            : $route->getName();

        return [
            'uri' => '/' . ltrim($route->uri(), '/'),
            'methods' => $methods,
            'controller' => $controllerClass,
            'method' => $methodName,
            'operation_id' => $operationAttribute->id ?? $operationId,
            'tags' => $operationAttribute->tags ?? ($tag !== null && $tag !== '' ? [$tag] : []),
            'summary' => $this->extractSummaryFromDoc($docComment),
            'description' => $this->extractDescriptionFromDoc($docComment),
            'deprecated' => $this->isDeprecated($docComment) || ($operationAttribute->deprecated ?? false),
            'parameters' => $parameters,
            'form_request' => $autoDiscovery ? $formRequest : null,
            'return_type' => $autoDiscovery ? $returnType : null,
            'middleware' => $autoDiscovery ? $middleware : [],
            'crud_semantics' => $crudSemantics,
            'domain' => $route->getDomain(),
            'wheres' => $route->wheres,
        ];
    }

    /**
     * @return list<mixed>
     */
    private function extractMiddleware(Route $route): array
    {
        try {
            return array_values($route->gatherMiddleware());
        } catch (Throwable) {
            // Unnormalized invokable routes yield a null controller method in Laravel 12/13 attribute lookup.
            return array_values($route->middleware());
        }
    }

    /**
     * @return array{success_status: int, is_collection: bool}
     */
    private function getCrudSemantics(string $methodName): array
    {
        return match ($methodName) {
            'index' => ['success_status' => 200, 'is_collection' => true],
            'store' => ['success_status' => 201, 'is_collection' => false],
            'destroy' => ['success_status' => 204, 'is_collection' => false],
            default => ['success_status' => 200, 'is_collection' => false],
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function extractParameters(Route $route, ReflectionMethod $reflection): array
    {
        $params = [];
        $uriParams = $route->parameterNames();
        $attributes = $this->collectPathParameterAttributes($route, $reflection);
        $docDescriptions = $this->extractParamDescriptions($reflection->getDocComment() ?: null);

        foreach ($uriParams as $paramName) {
            if (!is_string($paramName)) {
                continue;
            }

            $cleanName = rtrim($paramName, '?');
            $optional = str_ends_with($paramName, '?');

            $type = 'string';

            foreach ($reflection->getParameters() as $rp) {
                $rpType = $rp->getType();
                if ($rp->getName() === $cleanName && $rpType instanceof ReflectionNamedType) {
                    $typeName = $rpType->getName();
                    $type = match ($typeName) {
                        'int' => 'integer',
                        'float' => 'number',
                        'bool' => 'boolean',
                        default => 'string',
                    };
                }
            }

            $schema = ['type' => $type];
            $pattern = $route->wheres[$cleanName] ?? null;
            if (is_string($pattern) && $pattern !== '') {
                $schema['pattern'] = $pattern;
            }

            $attribute = $attributes[$cleanName] ?? null;
            if ($attribute !== null) {
                $schema = array_merge($schema, $attribute->schemaOverrides());
            }

            $param = [
                'name' => $cleanName,
                'in' => 'path',
                'required' => !$optional,
                'schema' => $schema,
            ];

            $description = $attribute->description ?? $docDescriptions[$cleanName] ?? null;
            if ($description !== null && trim($description) !== '') {
                $param['description'] = trim($description);
            }

            $params[] = $param;
        }

        return $params;
    }

    /**
     * @return array<string, PathParameter>
     */
    private function collectPathParameterAttributes(Route $route, ReflectionMethod $reflection): array
    {
        $placeholders = array_map(
            static fn (mixed $name): string => rtrim((string) $name, '?'),
            $route->parameterNames(),
        );

        $attributes = [];
        foreach ($reflection->getAttributes(PathParameter::class) as $reflectionAttribute) {
            $attribute = $reflectionAttribute->newInstance();
            if (!in_array($attribute->name, $placeholders, true)) {
                $this->warnOnce(
                    "unknown|{$route->uri()}|{$reflection->class}::{$reflection->name}|{$attribute->name}",
                    "#[PathParameter] \"{$attribute->name}\" matches no URI placeholder in {$route->uri()}",
                );
                continue;
            }
            if (isset($attributes[$attribute->name])) {
                $this->warnOnce(
                    "duplicate|{$reflection->class}::{$reflection->name}|{$attribute->name}",
                    "Duplicate #[PathParameter] \"{$attribute->name}\" on {$reflection->class}::{$reflection->name}",
                );
                continue;
            }
            $attributes[$attribute->name] = $attribute;
        }

        return $attributes;
    }

    private function warnOnce(string $key, string $message): void
    {
        if (isset($this->emittedAttributeWarnings[$key])) {
            return;
        }

        $this->emittedAttributeWarnings[$key] = true;
        $this->report->addWarning('routes', $message);
    }

    /**
     * Single-line `@param <type> $name <text>` descriptions keyed by parameter name.
     *
     * @return array<string, string>
     */
    private function extractParamDescriptions(?string $docComment): array
    {
        if ($docComment === null) {
            return [];
        }

        $matches = [];
        $docComment = str_replace(["\r\n", "\r"], "\n", $docComment);

        preg_match_all(
            '/^[ \t]*(?:\/\*\*)?[ \t]*\*?[ \t]*@param\b[^\r\n$]*?\$(\w+)[ \t]*([^\r\n]*)$/m',
            $docComment,
            $matches,
            PREG_SET_ORDER,
        );

        $descriptions = [];
        foreach ($matches as $match) {
            $text = trim(preg_replace('/\*\/\s*$/', '', $match[2]) ?? '');
            if ($text !== '' && !isset($descriptions[$match[1]])) {
                $descriptions[$match[1]] = $text;
            }
        }

        return $descriptions;
    }

    private function findFormRequest(ReflectionMethod $reflection): ?string
    {
        foreach ($reflection->getParameters() as $param) {
            $type = $param->getType();
            if ($type instanceof ReflectionNamedType) {
                $typeName = $type->getName();
                if (is_subclass_of($typeName, FormRequest::class)) {
                    return $typeName;
                }
            }
        }

        return null;
    }

    private function findReturnType(ReflectionMethod $reflection): ?string
    {
        $type = $reflection->getReturnType();
        if ($type instanceof ReflectionNamedType) {
            return $type->getName();
        }

        if ($type instanceof ReflectionUnionType) {
            foreach ($type->getTypes() as $namedType) {
                if ($namedType instanceof ReflectionNamedType && !$namedType->isBuiltin()) {
                    $typeName = $namedType->getName();
                    if (
                        $typeName === JsonResource::class
                        || $typeName === ResourceCollection::class
                        || is_subclass_of($typeName, JsonResource::class)
                        || is_subclass_of($typeName, ResourceCollection::class)
                    ) {
                        return $typeName;
                    }
                }
            }
        }

        return null;
    }

    private function extractTagFromController(string $controllerClass): string
    {
        return str_replace('Controller', '', class_basename($controllerClass));
    }

    private function extractSummaryFromDoc(?string $docComment): ?string
    {
        if ($docComment === null || $docComment === '') {
            return null;
        }

        if (preg_match('/\/\*\*\s*\*?\s*(.+?)(?:[\r\n\*]|\*\/)/', $docComment, $matches)) {
            $summary = trim($matches[1]);
            if ($summary !== '' && $summary !== '/') {
                // A single trailing period is noise in a summary; ellipses stay intact.
                if (str_ends_with($summary, '.') && !str_ends_with($summary, '..')) {
                    $summary = rtrim(substr($summary, 0, -1));
                }

                return $summary !== '' ? $summary : null;
            }
        }

        return null;
    }

    private function extractDescriptionFromDoc(?string $docComment): ?string
    {
        if ($docComment === null || $docComment === '') {
            return null;
        }

        $lines = explode("\n", $docComment);
        $descLines = [];
        $foundSummary = false;

        foreach ($lines as $line) {
            $line = trim($line, "/* \t\n\r");
            if ($line === '' || str_starts_with($line, '@')) {
                continue;
            }
            if (!$foundSummary) {
                $foundSummary = true;
                continue;
            }
            $descLines[] = $line;
        }

        return count($descLines) > 0 ? implode("\n", $descLines) : null;
    }

    private function isDeprecated(?string $docComment): bool
    {
        return $docComment !== null && str_contains($docComment, '@deprecated');
    }

    private function hasExplicitMetadata(ReflectionMethod $reflection): bool
    {
        if ($reflection->getDocComment() !== false) {
            return true;
        }

        return $reflection->getAttributes(ApiResponse::class) !== []
            || $reflection->getAttributes(OperationAttribute::class) !== []
            || $reflection->getAttributes(HeaderParameter::class) !== []
            || $reflection->getAttributes(PathParameter::class) !== []
            || $reflection->getAttributes(QueryParameter::class) !== []
            || $reflection->getAttributes(RequestBody::class) !== []
            || $reflection->getAttributes(Response::class) !== [];
    }

    private function isBlockedRoute(Route $route): bool
    {
        foreach ($this->getRouteBlocklistPatterns() as $pattern) {
            if (!is_string($pattern) || $pattern === '') {
                continue;
            }

            if (Str::is($pattern, $route->uri())) {
                $this->report->addWarning('routes', "Skipping blocklisted route: {$route->uri()}");

                return true;
            }
        }

        return false;
    }

    private function isAutoDiscoveryEnabled(): bool
    {
        if ($this->autoDiscoveryEnabled !== null) {
            return $this->autoDiscoveryEnabled;
        }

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
     * @return array<int|string, mixed>
     */
    private function getRouteBlocklistPatterns(): array
    {
        if ($this->blocklist !== null) {
            return $this->blocklist;
        }

        try {
            if (!app()->bound('config')) {
                return [];
            }

            $patterns = config('api-spec.route_blocklist', []);
        } catch (Throwable) {
            return [];
        }

        return is_array($patterns) ? $patterns : [];
    }
}
