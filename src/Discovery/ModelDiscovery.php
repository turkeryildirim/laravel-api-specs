<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Discovery;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema as SchemaFacade;
use ReflectionClass;
use stdClass;
use Throwable;
use Turker\LaravelApiSpecs\Report\DiscoveryReport;

class ModelDiscovery
{
    /** @var array<string, array<string, mixed>> */
    private array $discovered = [];

    private readonly ClassFileScanner $scanner;

    public function __construct(
        private readonly DiscoveryReport $report,
        ?ClassFileScanner $scanner = null,
    ) {
        $this->scanner = $scanner ?? new ClassFileScanner();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function discover(string $modelClass): ?array
    {
        if (isset($this->discovered[$modelClass])) {
            return $this->discovered[$modelClass];
        }

        if (!class_exists($modelClass) || !is_subclass_of($modelClass, Model::class)) {
            return null;
        }

        try {
            $reflection = $this->reflectClassIfExists($modelClass);
            if ($reflection === null) {
                return null;
            }

            if ($reflection->isAbstract()) {
                return null;
            }

            /** @var Model $model */
            $model = $reflection->newInstanceWithoutConstructor();

            $schema = [
                'type' => 'object',
                'properties' => $this->buildProperties($model),
            ];

            $this->discovered[$modelClass] = $schema;

            $shortName = $reflection->getShortName();
            $count = count($schema['properties']);
            $this->report->addSuccess('model', "$shortName schema generated ($count properties)");

            return $schema;
        } catch (Throwable $e) {
            $this->report->addWarning('model', "Could not analyze $modelClass: " . $e->getMessage());
            return null;
        }
    }

    /**
     * @param array<int|string, string> $directories
     * @return array<string, array<string, mixed>>
     */
    public function discoverAll(array $directories): array
    {
        $models = [];
        $sources = [];

        foreach ($directories as $directory) {
            foreach ($this->scanner->phpFiles($directory) as $file) {
                $className = $this->scanner->classFromFile($file);
                if ($className === null || !is_subclass_of($className, Model::class)) {
                    continue;
                }

                $schema = $this->discover($className);
                if ($schema !== null) {
                    $name = class_basename($className);
                    if (isset($sources[$name]) && $sources[$name] !== $className) {
                        $this->report->addWarning('model', "Schema name $name is shared by multiple models");
                        continue;
                    }
                    $sources[$name] = $className;
                    $models[$name] = $schema;
                }
            }
        }

        return $models;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function buildProperties(Model $model): array
    {
        $properties = [];
        $casts = $model->getCasts();
        $hidden = $model->getHidden();
        $visible = $model->getVisible();

        /** @var list<string> $columns */
        $columns = rescue(
            static fn (): array => SchemaFacade::getColumnListing($model->getTable()),
            [],
            report: false,
        );

        if ($columns === []) {
            $columns = $this->inferColumnsFromFillable($model);
        }

        foreach ($columns as $column) {
            if (in_array($column, $hidden, true)) {
                continue;
            }

            if ($visible !== [] && !in_array($column, $visible, true)) {
                continue;
            }

            $properties[$column] = $this->mapColumnType($column, $casts);
        }

        return $properties;
    }

    /**
     * @param array<string, string> $casts
     * @return array<string, mixed>
     */
    private function mapColumnType(string $column, array $casts): array
    {
        if (isset($casts[$column])) {
            return $this->castToSchemaType($casts[$column]);
        }

        $name = strtolower($column);
        if (str_contains($name, '_id') || $name === 'id') {
            return ['type' => 'integer'];
        }
        if (
            str_contains($name, 'created_at')
            || str_contains($name, 'updated_at')
            || str_contains($name, 'deleted_at')
            || str_ends_with($name, '_at')
        ) {
            return ['type' => 'string', 'format' => 'date-time'];
        }
        if (str_ends_with($name, '_date') || str_starts_with($name, 'date_') || $name === 'date') {
            return ['type' => 'string', 'format' => 'date'];
        }
        if (str_starts_with($name, 'is_') || str_starts_with($name, 'has_')) {
            return ['type' => 'boolean'];
        }
        if (str_contains($name, 'price') || str_contains($name, 'amount') || str_contains($name, 'total')) {
            return ['type' => 'number', 'format' => 'double'];
        }
        if (str_starts_with($name, 'count') || str_ends_with($name, '_count')) {
            return ['type' => 'integer'];
        }
        if ($name === 'email') {
            return ['type' => 'string', 'format' => 'email'];
        }
        if ($name === 'uuid' || str_ends_with($name, '_uuid')) {
            return ['type' => 'string', 'format' => 'uuid'];
        }

        return ['type' => 'string'];
    }

    /**
     * @return array<string, mixed>
     */
    private function castToSchemaType(string $cast): array
    {
        $baseCast = explode(':', $cast)[0];

        return match ($baseCast) {
            'int', 'integer', 'timestamp' => ['type' => 'integer'],
            'real', 'float', 'double' => ['type' => 'number', 'format' => $baseCast],
            'decimal' => ['type' => 'number'],
            'bool', 'boolean' => ['type' => 'boolean'],
            'array' => ['type' => 'array', 'items' => new stdClass()],
            'json', 'object', 'collection' => ['type' => 'object'],
            'date' => ['type' => 'string', 'format' => 'date'],
            'datetime',
            'custom_datetime',
            'immutable_datetime',
            'immutable_custom_datetime' => ['type' => 'string', 'format' => 'date-time'],
            default => ['type' => 'string'],
        };
    }

    /**
     * @return list<string>
     */
    private function inferColumnsFromFillable(Model $model): array
    {
        $columns = array_values($model->getFillable());

        if ($columns === []) {
            return [];
        }

        if (!in_array('id', $columns, true)) {
            array_unshift($columns, 'id');
        }

        if ($model->usesTimestamps()) {
            $columns[] = 'created_at';
            $columns[] = 'updated_at';
        }

        return $columns;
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
}
