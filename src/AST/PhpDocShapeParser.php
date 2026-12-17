<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\AST;

use BackedEnum;
use DateTimeInterface;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprFalseNode;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprFloatNode;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprIntegerNode;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprNode;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprNullNode;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprStringNode;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprTrueNode;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstFetchNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\MixinTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\PropertyTagValueNode;
use PHPStan\PhpDocParser\Ast\Type\ArrayShapeNode;
use PHPStan\PhpDocParser\Ast\Type\ArrayTypeNode;
use PHPStan\PhpDocParser\Ast\Type\ConstTypeNode;
use PHPStan\PhpDocParser\Ast\Type\GenericTypeNode;
use PHPStan\PhpDocParser\Ast\Type\IdentifierTypeNode;
use PHPStan\PhpDocParser\Ast\Type\NullableTypeNode;
use PHPStan\PhpDocParser\Ast\Type\TypeNode;
use PHPStan\PhpDocParser\Ast\Type\UnionTypeNode;
use PHPStan\PhpDocParser\Lexer\Lexer;
use PHPStan\PhpDocParser\ParserConfig;
use PHPStan\PhpDocParser\Parser\ConstExprParser;
use PHPStan\PhpDocParser\Parser\PhpDocParser;
use PHPStan\PhpDocParser\Parser\TokenIterator;
use PHPStan\PhpDocParser\Parser\TypeParser;
use ReflectionClassConstant;
use ReflectionEnum;
use ReflectionNamedType;
use stdClass;
use Throwable;
use Traversable;

/**
 * Reads PHPDoc type information, such as `@return array{...}` shapes and `@property` tags, and maps it to JSON Schema.
 */
class PhpDocShapeParser
{
    /**
     * @param callable(string): string $resolveClass maps a docblock class name to a fully qualified name
     * @return array{properties: array<string, mixed>, required: list<string>}|null
     */
    public function parse(string $docComment, callable $resolveClass): ?array
    {
        $node = $this->docNode($docComment);
        $type = $node === null ? null : ($node->getReturnTagValues()[0]->type ?? null);
        if (!$type instanceof ArrayShapeNode) {
            return null;
        }

        $properties = [];
        $required = [];
        foreach ($type->items as $item) {
            $name = $this->keyName($item->keyName);
            if ($name === null) {
                continue;
            }

            $properties[$name] = $this->map($item->valueType, $resolveClass);
            if (!$item->optional) {
                $required[] = $name;
            }
        }

        return ['properties' => $properties, 'required' => $required];
    }

    /**
     * Types declared with `@property`, `@property-read` and `@property-write` tags.
     *
     * @param callable(string): string $resolveClass
     * @return array<string, array<string, mixed>|stdClass> property name => schema
     */
    public function propertyTypes(string $docComment, callable $resolveClass): array
    {
        $node = $this->docNode($docComment);
        $types = [];

        foreach (['@property', '@property-read', '@property-write'] as $tag) {
            foreach ($node === null ? [] : $node->getTagsByName($tag) as $phpDocTag) {
                $value = $phpDocTag->value;
                if ($value instanceof PropertyTagValueNode) {
                    $types[ltrim($value->propertyName, '$')] = $this->map($value->type, $resolveClass);
                }
            }
        }

        return $types;
    }

    /**
     * Class names listed by a tag such as `@mixin`.
     *
     * @param callable(string): string $resolveClass
     * @return list<string>
     */
    public function tagClassNames(string $docComment, string $tag, callable $resolveClass): array
    {
        $node = $this->docNode($docComment);
        $names = [];

        foreach ($node === null ? [] : $node->getTagsByName($tag) as $phpDocTag) {
            $value = $phpDocTag->value;
            $name = $value instanceof MixinTagValueNode && $value->type instanceof IdentifierTypeNode
                ? $value->type->name
                : explode(' ', trim((string) $value))[0];
            if ($name !== '') {
                $names[] = $resolveClass($name);
            }
        }

        return $names;
    }

    /**
     * Describes an enum by its backing values, or by its case names when it is not backed.
     *
     * @return array{type: string, enum: list<int|string>}|stdClass
     */
    public static function enumSchema(string $enumClass): array|stdClass
    {
        if (!enum_exists($enumClass)) {
            return new stdClass();
        }

        $values = [];
        foreach ($enumClass::cases() as $case) {
            $values[] = $case instanceof BackedEnum ? $case->value : $case->name;
        }

        $backing = (new ReflectionEnum($enumClass))->getBackingType();
        $isInt = $backing instanceof ReflectionNamedType && $backing->getName() === 'int';

        return ['type' => $isInt ? 'integer' : 'string', 'enum' => $values];
    }

    /**
     * @param callable(string): string $resolveClass
     * @return array<string, mixed>|stdClass
     */
    public function map(TypeNode $type, callable $resolveClass): array|stdClass
    {
        if ($type instanceof NullableTypeNode) {
            return $this->nullable($this->map($type->type, $resolveClass));
        }

        if ($type instanceof UnionTypeNode) {
            return $this->mapUnion($type, $resolveClass);
        }

        if ($type instanceof ConstTypeNode) {
            return $this->mapConst($type->constExpr, $resolveClass);
        }

        if ($type instanceof ArrayTypeNode) {
            return ['type' => 'array', 'items' => $this->map($type->type, $resolveClass)];
        }

        if ($type instanceof GenericTypeNode) {
            return $this->mapGeneric($type, $resolveClass);
        }

        if ($type instanceof ArrayShapeNode) {
            return $this->mapShape($type, $resolveClass);
        }

        if ($type instanceof IdentifierTypeNode) {
            return $this->mapIdentifier($type->name, $resolveClass);
        }

        return new stdClass();
    }

    /**
     * Shape keys keep integer indexes as integers, so list-indexed shapes are recognized as lists.
     */
    private function shapeKey(mixed $key): int|string|null
    {
        return $key instanceof ConstExprIntegerNode ? (int) $key->value : $this->keyName($key);
    }

    private function keyName(mixed $key): ?string
    {
        return match (true) {
            $key instanceof ConstExprStringNode => $key->value,
            $key instanceof ConstExprIntegerNode => $key->value,
            $key instanceof IdentifierTypeNode => $key->name,
            default => null,
        };
    }

    private function docNode(string $docComment): ?PhpDocNode
    {
        try {
            $config = new ParserConfig([]);
            $constExpr = new ConstExprParser($config);
            $parser = new PhpDocParser($config, new TypeParser($config, $constExpr), $constExpr);
            $tokens = new TokenIterator((new Lexer($config))->tokenize($docComment));

            return $parser->parse($tokens);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param callable(string): string $resolveClass
     * @return array<string, mixed>|stdClass
     */
    private function mapConst(ConstExprNode $const, callable $resolveClass): array|stdClass
    {
        return match (true) {
            $const instanceof ConstExprStringNode => ['type' => 'string', 'enum' => [$const->value]],
            $const instanceof ConstExprIntegerNode => ['type' => 'integer', 'enum' => [(int) $const->value]],
            $const instanceof ConstExprFloatNode => ['type' => 'number', 'enum' => [(float) $const->value]],
            $const instanceof ConstExprTrueNode, $const instanceof ConstExprFalseNode => ['type' => 'boolean'],
            $const instanceof ConstExprNullNode => ['type' => 'null'],
            $const instanceof ConstFetchNode => $this->mapConstFetch($const, $resolveClass),
            default => new stdClass(),
        };
    }

    /**
     * Resolves an enum case or a class constant to the schema of its value.
     *
     * @param callable(string): string $resolveClass
     * @return array<string, mixed>|stdClass
     */
    private function mapConstFetch(ConstFetchNode $const, callable $resolveClass): array|stdClass
    {
        $class = $resolveClass($const->className);
        if (enum_exists($class)) {
            foreach ($class::cases() as $case) {
                if ($case->name === $const->name) {
                    $value = $case instanceof BackedEnum ? $case->value : $case->name;

                    return ['type' => is_int($value) ? 'integer' : 'string', 'enum' => [$value]];
                }
            }

            return new stdClass();
        }

        if (!class_exists($class)) {
            return new stdClass();
        }

        try {
            return $this->valueSchema((new ReflectionClassConstant($class, $const->name))->getValue());
        } catch (Throwable) {
            return new stdClass();
        }
    }

    /**
     * @return array<string, mixed>|stdClass
     */
    private function valueSchema(mixed $value): array|stdClass
    {
        if ($value instanceof BackedEnum) {
            return ['type' => is_int($value->value) ? 'integer' : 'string', 'enum' => [$value->value]];
        }

        if (is_scalar($value)) {
            $type = match (true) {
                is_int($value) => 'integer',
                is_float($value) => 'number',
                is_bool($value) => 'boolean',
                default => 'string',
            };

            return ['type' => $type, 'enum' => [$value]];
        }

        if (is_array($value)) {
            return array_is_list($value) ? ['type' => 'array'] : ['type' => 'object'];
        }

        return new stdClass();
    }

    /**
     * @param callable(string): string $resolveClass
     * @return array<string, mixed>|stdClass
     */
    private function mapUnion(UnionTypeNode $type, callable $resolveClass): array|stdClass
    {
        $hasNull = false;
        $schemas = [];
        foreach ($type->types as $member) {
            if ($member instanceof IdentifierTypeNode && strtolower($member->name) === 'null') {
                $hasNull = true;
                continue;
            }

            $mapped = $this->map($member, $resolveClass);
            $merged = false;
            foreach ($schemas as $index => $schema) {
                $combined = $this->combine($schema, $mapped);
                if ($combined !== null) {
                    $schemas[$index] = $combined;
                    $merged = true;
                    break;
                }
            }

            if (!$merged) {
                $schemas[] = $mapped;
            }
        }

        if ($schemas === []) {
            return ['type' => 'null'];
        }

        $schema = count($schemas) === 1 ? $schemas[0] : ['anyOf' => $schemas];

        return $hasNull ? $this->nullable($schema) : $schema;
    }

    /**
     * Merges two union members into one schema when it can express both: literals of one type, or integer with number.
     *
     * @param array<string, mixed>|stdClass $schema
     * @param array<string, mixed>|stdClass $other
     * @return array<string, mixed>|null
     */
    private function combine(array|stdClass $schema, array|stdClass $other): ?array
    {
        if (
            !is_array($schema)
            || !is_array($other)
            || !is_string($schema['type'] ?? null)
            || array_diff(array_keys($schema), ['type', 'enum']) !== []
            || array_diff(array_keys($other), ['type', 'enum']) !== []
        ) {
            return null;
        }

        if ($schema === $other) {
            return $schema;
        }

        $types = [$schema['type'], $other['type']];
        $enum = $schema['enum'] ?? null;
        $otherEnum = $other['enum'] ?? null;

        if (
            in_array('integer', $types, true)
            && in_array('number', $types, true)
        ) {
            if (count($schema) === 1 && count($other) === 1) {
                return ['type' => 'number'];
            }

            if (is_array($enum) && is_array($otherEnum)) {
                return ['type' => 'number', 'enum' => array_values(array_unique([...$enum, ...$otherEnum]))];
            }
        }

        if ($schema['type'] !== $other['type'] || !is_array($enum) || !is_array($otherEnum)) {
            return null;
        }

        return ['type' => $schema['type'], 'enum' => array_values(array_unique([...$enum, ...$otherEnum]))];
    }

    /**
     * @param callable(string): string $resolveClass
     * @return array<string, mixed>|stdClass
     */
    private function mapGeneric(GenericTypeNode $type, callable $resolveClass): array|stdClass
    {
        $name = strtolower((string) $type->type);
        $arguments = $type->genericTypes;

        if ($name === 'int' && count($arguments) === 2) {
            return $this->intRange($arguments[0], $arguments[1]);
        }

        if (in_array($name, ['list', 'non-empty-list'], true) && isset($arguments[0])) {
            $schema = ['type' => 'array', 'items' => $this->map($arguments[0], $resolveClass)];
            if ($name === 'non-empty-list') {
                $schema['minItems'] = 1;
            }

            return $schema;
        }

        $isSequence = in_array($name, ['array', 'non-empty-array', 'iterable'], true)
            || $this->isTraversable((string) $type->type, $resolveClass);
        if (!$isSequence || !in_array(count($arguments), [1, 2], true)) {
            return new stdClass();
        }

        if (count($arguments) === 1) {
            $schema = ['type' => 'array', 'items' => $this->map($arguments[0], $resolveClass)];
        } else {
            $key = $arguments[0] instanceof IdentifierTypeNode ? strtolower($arguments[0]->name) : '';
            $value = $this->map($arguments[1], $resolveClass);
            $schema = in_array($key, ['string', 'non-empty-string'], true)
                ? ['type' => 'object', 'additionalProperties' => $value]
                : ['type' => 'array', 'items' => $value];
        }

        if (in_array($name, ['non-empty-array', 'non-empty-iterable'], true)) {
            $schema[$schema['type'] === 'object' ? 'minProperties' : 'minItems'] = 1;
        }

        return $schema;
    }

    /**
     * @return array<string, mixed>
     */
    private function intRange(TypeNode $min, TypeNode $max): array
    {
        $schema = ['type' => 'integer'];
        foreach (['minimum' => $min, 'maximum' => $max] as $keyword => $bound) {
            $const = $bound instanceof ConstTypeNode ? $bound->constExpr : null;
            if ($const instanceof ConstExprIntegerNode) {
                $schema[$keyword] = (int) $const->value;
            }
        }

        return $schema;
    }

    /**
     * @param callable(string): string $resolveClass
     */
    private function isTraversable(string $name, callable $resolveClass): bool
    {
        return is_a($resolveClass($name), Traversable::class, true);
    }

    /**
     * @param callable(string): string $resolveClass
     * @return array<string, mixed>
     */
    private function mapShape(ArrayShapeNode $type, callable $resolveClass): array
    {
        $nonEmptyKinds = [ArrayShapeNode::KIND_NON_EMPTY_LIST, ArrayShapeNode::KIND_NON_EMPTY_ARRAY];
        $nonEmpty = in_array($type->kind, $nonEmptyKinds, true);
        if ($type->kind === ArrayShapeNode::KIND_LIST || $type->kind === ArrayShapeNode::KIND_NON_EMPTY_LIST) {
            $variants = [];
            foreach ($type->items as $item) {
                $variants[json_encode($this->map($item->valueType, $resolveClass), JSON_THROW_ON_ERROR)] = $this->map(
                    $item->valueType,
                    $resolveClass,
                );
            }
            $variants = array_values($variants);

            $schema = match (count($variants)) {
                0 => ['type' => 'array'],
                1 => ['type' => 'array', 'items' => $variants[0]],
                default => ['type' => 'array', 'items' => ['anyOf' => $variants]],
            };
            if ($nonEmpty) {
                $schema['minItems'] = 1;
            }

            return $schema;
        }

        $parsed = [];
        foreach ($type->items as $item) {
            $key = $this->shapeKey($item->keyName);
            if ($key !== null) {
                $parsed[$key] = [$this->map($item->valueType, $resolveClass), $item->optional];
            }
        }

        $schema = ['type' => 'object', 'properties' => array_map(static fn (array $entry) => $entry[0], $parsed)];
        $required = array_keys(array_filter($parsed, static fn (array $entry): bool => !$entry[1]));
        if ($required !== []) {
            $schema['required'] = array_map('strval', $required);
        }

        if ($nonEmpty) {
            $schema['minProperties'] = 1;
        }

        if ($schema['properties'] === []) {
            $schema['properties'] = new stdClass();
        } elseif (array_is_list($schema['properties'])) {
            // JSON Schema requires `properties` to be an object, also when the keys are list indexes.
            $schema['properties'] = (object) $schema['properties'];
        }

        return $schema;
    }

    /**
     * @param callable(string): string $resolveClass
     * @return array<string, mixed>|stdClass
     */
    private function mapIdentifier(string $name, callable $resolveClass): array|stdClass
    {
        $schema = match (strtolower($name)) {
            'string', 'numeric-string', 'literal-string', 'class-string', 'non-falsy-string' => ['type' => 'string'],
            'non-empty-string' => ['type' => 'string', 'minLength' => 1],
            'int', 'integer' => ['type' => 'integer'],
            'positive-int' => ['type' => 'integer', 'minimum' => 1],
            'negative-int' => ['type' => 'integer', 'maximum' => -1],
            'non-negative-int' => ['type' => 'integer', 'minimum' => 0],
            'non-positive-int' => ['type' => 'integer', 'maximum' => 0],
            'float', 'double' => ['type' => 'number'],
            'bool', 'boolean', 'true', 'false' => ['type' => 'boolean'],
            'null' => ['type' => 'null'],
            'array', 'list', 'iterable', 'traversable' => ['type' => 'array'],
            'object' => ['type' => 'object'],
            'scalar' => ['type' => ['boolean', 'integer', 'number', 'string']],
            'array-key' => ['type' => ['integer', 'string']],
            'mixed' => new stdClass(),
            default => null,
        };

        if ($schema !== null) {
            return $schema;
        }

        $class = $resolveClass($name);
        if (enum_exists($class)) {
            return self::enumSchema($class);
        }

        if (!class_exists($class) && !interface_exists($class)) {
            return new stdClass();
        }

        // A collection serializes to an envelope object, not to a list, although it is traversable.
        if (is_subclass_of($class, JsonResource::class)) {
            return is_subclass_of($class, ResourceCollection::class)
                ? new stdClass()
                : ['$ref' => '#/components/schemas/' . class_basename($class)];
        }

        if (is_a($class, DateTimeInterface::class, true)) {
            return ['type' => 'string', 'format' => 'date-time'];
        }

        return is_a($class, Traversable::class, true) ? ['type' => 'array'] : new stdClass();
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
        }

        return $schema;
    }
}
