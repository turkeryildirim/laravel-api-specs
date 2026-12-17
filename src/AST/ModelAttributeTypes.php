<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\AST;

use Illuminate\Database\Eloquent\Model;
use ReflectionClass;
use stdClass;
use Throwable;

/**
 * Resolves the JSON Schema of a model's attributes from its declared types: casts and `@property` tags.
 */
class ModelAttributeTypes
{
    /** @var array<string, array<string, array<string, mixed>|stdClass>> */
    private array $cache = [];

    private readonly PhpDocShapeParser $docs;

    public function __construct(?PhpDocShapeParser $docs = null)
    {
        $this->docs = $docs ?? new PhpDocShapeParser();
    }

    /**
     * Casts win over `@property` tags because casts decide how an attribute is serialized.
     *
     * @return array<string, array<string, mixed>|stdClass> attribute name => schema
     */
    public function forModel(string $modelClass): array
    {
        if (!class_exists($modelClass) || isset($this->cache[$modelClass])) {
            return $this->cache[$modelClass] ?? [];
        }

        try {
            $reflection = new ReflectionClass($modelClass);
            $types = $this->declaredProperties($reflection);
            foreach ($this->casts($reflection) as $attribute => $cast) {
                $types[$attribute] = self::castToSchema($cast);
            }
        } catch (Throwable) {
            $types = [];
        }

        return $this->cache[$modelClass] = $types;
    }

    /**
     * Maps a cast to its schema. Unrecognized casts yield an unspecified schema; callers decide whether to guess.
     *
     * @return array<string, mixed>|stdClass
     */
    public static function castToSchema(string $cast): array|stdClass
    {
        if (enum_exists($cast)) {
            return PhpDocShapeParser::enumSchema($cast);
        }

        $segments = explode(':', strtolower($cast));
        if ($segments[0] === 'encrypted') {
            $inner = $segments[1] ?? 'string';

            return self::castToSchema($inner === '' ? 'string' : $inner);
        }

        return match ($segments[0]) {
            'string', 'hashed' => ['type' => 'string'],
            'int', 'integer', 'timestamp' => ['type' => 'integer'],
            'real', 'float', 'double' => ['type' => 'number', 'format' => $segments[0]],
            'decimal' => ['type' => 'number'],
            'bool', 'boolean' => ['type' => 'boolean'],
            'array' => ['type' => 'array', 'items' => new stdClass()],
            'json', 'object', 'collection' => ['type' => 'object'],
            'date', 'immutable_date' => ['type' => 'string', 'format' => 'date'],
            'datetime', 'custom_datetime', 'immutable_datetime', 'immutable_custom_datetime' => [
                'type' => 'string',
                'format' => 'date-time',
            ],
            default => self::castClassSchema($cast),
        };
    }

    /**
     * @return array<string, mixed>|stdClass
     */
    private static function castClassSchema(string $cast): array|stdClass
    {
        $sequenceCasts = ['AsArrayObject', 'AsCollection', 'AsEncryptedArrayObject', 'AsEnumArrayObject'];

        return in_array(class_basename($cast), [...$sequenceCasts, 'AsEnumCollection'], true)
            ? ['type' => 'array', 'items' => new stdClass()]
            : new stdClass();
    }

    /**
     * @param ReflectionClass<object> $reflection
     * @return array<string, string>
     */
    private function casts(ReflectionClass $reflection): array
    {
        if ($reflection->isAbstract() || !$reflection->isSubclassOf(Model::class)) {
            return [];
        }

        /** @var Model $model */
        $model = $reflection->newInstanceWithoutConstructor();

        return array_filter($model->getCasts(), 'is_string');
    }

    /**
     * @param ReflectionClass<object> $reflection
     * @return array<string, array<string, mixed>|stdClass>
     */
    private function declaredProperties(ReflectionClass $reflection): array
    {
        $doc = $reflection->getDocComment();
        if ($doc === false) {
            return [];
        }

        $namespace = $reflection->getNamespaceName();
        $resolve = static function (string $name) use ($namespace): string {
            $name = ltrim($name, '\\');

            return class_exists($name) || enum_exists($name) || interface_exists($name)
                ? $name
                : ($namespace . '\\' . $name);
        };

        return $this->docs->propertyTypes($doc, $resolve);
    }
}
