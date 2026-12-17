<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Discovery;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;
use ReflectionType;
use ReflectionUnionType;
use stdClass;
use Throwable;
use Turker\LaravelApiSpecs\AST\PhpDocShapeParser;
use Turker\LaravelApiSpecs\AST\ResourceParser;
use Turker\LaravelApiSpecs\Attributes\DefineSchema;
use Turker\LaravelApiSpecs\Attributes\SchemaField;
use Turker\LaravelApiSpecs\Report\DiscoveryReport;

/**
 * Collects `DefineSchema` definitions and resolves schema references across models, resources and form requests.
 *
 * @phpstan-type FieldEntry array{attribute: SchemaField, property: ReflectionProperty|null}
 * @phpstan-type Definition array{
 *     define: DefineSchema,
 *     class: ReflectionClass<object>|null,
 *     method: ReflectionMethod|null,
 *     fields: list<FieldEntry>,
 *     className: string|null
 * }
 */
class SchemaRegistry
{
    /** @var array<string, array<string, mixed>|stdClass> */
    private array $schemas = [];

    /** @var array<string, string> */
    private array $sources = [];

    /** @var array<string, string> */
    private array $aliases = [];

    /** @var array<string, Definition> */
    private array $definitions = [];

    /** @var array<string, array<string, mixed>|stdClass> */
    private array $resolved = [];

    /** @var array<string, true> */
    private array $resolving = [];

    /** @var array<string, true> */
    private array $collectedClasses = [];

    /** @var array<string, true> */
    private array $collectedMethods = [];

    public function __construct(
        private readonly DiscoveryReport $report,
        private readonly ClassFileScanner $scanner,
        private readonly ModelDiscovery $models,
        private readonly ResourceParser $resources,
        private readonly FormRequestDiscovery $formRequests,
    ) {
    }

    /**
     * Registers already-discovered model and resource schemas without reporting collisions with themselves.
     *
     * @param array<string, array<string, mixed>|stdClass> $schemas
     * @param array<string, string> $sources
     */
    public function loadBase(array $schemas, array $sources): void
    {
        foreach ($schemas as $name => $schema) {
            $this->schemas[$name] = $schema;
            $this->sources[$name] = $sources[$name] ?? 'base';
            $this->aliases[$name] ??= $name;
        }

        foreach ($sources as $name => $source) {
            if (class_exists($source)) {
                $this->aliases[$source] ??= $name;
            }
        }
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

        $owned = $this->collectClassAttributes($reflection);
        if ($owned === []) {
            return;
        }

        foreach ($owned as $name) {
            $this->aliases[$name] ??= $name;
        }
        $this->aliases[$className] ??= $owned[0];

        $propertyFields = $this->propertyFields($reflection);
        if ($propertyFields === []) {
            return;
        }

        if (count($owned) > 1) {
            $this->report->addWarning(
                'schema',
                "Property-level SchemaField attributes on $className are ignored because it defines several schemas",
            );

            return;
        }

        $this->definitions[$owned[0]]['fields'] = [
            ...$this->definitions[$owned[0]]['fields'],
            ...$propertyFields,
        ];
    }

    public function collectMethod(ReflectionMethod $method): void
    {
        $key = $method->getDeclaringClass()->getName() . '::' . $method->getName();
        if (isset($this->collectedMethods[$key])) {
            return;
        }
        $this->collectedMethods[$key] = true;

        $className = $method->getDeclaringClass()->getName();
        $current = null;
        foreach ($method->getAttributes() as $attribute) {
            $name = $attribute->getName();
            if (!in_array($name, [DefineSchema::class, SchemaField::class], true)) {
                continue;
            }

            try {
                $instance = $attribute->newInstance();
            } catch (Throwable $e) {
                $this->report->addWarning('schema', "Could not instantiate $name on $key: {$e->getMessage()}");
                continue;
            }

            if ($instance instanceof DefineSchema) {
                $current = $this->registerDefinition($instance, null, $method, $className);
            } elseif ($instance instanceof SchemaField) {
                if ($current === null) {
                    $this->report->addWarning('schema', "SchemaField on $key is not preceded by DefineSchema");
                    continue;
                }
                $this->definitions[$current]['fields'][] = ['attribute' => $instance, 'property' => null];
            }
        }
    }

    /**
     * Resolves every collected definition and registers it as a component schema.
     */
    public function resolveAll(): void
    {
        foreach (array_keys($this->definitions) as $name) {
            $this->resolveDefinition($name);
        }
    }

    /**
     * @return array<string, array<string, mixed>|stdClass>
     */
    public function schemas(): array
    {
        return $this->schemas;
    }

    /**
     * Resolves a schema name or class to a component `$ref`.
     *
     * @return array<string, mixed>|null
     */
    public function reference(string $reference): ?array
    {
        $reference = trim($reference);
        if ($reference === '') {
            return null;
        }

        if (str_starts_with($reference, '#/')) {
            return ['$ref' => $reference];
        }

        $schema = $this->resolveReference($reference);
        if ($schema === null) {
            return null;
        }

        $name = $this->aliases[$reference]
            ?? (isset($this->schemas[$reference]) ? $reference : null)
            ?? (class_exists(ltrim($reference, '\\')) ? class_basename($reference) : null);
        if ($name === null) {
            return null;
        }

        return ['$ref' => '#/components/schemas/' . $name];
    }

    /**
     * Resolves a schema name or class to its full schema.
     *
     * @return array<string, mixed>|stdClass|null
     */
    public function resolveReference(string $reference): array|stdClass|null
    {
        $reference = ltrim(trim($reference), '\\');
        if ($reference === '') {
            return null;
        }

        $alias = $this->aliases[$reference] ?? null;
        if ($alias !== null) {
            if (isset($this->definitions[$alias])) {
                return $this->resolveDefinition($alias);
            }
            if (isset($this->schemas[$alias])) {
                return $this->schemas[$alias];
            }
        }

        if (isset($this->definitions[$reference])) {
            return $this->resolveDefinition($reference);
        }
        if (isset($this->schemas[$reference])) {
            return $this->schemas[$reference];
        }

        if (!class_exists($reference)) {
            return null;
        }

        $this->collectClass($reference);
        $alias = $this->aliases[$reference] ?? null;
        if ($alias !== null) {
            if (isset($this->definitions[$alias])) {
                return $this->resolveDefinition($alias);
            }
            if (isset($this->schemas[$alias])) {
                return $this->schemas[$alias];
            }
        }

        if (is_subclass_of($reference, Model::class)) {
            return $this->discoverClassSchema($reference, $this->models->discover(...));
        }

        if (is_subclass_of($reference, JsonResource::class)) {
            if (is_subclass_of($reference, ResourceCollection::class)) {
                return null;
            }

            return $this->discoverClassSchema($reference, $this->resources->parse(...));
        }

        if (is_subclass_of($reference, FormRequest::class)) {
            return $this->discoverClassSchema($reference, $this->formRequests->discover(...));
        }

        return null;
    }

    /**
     * @param callable(string): (array<string, mixed>|null) $discover
     * @return array<string, mixed>|stdClass|null
     */
    private function discoverClassSchema(string $className, callable $discover): array|stdClass|null
    {
        $name = class_basename($className);
        if (isset($this->schemas[$name])) {
            $this->aliases[$className] = $name;

            return $this->schemas[$name];
        }

        $schema = $discover($className);
        if ($schema === null) {
            return null;
        }

        $this->register($name, $schema, $className);
        $this->aliases[$className] = $name;

        return $schema;
    }

    /**
     * @param ReflectionClass<object> $class
     * @return list<string> names of the definitions declared on the class
     */
    private function collectClassAttributes(ReflectionClass $class): array
    {
        $className = $class->getName();
        $owned = [];
        $current = null;

        foreach ($class->getAttributes() as $attribute) {
            $name = $attribute->getName();
            if (!in_array($name, [DefineSchema::class, SchemaField::class], true)) {
                continue;
            }

            try {
                $instance = $attribute->newInstance();
            } catch (Throwable $e) {
                $this->report->addWarning('schema', "Could not instantiate $name on $className: {$e->getMessage()}");
                continue;
            }

            if ($instance instanceof DefineSchema) {
                $current = $this->registerDefinition($instance, $class, null, $className);
                if ($current !== null) {
                    $owned[] = $current;
                }
            } elseif ($instance instanceof SchemaField) {
                if ($current === null) {
                    $this->report->addWarning('schema', "SchemaField on $className is not preceded by DefineSchema");
                    continue;
                }
                $this->definitions[$current]['fields'][] = ['attribute' => $instance, 'property' => null];
            }
        }

        return $owned;
    }

    /**
     * @param ReflectionClass<object>|null $class
     */
    private function registerDefinition(
        DefineSchema $define,
        ?ReflectionClass $class,
        ?ReflectionMethod $method,
        ?string $className,
    ): ?string {
        $name = trim($define->name);
        if ($name === '') {
            $this->report->addWarning('schema', 'DefineSchema requires a non-empty name');

            return null;
        }

        if (isset($this->definitions[$name])) {
            $this->report->addWarning('schema', "Duplicate schema definition: $name");

            return null;
        }

        $this->definitions[$name] = [
            'define' => $define,
            'class' => $class,
            'method' => $method,
            'fields' => [],
            'className' => $className,
        ];

        return $name;
    }

    /**
     * @param ReflectionClass<object> $class
     * @return list<FieldEntry>
     */
    private function propertyFields(ReflectionClass $class): array
    {
        $fields = [];
        foreach ($class->getProperties() as $property) {
            foreach ($property->getAttributes(SchemaField::class) as $attribute) {
                try {
                    $instance = $attribute->newInstance();
                } catch (Throwable $e) {
                    $this->report->addWarning(
                        'schema',
                        "Could not instantiate SchemaField on {$class->getName()}::\${$property->getName()}: "
                        . $e->getMessage(),
                    );
                    continue;
                }
                $fields[] = ['attribute' => $instance, 'property' => $property];
            }
        }

        return $fields;
    }

    /**
     * @return array<string, mixed>|stdClass|null
     */
    private function resolveDefinition(string $name): array|stdClass|null
    {
        if (array_key_exists($name, $this->resolved)) {
            return $this->resolved[$name];
        }

        $definition = $this->definitions[$name] ?? null;
        if ($definition === null) {
            return null;
        }

        if (isset($this->resolving[$name])) {
            $this->report->addWarning('schema', "Circular schema definition: $name");

            return null;
        }
        $this->resolving[$name] = true;

        $define = $definition['define'];
        $properties = [];
        $required = [];

        if ($define->merge !== [] && $define->allOf !== []) {
            $this->report->addWarning('schema', "Schema $name defines both merge and allOf; allOf takes precedence");
        }

        if ($define->allOf === []) {
            foreach ($define->merge as $source) {
                $merged = $this->resolveReference($source);
                if (!is_array($merged)) {
                    $this->report->addWarning('schema', "Could not merge schema source $source into $name");
                    continue;
                }

                $mergedProperties = $merged['properties'] ?? [];
                if ($mergedProperties instanceof stdClass) {
                    $mergedProperties = (array) $mergedProperties;
                }
                if (!is_array($mergedProperties)) {
                    $this->report->addWarning('schema', "Schema source $source has no object properties");
                    continue;
                }

                foreach ($mergedProperties as $key => $schema) {
                    $properties[(string) $key] = $schema;
                }

                $mergedRequired = $merged['required'] ?? [];
                if (is_array($mergedRequired)) {
                    foreach ($mergedRequired as $key) {
                        if (is_string($key) && !in_array($key, $required, true)) {
                            $required[] = $key;
                        }
                    }
                }
            }
        }

        if ($define->omit !== []) {
            foreach ($define->omit as $key) {
                unset($properties[$key]);
            }
            $required = array_values(array_diff($required, $define->omit));
        }

        if ($define->pick !== null) {
            $properties = array_intersect_key($properties, array_flip($define->pick));
            $required = array_values(array_intersect($required, $define->pick));
        }

        foreach ($definition['fields'] as $field) {
            $attribute = $field['attribute'];
            $property = $field['property'];
            $fieldName = $attribute->name ?? $property?->getName();
            if ($fieldName === null || $fieldName === '') {
                $this->report->addWarning('schema', "SchemaField in $name requires a name or property");
                continue;
            }

            $nullable = $attribute->nullable || $this->propertyAllowsNull($property);
            $properties[$fieldName] = $this->fieldSchema($attribute, $property, $name, $nullable);

            $isRequired = $attribute->required ?? !$nullable;
            if ($isRequired && !in_array($fieldName, $required, true)) {
                $required[] = $fieldName;
            } elseif (!$isRequired) {
                $required = array_values(array_diff($required, [$fieldName]));
            }
        }

        if ($define->allOf !== []) {
            $refs = [];
            foreach ($define->allOf as $source) {
                $ref = $this->reference($source);
                if ($ref === null) {
                    $this->report->addWarning('schema', "Could not resolve allOf schema source $source in $name");
                    continue;
                }
                $refs[] = $ref;
            }

            $local = ['type' => 'object', 'properties' => $properties === [] ? new stdClass() : $properties];
            if ($required !== []) {
                $local['required'] = $required;
            }

            if ($refs === []) {
                $schema = $local;
            } else {
                if ($properties !== []) {
                    $refs[] = $local;
                }
                $schema = ['allOf' => $refs];
            }
        } else {
            $schema = ['type' => 'object', 'properties' => $properties === [] ? new stdClass() : $properties];
            if ($required !== []) {
                $schema['required'] = $required;
            }
        }

        if ($define->description !== null && $define->description !== '') {
            $schema['description'] = $define->description;
        }

        unset($this->resolving[$name]);
        $this->resolved[$name] = $schema;
        $this->register($name, $schema, 'definition:' . $name);

        return $schema;
    }

    /**
     * @return array<string, mixed>|stdClass
     */
    private function fieldSchema(
        SchemaField $field,
        ?ReflectionProperty $property,
        string $definition,
        bool $nullable,
    ): array|stdClass {
        if ($field->ref !== null) {
            $schema = $this->reference($field->ref);
            if ($schema === null) {
                $this->report->addWarning('schema', "Could not resolve reference {$field->ref} in $definition");
                $schema = new stdClass();
            }
        } elseif ($field->type !== null) {
            $schema = $this->typeSchema($field->type);
            if ($field->items !== null) {
                $schema = ['type' => 'array', 'items' => $this->typeSchema($field->items)];
            } elseif ($field->type === 'array' && is_array($schema)) {
                $schema['items'] = new stdClass();
            }
        } elseif ($property !== null) {
            $schema = $this->propertySchema($property->getType());
        } else {
            $schema = ['type' => 'string'];
        }

        if (is_array($schema)) {
            if ($field->format !== null) {
                $schema['format'] = $field->format;
            }
            if ($field->description !== null && $field->description !== '') {
                $schema['description'] = $field->description;
            }
            if ($field->enum !== null) {
                $schema['enum'] = $field->enum;
            }
            if ($field->minimum !== null) {
                $schema['minimum'] = $field->minimum;
            }
            if ($field->maximum !== null) {
                $schema['maximum'] = $field->maximum;
            }
            if ($field->minLength !== null) {
                $schema['minLength'] = $field->minLength;
            }
            if ($field->maxLength !== null) {
                $schema['maxLength'] = $field->maxLength;
            }
            if ($field->pattern !== null) {
                $schema['pattern'] = $field->pattern;
            }
            if ($field->example !== null) {
                $schema['example'] = $field->example;
            }
        }

        return $nullable ? $this->nullable($schema) : $schema;
    }

    /**
     * Maps a primitive type name, enum class or registered schema reference to a schema.
     *
     * @return array<string, mixed>|stdClass
     */
    private function typeSchema(string $type): array|stdClass
    {
        $schema = match (strtolower($type)) {
            'string', 'str' => ['type' => 'string'],
            'int', 'integer' => ['type' => 'integer'],
            'float', 'double', 'number' => ['type' => 'number'],
            'bool', 'boolean' => ['type' => 'boolean'],
            'array' => ['type' => 'array'],
            'object' => ['type' => 'object'],
            'null' => ['type' => 'null'],
            'date' => ['type' => 'string', 'format' => 'date'],
            'datetime', 'date-time' => ['type' => 'string', 'format' => 'date-time'],
            default => null,
        };

        if ($schema !== null) {
            return $schema;
        }

        if (enum_exists($type)) {
            return PhpDocShapeParser::enumSchema($type);
        }

        $ref = $this->reference($type);
        if ($ref !== null) {
            return $ref;
        }

        return ['type' => $type];
    }

    /**
     * @return array<string, mixed>|stdClass
     */
    private function propertySchema(?ReflectionType $type): array|stdClass
    {
        if ($type instanceof ReflectionUnionType) {
            $schemas = [];
            $hasNull = false;
            foreach ($type->getTypes() as $member) {
                if ($member instanceof ReflectionNamedType && strtolower($member->getName()) === 'null') {
                    $hasNull = true;
                    continue;
                }
                $schemas[] = $member instanceof ReflectionNamedType
                    ? $this->namedTypeSchema($member)
                    : new stdClass();
            }

            if ($schemas === []) {
                return ['type' => 'null'];
            }

            $schema = count($schemas) === 1 ? $schemas[0] : ['anyOf' => $schemas];

            return $hasNull ? $this->nullable($schema) : $schema;
        }

        if (!$type instanceof ReflectionNamedType) {
            return new stdClass();
        }

        $schema = $this->namedTypeSchema($type);

        return $type->allowsNull() && strtolower($type->getName()) !== 'mixed'
            ? $this->nullable($schema)
            : $schema;
    }

    /**
     * @return array<string, mixed>|stdClass
     */
    private function namedTypeSchema(ReflectionNamedType $type): array|stdClass
    {
        $name = $type->getName();
        $schema = match (strtolower($name)) {
            'int' => ['type' => 'integer'],
            'float' => ['type' => 'number'],
            'string' => ['type' => 'string'],
            'bool' => ['type' => 'boolean'],
            'array', 'iterable' => ['type' => 'array'],
            'object' => ['type' => 'object'],
            'null' => ['type' => 'null'],
            'mixed' => new stdClass(),
            default => null,
        };

        if ($schema !== null) {
            return $schema;
        }

        if (enum_exists($name)) {
            return PhpDocShapeParser::enumSchema($name);
        }

        if (is_a($name, DateTimeInterface::class, true)) {
            return ['type' => 'string', 'format' => 'date-time'];
        }

        $ref = $this->reference($name);

        return $ref ?? ['type' => 'object'];
    }

    private function propertyAllowsNull(?ReflectionProperty $property): bool
    {
        $type = $property?->getType();

        return $type !== null && $type->allowsNull()
            && !($type instanceof ReflectionNamedType && strtolower($type->getName()) === 'mixed');
    }

    /**
     * @param array<string, mixed>|stdClass $schema
     * @return array<string, mixed>|stdClass
     */
    private function nullable(array|stdClass $schema): array|stdClass
    {
        if ($schema instanceof stdClass) {
            return $schema;
        }

        if (isset($schema['anyOf']) && is_array($schema['anyOf'])) {
            $schema['anyOf'][] = ['type' => 'null'];

            return $schema;
        }

        if (isset($schema['$ref'])) {
            return ['anyOf' => [$schema, ['type' => 'null']]];
        }

        $type = $schema['type'] ?? null;
        if (is_string($type)) {
            $schema['type'] = $type === 'null' ? 'null' : [$type, 'null'];
        } elseif (is_array($type) && !in_array('null', $type, true)) {
            $type[] = 'null';
            $schema['type'] = $type;
        }

        return $schema;
    }

    /**
     * @param array<string, mixed>|stdClass $schema
     */
    private function register(string $name, array|stdClass $schema, string $source): void
    {
        if (isset($this->schemas[$name])) {
            if (($this->sources[$name] ?? null) !== $source) {
                $this->report->addWarning('components', "Schema name $name is shared by multiple sources");
            }

            return;
        }

        $this->schemas[$name] = $schema;
        $this->sources[$name] = $source;
        $this->aliases[$name] ??= $name;
    }
}
