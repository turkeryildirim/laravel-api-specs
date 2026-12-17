<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\AST;

use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\ResourceCollection;
use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;
use ReflectionClass;
use ReflectionClassConstant;
use stdClass;
use Throwable;

class ResourceParser
{
    private readonly ModelAttributeTypes $modelTypes;

    public function __construct(?ModelAttributeTypes $modelTypes = null)
    {
        $this->modelTypes = $modelTypes ?? new ModelAttributeTypes();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function parse(string $resourceClass): ?array
    {
        if (!class_exists($resourceClass)) {
            return null;
        }

        $reflection = $this->reflectClassIfExists($resourceClass);
        if ($reflection === null) {
            return null;
        }

        if (!$reflection->hasMethod('toArray')) {
            return null;
        }

        $filename = $reflection->getFileName();
        if ($filename === false || !file_exists($filename)) {
            return null;
        }

        $code = file_get_contents($filename);
        if ($code === false) {
            return null;
        }

        $parser = (new ParserFactory())->createForNewestSupportedVersion();

        try {
            $ast = $parser->parse($code);
        } catch (Throwable) {
            return null;
        }

        if ($ast === null) {
            return null;
        }

        $targetClass = $reflection->getShortName();
        $collected = $this->collectedClass($resourceClass);
        $collectedName = $collected === null ? null : (new ReflectionClass($collected))->getShortName();

        $visitor = new class (
            $targetClass,
            new PhpDocShapeParser(),
            $collectedName,
            $this->modelTypes,
            $resourceClass,
        ) extends NodeVisitorAbstract {
            private const DATE_TIME = ['type' => 'string', 'format' => 'date-time'];

            /**
             * Return types of method names that mean one thing in the Laravel and Carbon APIs.
             *
             * @var array<string, array<string, mixed>>
             */
            private const METHOD_TYPES = [
                'count' => ['type' => 'integer'],
                'getTimestamp' => ['type' => 'integer'],
                'sum' => ['type' => 'number'],
                'avg' => ['type' => 'number'],
                'average' => ['type' => 'number'],
                'isEmpty' => ['type' => 'boolean'],
                'isNotEmpty' => ['type' => 'boolean'],
                'pluck' => ['type' => 'array'],
                'keys' => ['type' => 'array'],
                'values' => ['type' => 'array'],
                'flatten' => ['type' => 'array'],
                'map' => ['type' => 'array'],
                'filter' => ['type' => 'array'],
                'all' => ['type' => 'array'],
                'toJson' => ['type' => 'string'],
                'format' => ['type' => 'string'],
                'diffForHumans' => ['type' => 'string'],
                'toIso8601String' => self::DATE_TIME,
                'toDateString' => ['type' => 'string', 'format' => 'date'],
            ];

            /** @var array<string, mixed>|null */
            public ?array $schema = null;
            private bool $isTargetClass = false;
            private string $namespace = '';

            /** @var array<string, string> */
            private array $imports = [];

            /** @var array<string, array<string, mixed>|stdClass> */
            private array $declared = [];

            public function __construct(
                private readonly string $targetClass,
                private readonly PhpDocShapeParser $shapes,
                private readonly ?string $collectedName,
                private readonly ModelAttributeTypes $modelTypes,
                private readonly string $resourceClass,
            ) {
            }

            public function enterNode(Node $node): ?int
            {
                if ($node instanceof Node\Stmt\Namespace_) {
                    $this->namespace = $node->name?->toString() ?? '';
                }

                if ($node instanceof Node\Stmt\Use_ && $node->type === Node\Stmt\Use_::TYPE_NORMAL) {
                    foreach ($node->uses as $use) {
                        $this->imports[strtolower($use->getAlias()->toString())] = $use->name->toString();
                    }
                }

                if ($node instanceof Node\Stmt\GroupUse) {
                    foreach ($node->uses as $use) {
                        // The type is set on the group for function and const imports and on the items otherwise.
                        if ($node->type === Node\Stmt\Use_::TYPE_NORMAL || $use->type === Node\Stmt\Use_::TYPE_NORMAL) {
                            $this->imports[strtolower($use->getAlias()->toString())] =
                                $node->prefix->toString() . '\\' . $use->name->toString();
                        }
                    }
                }

                if ($node instanceof Node\Stmt\Class_) {
                    $this->isTargetClass = $node->name?->toString() === $this->targetClass;
                    $doc = $this->isTargetClass ? $node->getDocComment() : null;
                    if ($doc !== null) {
                        $this->declared = $this->declaredTypes($doc->getText());
                    }
                }

                return null;
            }

            /**
             * Attribute types declared by the resource's own `@property` tags and by the model it mixes in.
             *
             * @return array<string, array<string, mixed>|stdClass>
             */
            private function declaredTypes(string $doc): array
            {
                $types = $this->shapes->propertyTypes($doc, $this->resolveClass(...));
                foreach ($this->shapes->tagClassNames($doc, '@mixin', $this->resolveClass(...)) as $class) {
                    if (class_exists($class) && is_subclass_of($class, Model::class)) {
                        return array_merge($this->modelTypes->forModel($class), $types);
                    }
                }

                return $types;
            }

            public function leaveNode(Node $node): ?int
            {
                if ($node instanceof Node\Stmt\Class_) {
                    $this->isTargetClass = false;

                    return null;
                }

                if (!$node instanceof Node\Stmt\ClassMethod) {
                    return null;
                }

                if (!$this->isTargetClass || $node->name->name !== 'toArray') {
                    return null;
                }

                $this->schema = $this->applyDocShape($this->extractReturnArray($node), $node);

                return null;
            }

            /**
             * @param array<string, mixed>|null $schema
             * @return array<string, mixed>|null
             */
            private function applyDocShape(?array $schema, Node\Stmt\ClassMethod $method): ?array
            {
                $doc = $method->getDocComment();
                $shape = $doc === null ? null : $this->shapes->parse($doc->getText(), $this->resolveClass(...));
                if ($shape === null) {
                    return $schema;
                }

                $schema ??= ['type' => 'object', 'properties' => []];
                $inferred = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
                foreach ($shape['properties'] as $key => $shapeProperty) {
                    $shape['properties'][$key] = $this->keepInferredKeywords($shapeProperty, $inferred[$key] ?? null);
                }

                $schema['properties'] = array_merge($inferred, $shape['properties']);
                if ($shape['required'] !== []) {
                    $schema['required'] = $shape['required'];
                }

                return $schema;
            }

            /**
             * A shape entry that repeats the inferred type keeps inferred keywords, such as a date-time format.
             *
             * @param array<string, mixed>|stdClass $shapeProperty
             * @param array<string, mixed>|stdClass|null $inferred
             * @return array<string, mixed>|stdClass
             */
            private function keepInferredKeywords(
                array|stdClass $shapeProperty,
                array|stdClass|null $inferred,
            ): array|stdClass {
                $shapeType = is_array($shapeProperty) ? ($shapeProperty['type'] ?? null) : null;

                return is_string($shapeType) && is_array($inferred) && ($inferred['type'] ?? null) === $shapeType
                    ? [...$inferred, ...$shapeProperty]
                    : $shapeProperty;
            }

            private function resolveClass(string $name): string
            {
                if (str_starts_with($name, '\\')) {
                    return ltrim($name, '\\');
                }

                if (in_array(strtolower($name), ['self', 'static', '$this'], true)) {
                    return $this->resourceClass;
                }

                $first = strtolower(explode('\\', $name)[0]);
                if (isset($this->imports[$first])) {
                    return $this->imports[$first] . substr($name, strlen($first));
                }

                $local = ($this->namespace === '' ? '' : $this->namespace . '\\') . $name;

                return class_exists($local) ? $local : $name;
            }

            /**
             * @return array<string, mixed>|null
             */
            private function extractReturnArray(Node\Stmt\ClassMethod $method): ?array
            {
                if ($method->stmts === null) {
                    return null;
                }

                foreach ($method->stmts as $stmt) {
                    if (!$stmt instanceof Node\Stmt\Return_) {
                        continue;
                    }

                    if ($stmt->expr instanceof Node\Expr\Array_) {
                        return $this->parseArrayNode($stmt->expr);
                    }

                    if ($stmt->expr instanceof Node\Expr\FuncCall) {
                        $funcName = $stmt->expr->name instanceof Node\Name
                            ? $stmt->expr->name->toString()
                            : null;
                        if ($funcName === 'array_merge') {
                            $mergedProperties = [];
                            foreach ($stmt->expr->args as $arg) {
                                if (!$arg instanceof Node\Arg) {
                                    continue;
                                }

                                if ($arg->value instanceof Node\Expr\Array_) {
                                    $parsed = $this->parseArrayNode($arg->value);
                                    $mergedProperties = array_merge($mergedProperties, $parsed['properties']);
                                }
                            }

                            return [
                                'type' => 'object',
                                'properties' => $mergedProperties,
                            ];
                        }
                    }
                }

                return null;
            }

            /**
             * @return array{type: string, properties: array<string, mixed>}
             */
            private function parseArrayNode(Node\Expr\Array_ $array): array
            {
                $properties = [];

                foreach ($array->items as $item) {
                    if ($item->key === null) {
                        continue;
                    }

                    $key = $this->getValue($item->key);
                    if ($key === null) {
                        continue;
                    }

                    $properties[$key] = $this->inferType($item->value, $key);
                }

                return [
                    'type' => 'object',
                    'properties' => $properties,
                ];
            }

            /**
             * @return array<string, mixed>|stdClass
             */
            private function inferType(Node\Expr $expr, string $key): array|stdClass
            {
                if (
                    $expr instanceof Node\Expr\PropertyFetch
                    && $expr->var instanceof Node\Expr\Variable
                    && $expr->var->name === 'this'
                    && $expr->name instanceof Node\Identifier
                    && $expr->name->toString() === 'collection'
                ) {
                    return [
                        'type' => 'array',
                        'items' => $this->collectedName === null
                            ? new stdClass()
                            : ['$ref' => '#/components/schemas/' . $this->collectedName],
                    ];
                }

                $declared = $this->declaredType($expr);
                if ($declared !== null) {
                    return $declared;
                }

                if ($expr instanceof Node\Expr\MethodCall) {
                    $methodName = $this->getMethodName($expr);
                    $varName = $this->getVarName($expr);

                    if ($varName === 'this' && $methodName !== null) {
                        return match ($methodName) {
                            'whenLoaded', 'when' => $this->inferWhenType($expr, $key),
                            'whenCounted', 'count' => ['type' => 'integer'],
                            default => $this->fallbackType($key),
                        };
                    }

                    if ($methodName === 'collection') {
                        return [
                            'type' => 'array',
                            'items' => $this->inferResourceRef($expr->var),
                        ];
                    }

                    if ($methodName === 'make' || $methodName === 'resolve') {
                        return $this->inferResourceRef($expr->var);
                    }

                    if ($methodName !== null && isset(self::METHOD_TYPES[$methodName])) {
                        return self::METHOD_TYPES[$methodName];
                    }
                }

                if ($expr instanceof Node\Expr\StaticCall) {
                    $methodName = $this->getStaticMethodName($expr);
                    $className = $this->getStaticClassName($expr);

                    if ($this->isDateClass($expr->class)) {
                        return self::DATE_TIME;
                    }

                    if ($className !== null && $methodName === 'collection') {
                        return [
                            'type' => 'array',
                            'items' => ['$ref' => '#/components/schemas/' . $className],
                        ];
                    }

                    if ($className !== null && ($methodName === 'make' || $methodName === 'resolve')) {
                        return ['$ref' => '#/components/schemas/' . $className];
                    }
                }

                if ($expr instanceof Node\Expr\New_ && $expr->class instanceof Node\Name) {
                    return $this->isDateClass($expr->class)
                        ? self::DATE_TIME
                        : ['$ref' => '#/components/schemas/' . $expr->class->getLast()];
                }

                if ($expr instanceof Node\Expr\FuncCall && $this->isDateHelper($expr)) {
                    return self::DATE_TIME;
                }

                if ($expr instanceof Node\Expr\Cast) {
                    return $this->castType($expr);
                }

                if ($expr instanceof Node\Expr\ClassConstFetch) {
                    return $this->classConstType($expr);
                }

                if ($expr instanceof Node\Expr\BooleanNot) {
                    return ['type' => 'boolean'];
                }

                if ($expr instanceof Node\Expr\UnaryMinus || $expr instanceof Node\Expr\UnaryPlus) {
                    return $this->inferType($expr->expr, $key);
                }

                if ($expr instanceof Node\Expr\Ternary) {
                    return $this->inferTernaryType($expr, $key);
                }

                if ($expr instanceof Node\Expr\BinaryOp\Coalesce) {
                    $schema = $this->inferType($expr->left, $key);

                    return $this->isNullConst($expr->right) ? $this->makeNullable($schema) : $schema;
                }

                if ($expr instanceof Node\Expr\BinaryOp) {
                    return $this->binaryOpType($expr);
                }

                if ($expr instanceof Node\Scalar\String_ || $expr instanceof Node\Scalar\InterpolatedString) {
                    return ['type' => 'string'];
                }

                if ($expr instanceof Node\Scalar\Int_) {
                    return ['type' => 'integer'];
                }

                if ($expr instanceof Node\Scalar\Float_) {
                    return ['type' => 'number'];
                }

                if ($expr instanceof Node\Expr\ConstFetch) {
                    $name = strtolower($expr->name->toString());

                    return match ($name) {
                        'true', 'false' => ['type' => 'boolean'],
                        'null' => $this->makeNullable(['type' => 'string']),
                        default => ['type' => 'string'],
                    };
                }

                if ($expr instanceof Node\Expr\Array_) {
                    return $this->arrayType($expr, $key);
                }

                return $this->fallbackType($key);
            }

            /**
             * @return array<string, mixed>|stdClass|null
             */
            private function declaredType(Node\Expr $expr): array|stdClass|null
            {
                $name = $this->attributeName($expr);

                return $name === null ? null : ($this->declared[$name] ?? null);
            }

            /**
             * Names the attribute read as `$this->attr` or `$this->resource->attr`, a value of the wrapped model.
             */
            private function attributeName(Node\Expr $expr): ?string
            {
                $owner = $expr instanceof Node\Expr\PropertyFetch ? $expr->var : null;
                $isModel = $this->isThis($owner)
                    || ($owner instanceof Node\Expr\PropertyFetch && $this->isThis($owner->var)
                        && $owner->name instanceof Node\Identifier && $owner->name->toString() === 'resource');

                return $isModel && $expr instanceof Node\Expr\PropertyFetch && $expr->name instanceof Node\Identifier
                    ? $expr->name->toString()
                    : null;
            }

            private function isThis(?Node\Expr $expr): bool
            {
                return $expr instanceof Node\Expr\Variable && $expr->name === 'this';
            }

            /**
             * @return array<string, mixed>|stdClass
             */
            private function fallbackType(string $key): array|stdClass
            {
                return $this->declared[$key] ?? $this->guessTypeFromKey($key);
            }

            private function isDateHelper(Node\Expr\FuncCall $expr): bool
            {
                $helpers = ['now', 'today', 'tomorrow', 'yesterday'];

                return $expr->name instanceof Node\Name && in_array(strtolower($expr->name->getLast()), $helpers, true);
            }

            private function isDateClass(Node|Node\Expr $class): bool
            {
                $name = $class instanceof Node\Name ? $class->toString() : null;

                return $name !== null && is_a($this->className($name), DateTimeInterface::class, true);
            }

            /**
             * Returns the fully qualified class behind an AST name, which NameResolver has already resolved.
             */
            private function className(string $name): string
            {
                return in_array(strtolower($name), ['self', 'static'], true)
                    ? $this->resourceClass
                    : ltrim($name, '\\');
            }

            /**
             * @return array<string, mixed>|stdClass
             */
            private function castType(Node\Expr\Cast $expr): array|stdClass
            {
                return match (true) {
                    $expr instanceof Node\Expr\Cast\Int_ => ['type' => 'integer'],
                    $expr instanceof Node\Expr\Cast\Double => ['type' => 'number'],
                    $expr instanceof Node\Expr\Cast\Bool_ => ['type' => 'boolean'],
                    $expr instanceof Node\Expr\Cast\String_ => ['type' => 'string'],
                    $expr instanceof Node\Expr\Cast\Array_ => ['type' => 'array'],
                    $expr instanceof Node\Expr\Cast\Object_ => ['type' => 'object'],
                    default => new stdClass(),
                };
            }

            /**
             * @return array<string, mixed>|stdClass
             */
            private function binaryOpType(Node\Expr\BinaryOp $expr): array|stdClass
            {
                return match (true) {
                    $expr instanceof Node\Expr\BinaryOp\Concat => ['type' => 'string'],
                    $expr instanceof Node\Expr\BinaryOp\Mod,
                    $expr instanceof Node\Expr\BinaryOp\Spaceship,
                    $expr instanceof Node\Expr\BinaryOp\BitwiseAnd,
                    $expr instanceof Node\Expr\BinaryOp\BitwiseOr,
                    $expr instanceof Node\Expr\BinaryOp\BitwiseXor,
                    $expr instanceof Node\Expr\BinaryOp\ShiftLeft,
                    $expr instanceof Node\Expr\BinaryOp\ShiftRight => ['type' => 'integer'],
                    $expr instanceof Node\Expr\BinaryOp\Plus,
                    $expr instanceof Node\Expr\BinaryOp\Minus,
                    $expr instanceof Node\Expr\BinaryOp\Mul,
                    $expr instanceof Node\Expr\BinaryOp\Div,
                    $expr instanceof Node\Expr\BinaryOp\Pow => ['type' => 'number'],
                    $expr instanceof Node\Expr\BinaryOp\BooleanAnd,
                    $expr instanceof Node\Expr\BinaryOp\BooleanOr,
                    $expr instanceof Node\Expr\BinaryOp\LogicalAnd,
                    $expr instanceof Node\Expr\BinaryOp\LogicalOr,
                    $expr instanceof Node\Expr\BinaryOp\LogicalXor,
                    $expr instanceof Node\Expr\BinaryOp\Greater,
                    $expr instanceof Node\Expr\BinaryOp\GreaterOrEqual,
                    $expr instanceof Node\Expr\BinaryOp\Smaller,
                    $expr instanceof Node\Expr\BinaryOp\SmallerOrEqual,
                    $expr instanceof Node\Expr\BinaryOp\Equal,
                    $expr instanceof Node\Expr\BinaryOp\NotEqual,
                    $expr instanceof Node\Expr\BinaryOp\Identical,
                    $expr instanceof Node\Expr\BinaryOp\NotIdentical => ['type' => 'boolean'],
                    default => new stdClass(),
                };
            }

            /**
             * @return array<string, mixed>|stdClass
             */
            private function classConstType(Node\Expr\ClassConstFetch $expr): array|stdClass
            {
                $class = $expr->class instanceof Node\Name ? $this->className($expr->class->toString()) : null;
                $name = $expr->name instanceof Node\Identifier ? $expr->name->toString() : null;
                if ($class === null || $name === null) {
                    return new stdClass();
                }

                if (enum_exists($class)) {
                    foreach ($class::cases() as $case) {
                        if ($case->name === $name) {
                            $value = $case instanceof BackedEnum ? $case->value : $case->name;

                            return ['type' => is_int($value) ? 'integer' : 'string', 'enum' => [$value]];
                        }
                    }

                    return new stdClass();
                }

                if (class_exists($class)) {
                    try {
                        $constant = new ReflectionClassConstant($class, $name);
                    } catch (Throwable) {
                        return new stdClass();
                    }

                    return $this->valueSchema($constant->getValue());
                }

                return new stdClass();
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
             * Describes a nested literal array as an object when it has string keys, otherwise as a list.
             *
             * @return array<string, mixed>
             */
            private function arrayType(Node\Expr\Array_ $array, string $key): array
            {
                $properties = [];
                $items = [];
                foreach ($array->items as $item) {
                    if ($item->unpack) {
                        return ['type' => 'array', 'items' => new stdClass()];
                    }

                    $type = $this->inferType($item->value, $key);
                    if ($item->key === null) {
                        $items[] = $type;
                        continue;
                    }

                    $name = $this->arrayKey($item->key);
                    if ($name !== null) {
                        $properties[$name] = $type;
                    }
                }

                if ($properties !== []) {
                    return ['type' => 'object', 'properties' => $properties];
                }

                $distinct = array_unique(array_map(
                    static fn (array|stdClass $item): string => json_encode($item, JSON_THROW_ON_ERROR),
                    $items,
                ));

                return ['type' => 'array', 'items' => count($distinct) === 1 ? $items[0] : new stdClass()];
            }

            private function arrayKey(Node\Expr $key): ?string
            {
                return match (true) {
                    $key instanceof Node\Scalar\String_ => $key->value,
                    $key instanceof Node\Scalar\Int_ => (string) $key->value,
                    default => null,
                };
            }

            /**
             * @return array<string, mixed>|stdClass
             */
            private function inferWhenType(Node\Expr\MethodCall $expr, string $key): array|stdClass
            {
                // Single-arg $this->whenLoaded('rel') omits value expression; fall back to key-name inference.
                $valueArg = $expr->args[1] ?? null;
                if (!$valueArg instanceof Node\Arg) {
                    return $this->fallbackType($key);
                }

                $schema = $this->inferType($valueArg->value, $key);
                $defaultArg = $expr->args[2] ?? null;
                if ($defaultArg instanceof Node\Arg && $this->isNullConst($defaultArg->value)) {
                    return $this->makeNullable($schema);
                }

                return $schema;
            }

            /**
             * @return array<string, mixed>|stdClass
             */
            private function inferTernaryType(Node\Expr\Ternary $expr, string $key): array|stdClass
            {
                if ($expr->if === null) {
                    $schema = $this->inferType($expr->cond, $key);

                    return $this->isNullConst($expr->else) ? $this->makeNullable($schema) : $schema;
                }

                if ($this->isNullConst($expr->else)) {
                    return $this->makeNullable($this->inferType($expr->if, $key));
                }

                if ($this->isNullConst($expr->if)) {
                    return $this->makeNullable($this->inferType($expr->else, $key));
                }

                return $this->inferType($expr->if, $key);
            }

            private function isNullConst(Node\Expr $expr): bool
            {
                return $expr instanceof Node\Expr\ConstFetch
                    && strtolower($expr->name->toString()) === 'null';
            }

            /**
             * @param array<string, mixed>|stdClass $schema
             * @return array<string, mixed>|stdClass
             */
            private function makeNullable(array|stdClass $schema): array|stdClass
            {
                if ($schema instanceof stdClass) {
                    return $schema;
                }

                if (isset($schema['$ref'])) {
                    return [
                        'anyOf' => [
                            $schema,
                            ['type' => 'null'],
                        ],
                    ];
                }

                if (isset($schema['type']) && is_string($schema['type'])) {
                    $schema['type'] = [$schema['type'], 'null'];

                    return $schema;
                }

                if (
                    isset($schema['type'])
                    && is_array($schema['type'])
                    && !in_array('null', $schema['type'], true)
                ) {
                    $schema['type'][] = 'null';
                }

                return $schema;
            }

            /**
             * @return array<string, mixed>|stdClass
             */
            private function guessTypeFromKey(string $key): array|stdClass
            {
                if (str_ends_with($key, '_id') || $key === 'id') {
                    return ['type' => 'integer'];
                }

                if (str_ends_with($key, '_count') || str_starts_with($key, 'count_') || $key === 'count') {
                    return ['type' => 'integer'];
                }

                if (str_ends_with($key, '_at') || str_contains($key, 'date')) {
                    return ['type' => 'string', 'format' => 'date-time'];
                }

                if (str_starts_with($key, 'is_') || str_starts_with($key, 'has_')) {
                    return ['type' => 'boolean'];
                }

                if (str_contains($key, 'price') || str_contains($key, 'amount') || str_contains($key, 'total')) {
                    return ['type' => 'number', 'format' => 'double'];
                }

                return new stdClass();
            }

            private function getValue(Node\Expr $expr): ?string
            {
                if ($expr instanceof Node\Scalar\String_) {
                    return $expr->value;
                }

                return null;
            }

            private function getMethodName(Node\Expr\MethodCall $expr): ?string
            {
                if ($expr->name instanceof Node\Identifier) {
                    return $expr->name->toString();
                }

                return null;
            }

            private function getStaticMethodName(Node\Expr\StaticCall $expr): ?string
            {
                if ($expr->name instanceof Node\Identifier) {
                    return $expr->name->toString();
                }

                return null;
            }

            private function getVarName(Node\Expr\MethodCall $expr): ?string
            {
                if ($expr->var instanceof Node\Expr\Variable && is_string($expr->var->name)) {
                    return $expr->var->name;
                }

                return null;
            }

            /**
             * @return array<string, mixed>
             */
            private function inferResourceRef(Node\Expr $expr): array
            {
                if ($expr instanceof Node\Expr\StaticCall) {
                    $className = $this->getStaticClassName($expr);
                    if ($className !== null) {
                        return ['$ref' => '#/components/schemas/' . $className];
                    }
                }

                return ['type' => 'object'];
            }

            private function getStaticClassName(Node\Expr\StaticCall $expr): ?string
            {
                if ($expr->class instanceof Node\Name) {
                    return $expr->class->getLast();
                }

                return null;
            }
        };

        $traverser = new NodeTraverser();
        $traverser->addVisitor(new NameResolver());
        $traverser->addVisitor($visitor);
        $traverser->traverse($ast);

        return $visitor->schema;
    }

    /**
     * Resolves the resource a ResourceCollection collects: `$collects`, else Laravel's naming convention.
     *
     * @return class-string|null
     */
    public function collectedClass(string $collectionClass): ?string
    {
        $reflection = $this->reflectClassIfExists($collectionClass);
        if ($reflection === null || !$reflection->isSubclassOf(ResourceCollection::class)) {
            return null;
        }

        $collects = $reflection->getDefaultProperties()['collects'] ?? null;
        if (is_string($collects) && class_exists($collects)) {
            return $collects;
        }

        if (!str_ends_with($reflection->getShortName(), 'Collection')) {
            return null;
        }

        $base = substr($collectionClass, 0, -strlen('Collection'));
        foreach ([$base, $base . 'Resource'] as $candidate) {
            if (class_exists($candidate)) {
                return $candidate;
            }
        }

        return null;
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
