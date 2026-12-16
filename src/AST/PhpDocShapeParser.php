<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\AST;

use DateTimeInterface;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprIntegerNode;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprStringNode;
use PHPStan\PhpDocParser\Ast\Type\ArrayShapeNode;
use PHPStan\PhpDocParser\Ast\Type\ArrayTypeNode;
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
use stdClass;
use Throwable;

/**
 * Reads the PHPDoc `@return array{...}` shape of a resource's toArray() and maps it to JSON Schema.
 */
class PhpDocShapeParser
{
    /**
     * @param callable(string): string $resolveClass maps a docblock class name to a fully qualified name
     * @return array{properties: array<string, mixed>, required: list<string>}|null
     */
    public function parse(string $docComment, callable $resolveClass): ?array
    {
        try {
            $config = new ParserConfig([]);
            $constExpr = new ConstExprParser($config);
            $parser = new PhpDocParser($config, new TypeParser($config, $constExpr), $constExpr);
            $tokens = new TokenIterator((new Lexer($config))->tokenize($docComment));
            $returns = $parser->parse($tokens)->getReturnTagValues();
        } catch (Throwable) {
            return null;
        }

        $type = $returns[0]->type ?? null;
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

    private function keyName(mixed $key): ?string
    {
        return match (true) {
            $key instanceof ConstExprStringNode => $key->value,
            $key instanceof ConstExprIntegerNode => $key->value,
            $key instanceof IdentifierTypeNode => $key->name,
            default => null,
        };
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
            $schemas[] = $this->map($member, $resolveClass);
        }

        if ($schemas === []) {
            return ['type' => 'null'];
        }
        $schema = count($schemas) === 1 ? $schemas[0] : ['anyOf' => $schemas];

        return $hasNull ? $this->nullable($schema) : $schema;
    }

    /**
     * @param callable(string): string $resolveClass
     * @return array<string, mixed>|stdClass
     */
    private function mapGeneric(GenericTypeNode $type, callable $resolveClass): array|stdClass
    {
        $name = strtolower((string) $type->type);
        $arguments = $type->genericTypes;

        if (in_array($name, ['list', 'non-empty-list'], true) && isset($arguments[0])) {
            return ['type' => 'array', 'items' => $this->map($arguments[0], $resolveClass)];
        }

        if (in_array($name, ['array', 'non-empty-array'], true)) {
            if (count($arguments) === 1) {
                return ['type' => 'array', 'items' => $this->map($arguments[0], $resolveClass)];
            }
            if (count($arguments) === 2) {
                $key = $arguments[0] instanceof IdentifierTypeNode ? strtolower($arguments[0]->name) : '';
                $value = $this->map($arguments[1], $resolveClass);
                if (in_array($key, ['string', 'non-empty-string'], true)) {
                    return ['type' => 'object', 'additionalProperties' => $value];
                }

                return ['type' => 'array', 'items' => $value];
            }
        }

        return new stdClass();
    }

    /**
     * @param callable(string): string $resolveClass
     * @return array<string, mixed>
     */
    private function mapShape(ArrayShapeNode $type, callable $resolveClass): array
    {
        if ($type->kind === ArrayShapeNode::KIND_LIST || $type->kind === ArrayShapeNode::KIND_NON_EMPTY_LIST) {
            $variants = [];
            foreach ($type->items as $item) {
                $variants[json_encode($this->map($item->valueType, $resolveClass))] = $this->map(
                    $item->valueType,
                    $resolveClass,
                );
            }
            $variants = array_values($variants);

            return match (count($variants)) {
                0 => ['type' => 'array'],
                1 => ['type' => 'array', 'items' => $variants[0]],
                default => ['type' => 'array', 'items' => ['anyOf' => $variants]],
            };
        }

        $parsed = [];
        foreach ($type->items as $item) {
            $name = $this->keyName($item->keyName);
            if ($name !== null) {
                $parsed[$name] = [$this->map($item->valueType, $resolveClass), $item->optional];
            }
        }

        $schema = ['type' => 'object', 'properties' => array_map(static fn (array $entry) => $entry[0], $parsed)];
        $required = array_keys(array_filter($parsed, static fn (array $entry): bool => !$entry[1]));
        if ($required !== []) {
            $schema['required'] = array_map('strval', $required);
        }
        if ($schema['properties'] === []) {
            $schema['properties'] = new stdClass();
        }

        return $schema;
    }

    /**
     * @param callable(string): string $resolveClass
     * @return array<string, mixed>|stdClass
     */
    private function mapIdentifier(string $name, callable $resolveClass): array|stdClass
    {
        switch (strtolower($name)) {
            case 'string':
            case 'non-empty-string':
            case 'numeric-string':
            case 'literal-string':
            case 'class-string':
                return ['type' => 'string'];
            case 'int':
            case 'integer':
            case 'positive-int':
            case 'negative-int':
            case 'non-negative-int':
            case 'non-positive-int':
                return ['type' => 'integer'];
            case 'float':
            case 'double':
                return ['type' => 'number'];
            case 'bool':
            case 'boolean':
            case 'true':
            case 'false':
                return ['type' => 'boolean'];
            case 'null':
                return ['type' => 'null'];
            case 'array':
            case 'list':
                return ['type' => 'array'];
            case 'object':
                return ['type' => 'object'];
            case 'mixed':
                return new stdClass();
        }

        $class = $resolveClass($name);
        if (!class_exists($class) && !interface_exists($class)) {
            return new stdClass();
        }

        if (is_a($class, DateTimeInterface::class, true)) {
            return ['type' => 'string', 'format' => 'date-time'];
        }

        return is_subclass_of($class, JsonResource::class) && !is_subclass_of($class, ResourceCollection::class)
            ? ['$ref' => '#/components/schemas/' . class_basename($class)]
            : new stdClass();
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
