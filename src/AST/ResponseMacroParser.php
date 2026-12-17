<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\AST;

use Illuminate\Database\Eloquent\Model;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use ReflectionMethod;
use Throwable;

/**
 * Finds response macro calls (response()->name(...) / Response::name(...)) in controller return statements.
 *
 * Data descriptors: kind is one of none, unknown, resource, collection, scalar, list, object.
 */
class ResponseMacroParser
{
    private const MAX_DEPTH = 5;

    /** @var array<string, array<int, Node>> */
    private array $asts = [];

    private const FACADE_CLASSES = [
        'Illuminate\\Support\\Facades\\Response',
        'Illuminate\\Contracts\\Routing\\ResponseFactory',
        'Illuminate\\Routing\\ResponseFactory',
        'Illuminate\\Http\\Response',
        'Illuminate\\Http\\JsonResponse',
        'Response',
    ];

    /**
     * @param array<string, array<string, mixed>> $macros macro name => normalized macro config
     * @return list<array{macro: string, status: int|null, data: array<string, mixed>}>
     */
    public function parse(ReflectionMethod $method, array $macros): array
    {
        if ($macros === []) {
            return [];
        }

        $calls = [];
        $visited = [];
        $this->parseMethod($method, $macros, $calls, $visited, 0);

        return $calls;
    }

    /**
     * @param array<string, array<string, mixed>> $macros
     * @param list<array{macro: string, status: int|null, data: array<string, mixed>}> $calls
     * @param array<string, true> $visited
     */
    private function parseMethod(
        ReflectionMethod $method,
        array $macros,
        array &$calls,
        array &$visited,
        int $depth,
    ): void {
        $key = $method->getDeclaringClass()->getName() . '::' . $method->getName();
        if ($depth > self::MAX_DEPTH || isset($visited[$key])) {
            return;
        }
        $visited[$key] = true;

        $methodNode = $this->methodNode($method);
        if ($methodNode === null || $methodNode->stmts === null) {
            return;
        }

        $returns = (new NodeFinder())->find(
            $methodNode->stmts,
            static fn (Node $node): bool => $node instanceof Node\Stmt\Return_,
        );
        foreach ($returns as $return) {
            if ($return instanceof Node\Stmt\Return_ && $return->expr !== null) {
                $this->collect($return->expr, $macros, $calls, $method, $visited, $depth);
            }
        }
    }

    private function methodNode(ReflectionMethod $method): ?Node\Stmt\ClassMethod
    {
        $filename = $method->getFileName();
        if ($filename === false || !is_file($filename)) {
            return null;
        }

        if (!isset($this->asts[$filename])) {
            $code = file_get_contents($filename);
            try {
                $parser = (new ParserFactory())->createForNewestSupportedVersion();
                $ast = $code === false ? null : $parser->parse($code);
            } catch (Throwable) {
                $ast = null;
            }
            $this->asts[$filename] = $ast === null ? [] : (new NodeTraverser(new NameResolver()))->traverse($ast);
        }

        $name = $method->getName();
        $classNode = (new NodeFinder())->findFirst(
            $this->asts[$filename],
            static fn (Node $node): bool => $node instanceof Node\Stmt\ClassLike && $node->getMethod($name) !== null
                && ($node->name?->toString() === $method->getDeclaringClass()->getShortName()
                    || $node instanceof Node\Stmt\Trait_),
        );

        return $classNode instanceof Node\Stmt\ClassLike ? $classNode->getMethod($name) : null;
    }

    /**
     * @param array<string, array<string, mixed>> $macros
     * @param list<array{macro: string, status: int|null, data: array<string, mixed>}> $calls
     * @param array<string, true> $visited
     */
    private function collect(
        Node\Expr $expr,
        array $macros,
        array &$calls,
        ReflectionMethod $method,
        array &$visited,
        int $depth,
    ): void {
        if ($expr instanceof Node\Expr\Ternary) {
            foreach ([$expr->if, $expr->else] as $branch) {
                if ($branch instanceof Node\Expr) {
                    $this->collect($branch, $macros, $calls, $method, $visited, $depth);
                }
            }

            return;
        }

        while (true) {
            $name = $this->macroName($expr);
            $isCall = $expr instanceof Node\Expr\MethodCall || $expr instanceof Node\Expr\StaticCall;
            if ($isCall && $name !== null && isset($macros[$name])) {
                $calls[] = $this->describeCall($expr, $name, $macros[$name]);

                return;
            }

            $helper = $this->helperName($expr);
            if ($helper !== null) {
                $declaring = $method->getDeclaringClass();
                if ($declaring->hasMethod($helper)) {
                    $this->parseMethod($declaring->getMethod($helper), $macros, $calls, $visited, $depth + 1);
                }

                return;
            }

            if (!$expr instanceof Node\Expr\MethodCall) {
                return;
            }
            $expr = $expr->var;
        }
    }

    private function helperName(Node\Expr $expr): ?string
    {
        if (!($expr instanceof Node\Expr\MethodCall || $expr instanceof Node\Expr\StaticCall)) {
            return null;
        }
        if (!$expr->name instanceof Node\Identifier) {
            return null;
        }

        $isOwn = $expr instanceof Node\Expr\MethodCall
            ? $expr->var instanceof Node\Expr\Variable && $expr->var->name === 'this'
            : $expr->class instanceof Node\Name
                && in_array(strtolower($expr->class->toString()), ['self', 'static'], true);

        return $isOwn ? $expr->name->toString() : null;
    }

    /**
     * @param Node\Expr\MethodCall|Node\Expr\StaticCall $expr
     * @param array<string, mixed> $config
     * @return array{macro: string, status: int|null, data: array<string, mixed>}
     */
    private function describeCall(Node\Expr $expr, string $name, array $config): array
    {
        $args = $expr->args;
        $status = is_int($config['status'] ?? null) ? $config['status'] : null;
        if (is_int($config['status_argument'] ?? null)) {
            $statusArg = $this->argument($args, $config['status_argument'], $config['status_parameter'] ?? null);
            $status = $this->literalInt($statusArg);
        }

        $dataArgument = is_int($config['data_argument'] ?? null) ? $config['data_argument'] : null;
        $dataArg = $dataArgument === null
            ? null
            : $this->argument($args, $dataArgument, $config['data_parameter'] ?? null);
        $data = $dataArgument === null ? ['kind' => 'none'] : $this->describe($dataArg);

        return ['macro' => $name, 'status' => $status, 'data' => $data];
    }

    /**
     * Positional argument at $index, else the named argument $parameter.
     *
     * @param array<int, Node\Arg|Node\VariadicPlaceholder|Node\ArgPlaceholder> $args
     */
    private function argument(
        array $args,
        int $index,
        mixed $parameter,
    ): Node\Arg|Node\VariadicPlaceholder|Node\ArgPlaceholder|null {
        $positional = array_values(array_filter(
            $args,
            static fn (Node $arg): bool => !$arg instanceof Node\Arg || $arg->name === null,
        ));
        if (isset($positional[$index])) {
            return $positional[$index];
        }

        foreach ($args as $arg) {
            if ($arg instanceof Node\Arg && $arg->name !== null && $arg->name->toString() === $parameter) {
                return $arg;
            }
        }

        return null;
    }

    private function macroName(Node\Expr $expr): ?string
    {
        if ($expr instanceof Node\Expr\MethodCall) {
            $target = $expr->var;
            $isResponseHelper = $target instanceof Node\Expr\FuncCall
                && $target->name instanceof Node\Name
                && strtolower($target->name->getLast()) === 'response'
                && $target->args === [];

            return $isResponseHelper && $expr->name instanceof Node\Identifier ? $expr->name->toString() : null;
        }

        if ($expr instanceof Node\Expr\StaticCall) {
            $isFacade = $expr->class instanceof Node\Name
                && in_array($expr->class->toString(), self::FACADE_CLASSES, true);

            return $isFacade && $expr->name instanceof Node\Identifier ? $expr->name->toString() : null;
        }

        return null;
    }

    private function literalInt(Node\Arg|Node\ArgPlaceholder|Node\VariadicPlaceholder|null $arg): ?int
    {
        if (!$arg instanceof Node\Arg || $arg->unpack) {
            return null;
        }

        return $arg->value instanceof Node\Scalar\Int_ ? $arg->value->value : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function describe(Node\Arg|Node\ArgPlaceholder|Node\VariadicPlaceholder|null $arg): array
    {
        if ($arg === null) {
            return ['kind' => 'none'];
        }
        if (!$arg instanceof Node\Arg || $arg->unpack) {
            return ['kind' => 'unknown'];
        }

        return $this->describeExpr($arg->value);
    }

    /**
     * @return array<string, mixed>
     */
    private function describeExpr(Node\Expr $expr): array
    {
        if ($expr instanceof Node\Expr\MethodCall) {
            $terminal = $expr->name instanceof Node\Identifier ? $expr->name->toString() : null;
            $base = $expr;
            while ($base instanceof Node\Expr\MethodCall) {
                $base = $base->var;
            }

            if ($base instanceof Node\Expr\StaticCall && $terminal !== null) {
                $model = $this->modelClass($base->class);
                if ($model !== null) {
                    return $this->describeModelCall($model, $terminal);
                }
            }

            return $base instanceof Node\Expr\New_ || $base instanceof Node\Expr\StaticCall
                ? $this->describeExpr($base)
                : ['kind' => 'unknown'];
        }

        if ($expr instanceof Node\Expr\ConstFetch && strtolower($expr->name->toString()) === 'null') {
            return ['kind' => 'none'];
        }

        $isBool = $expr instanceof Node\Expr\ConstFetch
            && in_array(strtolower($expr->name->toString()), ['true', 'false'], true);
        if ($isBool) {
            return ['kind' => 'scalar', 'type' => 'boolean'];
        }

        $scalar = match (true) {
            $expr instanceof Node\Scalar\String_, $expr instanceof Node\Scalar\InterpolatedString => 'string',
            $expr instanceof Node\Scalar\Int_ => 'integer',
            $expr instanceof Node\Scalar\Float_ => 'number',
            default => null,
        };
        if ($scalar !== null) {
            return ['kind' => 'scalar', 'type' => $scalar];
        }

        if ($expr instanceof Node\Expr\New_ && $expr->class instanceof Node\Name) {
            return ['kind' => 'resource', 'class' => $expr->class->toString()];
        }

        if (
            $expr instanceof Node\Expr\StaticCall
            && $expr->class instanceof Node\Name
            && $expr->name instanceof Node\Identifier
        ) {
            $method = $expr->name->toString();
            $model = $this->modelClass($expr->class);
            if ($model !== null) {
                return $this->describeModelCall($model, $method);
            }
            if ($method === 'collection') {
                return ['kind' => 'collection', 'class' => $expr->class->toString()];
            }
            if ($method === 'make') {
                return ['kind' => 'resource', 'class' => $expr->class->toString()];
            }
        }

        if ($expr instanceof Node\Expr\Array_) {
            return $this->describeArray($expr);
        }

        return ['kind' => 'unknown'];
    }

    /**
     * @param Node\Name|Node\Expr $class
     * @return class-string<Model>|null
     */
    private function modelClass(Node\Name|Node\Expr $class): ?string
    {
        if (!$class instanceof Node\Name) {
            return null;
        }

        $name = ltrim($class->toString(), '\\');

        return class_exists($name) && is_subclass_of($name, Model::class) ? $name : null;
    }

    /**
     * @param class-string<Model> $class
     * @return array<string, mixed>
     */
    private function describeModelCall(string $class, string $terminal): array
    {
        $collection = in_array($terminal, [
            'all', 'get', 'paginate', 'simplePaginate', 'cursorPaginate', 'cursor', 'lazy', 'lazyById',
        ], true);

        return ['kind' => 'model', 'class' => $class, 'collection' => $collection];
    }

    /**
     * @return array<string, mixed>
     */
    private function describeArray(Node\Expr\Array_ $array): array
    {
        $properties = [];
        $items = [];
        foreach ($array->items as $item) {
            if ($item->unpack) {
                return ['kind' => 'unknown'];
            }
            if ($item->key === null) {
                $items[] = $this->describeExpr($item->value);
                continue;
            }
            if (!$item->key instanceof Node\Scalar\String_ && !$item->key instanceof Node\Scalar\Int_) {
                return ['kind' => 'unknown'];
            }
            $properties[(string) $item->key->value] = $this->describeExpr($item->value);
        }

        if ($properties !== []) {
            return ['kind' => 'object', 'properties' => $properties];
        }

        return ['kind' => 'list', 'item' => $items === [] ? null : $items[0]];
    }
}
