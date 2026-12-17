<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Discovery;

use ReflectionClass;
use stdClass;
use Throwable;
use Turker\LaravelApiSpecs\Attributes\ApiResponse;
use Turker\LaravelApiSpecs\Report\DiscoveryReport;

/**
 * Collects class-level `ApiResponse` templates and turns variadic field declarations into OpenAPI schemas.
 *
 * @phpstan-type TemplateEntry array{attribute: ApiResponse, arguments: array<int|string, mixed>}
 * @phpstan-type ResolvedTemplate array{fields: array<int|string, mixed>, httpCode: int, description: string|null}
 */
class ResponseTemplateRegistry
{
    /** @var array<string, TemplateEntry> */
    private array $templates = [];

    /** @var array<string, true> */
    private array $collectedClasses = [];

    public function __construct(
        private readonly DiscoveryReport $report,
        private readonly ClassFileScanner $scanner,
        private readonly SchemaRegistry $schemas,
    ) {
    }

    /**
     * @param list<string> $directories
     */
    public function collectDirectories(array $directories): void
    {
        foreach ($directories as $directory) {
            foreach ($this->scanner->phpFiles($directory) as $file) {
                $className = $this->scanner->classFromFile($file);
                if ($className !== null) {
                    $this->collectClass($className);
                }
            }
        }
    }

    public function collectClass(string $className): void
    {
        if (isset($this->collectedClasses[$className]) || !class_exists($className)) {
            return;
        }
        $this->collectedClasses[$className] = true;

        $reflection = new ReflectionClass($className);
        foreach ($reflection->getAttributes(ApiResponse::class) as $attribute) {
            try {
                $instance = $attribute->newInstance();
            } catch (Throwable $e) {
                $this->report->addWarning(
                    'response',
                    "Could not instantiate ApiResponse on $className: {$e->getMessage()}",
                );
                continue;
            }

            $name = trim($instance->name ?? '');
            if ($name === '') {
                $this->report->addWarning(
                    'response',
                    "Class-level ApiResponse on $className requires a template name",
                );
                continue;
            }

            if (isset($this->templates[$name])) {
                $this->report->addWarning('response', "Duplicate ApiResponse template: $name");
                continue;
            }

            $this->templates[$name] = [
                'attribute' => $instance,
                'arguments' => $attribute->getArguments(),
            ];
        }
    }

    /**
     * Exposes templates as macro configs so macro calls can infer responses without per-method attributes.
     *
     * @return array<string, array<string, mixed>>
     */
    public function macroConfigs(): array
    {
        $configs = [];
        foreach (array_keys($this->templates) as $name) {
            $resolved = $this->resolveTemplate($name, []);
            if ($resolved === null) {
                continue;
            }

            $configs[$name] = [
                'status' => $resolved['httpCode'],
                'envelope' => $this->buildSchema($resolved['fields']),
                'data_argument' => 0,
                'data_property' => 'data',
            ];
        }

        return $configs;
    }

    /**
     * @param array<int|string, mixed> $explicitArguments Named constructor arguments passed on the method attribute.
     * @return array{httpCode: int, description: string|null, schema: array<string, mixed>}
     */
    public function resolve(ApiResponse $attribute, array $explicitArguments = []): array
    {
        $baseFields = [];
        $templateHttpCode = null;
        $templateDescription = null;

        $ref = trim($attribute->ref ?? '');
        if ($ref !== '') {
            $template = $this->resolveTemplate($ref, []);
            if ($template === null) {
                $this->report->addWarning('response', "Unknown ApiResponse template: $ref");
            } else {
                $baseFields = $template['fields'];
                $templateHttpCode = $template['httpCode'];
                $templateDescription = $template['description'];
            }
        }

        $fields = array_replace($baseFields, $attribute->fields);
        $httpCode = array_key_exists('httpCode', $explicitArguments)
            ? $attribute->httpCode
            : ($templateHttpCode ?? $attribute->httpCode);
        $description = array_key_exists('description', $explicitArguments)
            ? $attribute->description
            : ($templateDescription ?? $attribute->description);

        return [
            'httpCode' => $httpCode,
            'description' => $description,
            'schema' => $this->buildSchema($fields),
        ];
    }

    /**
     * @param array<string, true> $visited
     * @return ResolvedTemplate|null
     */
    private function resolveTemplate(string $name, array $visited): ?array
    {
        $entry = $this->templates[$name] ?? null;
        if ($entry === null) {
            return null;
        }

        if (isset($visited[$name])) {
            $this->report->addWarning('response', "Circular ApiResponse template reference: $name");

            return null;
        }
        $visited[$name] = true;

        $attribute = $entry['attribute'];
        $arguments = $entry['arguments'];
        $baseFields = [];
        $parentHttpCode = null;
        $parentDescription = null;

        $ref = trim($attribute->ref ?? '');
        if ($ref !== '') {
            $parent = $this->resolveTemplate($ref, $visited);
            if ($parent === null) {
                $this->report->addWarning(
                    'response',
                    "Unknown ApiResponse template reference: $ref (in $name)",
                );
            } else {
                $baseFields = $parent['fields'];
                $parentHttpCode = $parent['httpCode'];
                $parentDescription = $parent['description'];
            }
        }

        return [
            'fields' => array_replace($baseFields, $attribute->fields),
            'httpCode' => array_key_exists('httpCode', $arguments)
                ? $attribute->httpCode
                : ($parentHttpCode ?? $attribute->httpCode),
            'description' => array_key_exists('description', $arguments)
                ? $attribute->description
                : ($parentDescription ?? $attribute->description),
        ];
    }

    /**
     * @param array<int|string, mixed> $fields
     * @return array<string, mixed>
     */
    private function buildSchema(array $fields): array
    {
        $properties = [];
        foreach ($fields as $name => $value) {
            if (!is_string($name) || $name === '') {
                $this->report->addWarning('response', 'ApiResponse fields must use string names');

                continue;
            }

            $properties[$name] = $this->fieldSchema($value);
        }

        return [
            'type' => 'object',
            'properties' => $properties === [] ? new stdClass() : $properties,
        ];
    }

    /**
     * Converts one ApiResponse field value into an OpenAPI schema.
     *
     * @return array<string, mixed>|stdClass
     */
    private function fieldSchema(mixed $value): array|stdClass
    {
        if ($value === null) {
            return ['nullable' => true, 'example' => null];
        }

        if (is_bool($value)) {
            return ['type' => 'boolean', 'example' => $value];
        }

        if (is_int($value)) {
            return ['type' => 'integer', 'example' => $value];
        }

        if (is_float($value)) {
            return ['type' => 'number', 'example' => $value];
        }

        if (is_string($value)) {
            return $this->stringFieldSchema($value);
        }

        if (is_array($value)) {
            return $this->arrayFieldSchema($value);
        }

        return new stdClass();
    }

    /**
     * @return array<string, mixed>|stdClass
     */
    private function stringFieldSchema(string $value): array|stdClass
    {
        $type = match (strtolower($value)) {
            'string', 'str' => ['type' => 'string'],
            'integer', 'int' => ['type' => 'integer'],
            'number', 'float', 'double' => ['type' => 'number'],
            'boolean', 'bool' => ['type' => 'boolean'],
            'array' => ['type' => 'array', 'items' => new stdClass()],
            'object' => ['type' => 'object'],
            'null' => ['type' => 'null'],
            'any' => new stdClass(),
            default => null,
        };

        if ($type !== null) {
            return $type;
        }

        $ref = $this->schemas->reference($value);
        if ($ref !== null) {
            return $ref;
        }

        return ['type' => 'string', 'example' => $value];
    }

    /**
     * @param array<array-key, mixed> $value
     * @return array<string, mixed>
     */
    private function arrayFieldSchema(array $value): array
    {
        if (isset($value['merge']) && is_array($value['merge'])) {
            return $this->mergeFieldSchema($value['merge']);
        }

        if (array_is_list($value)) {
            $items = $value === [] ? new stdClass() : $this->fieldSchema($value[0]);

            return ['type' => 'array', 'items' => $items];
        }

        $properties = [];
        foreach ($value as $key => $item) {
            if (!is_string($key) || $key === '') {
                continue;
            }
            $properties[$key] = $this->fieldSchema($item);
        }

        return [
            'type' => 'object',
            'properties' => $properties === [] ? new stdClass() : $properties,
        ];
    }

    /**
     * @param array<array-key, mixed> $sources
     * @return array<string, mixed>
     */
    private function mergeFieldSchema(array $sources): array
    {
        $properties = [];
        $required = [];

        foreach ($sources as $source) {
            if (!is_string($source) || trim($source) === '') {
                $this->report->addWarning('response', 'ApiResponse merge sources must be non-empty strings');
                continue;
            }

            $schema = $this->schemas->resolveReference($source);
            if (!is_array($schema)) {
                $this->report->addWarning('response', "Could not merge ApiResponse schema source $source");
                continue;
            }

            $sourceProperties = $schema['properties'] ?? [];
            if ($sourceProperties instanceof stdClass) {
                $sourceProperties = (array) $sourceProperties;
            }
            if (!is_array($sourceProperties)) {
                continue;
            }

            foreach ($sourceProperties as $key => $property) {
                $properties[(string) $key] = $property;
            }

            $sourceRequired = $schema['required'] ?? [];
            if (is_array($sourceRequired)) {
                foreach ($sourceRequired as $key) {
                    if (is_string($key) && !in_array($key, $required, true)) {
                        $required[] = $key;
                    }
                }
            }
        }

        $merged = [
            'type' => 'object',
            'properties' => $properties === [] ? new stdClass() : $properties,
        ];
        if ($required !== []) {
            $merged['required'] = $required;
        }

        return $merged;
    }
}
