<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\AST;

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
        $filename = $method->getFileName();
        if ($macros === [] || $filename === false || !is_file($filename)) {
            return [];
        }

        $code = file_get_contents($filename);
        if ($code === false) {
            return [];
        }

        try {
            $ast = (new ParserFactory())->createForNewestSupportedVersion()->parse($code);
        } catch (Throwable) {
            return [];
        }
        if ($ast === null) {
            return [];
        }

        $traverser = new NodeTraverser(new NameResolver());
        $ast = $traverser->traverse($ast);

        $finder = new NodeFinder();
        $className = $method->getDeclaringClass()->getShortName();
        $classNode = $finder->findFirst(
            $ast,
            static fn (Node $node): bool => $node instanceof Node\Stmt\ClassLike
                && $node->name?->toString() === $className,
        );
        if (!$classNode instanceof Node\Stmt\ClassLike) {
            return [];
        }

        $methodNode = $classNode->getMethod($method->getName());
        if ($methodNode === null || $methodNode->stmts === null) {
            return [];
        }

        $calls = [];
        $returns = $finder->find(
            $methodNode->stmts,
            static fn (Node $node): bool => $node instanceof Node\Stmt\Return_,
        );
        foreach ($returns as $return) {
            if ($return instanceof Node\Stmt\Return_ && $return->expr !== null) {
                $this->collect($return->expr, $macros, $calls);
            }
        }

        return $calls;
    }

    /**
     * @param array<string, array<string, mixed>> $macros
     * @param list<array{macro: string, status: int|null, data: array<string, mixed>}> $calls
     */
    private function collect(Node\Expr $expr, array $macros, array &$calls): void
    {
        if ($expr instanceof Node\Expr\Ternary) {
            foreach ([$expr->if, $expr->else] as $branch) {
                if ($branch instanceof Node\Expr) {
                    $this->collect($branch, $macros, $calls);
                }
            }

            return;
        }

        $name = $this->macroName($expr);
        if ($name === null || !isset($macros[$name])) {
            return;
        }

        /** @var Node\Expr\MethodCall|Node\Expr\StaticCall $expr */
        $config = $macros[$name];
        $args = $expr->args;
        $status = is_int($config['status'] ?? null) ? $config['status'] : null;
        if (is_int($config['status_argument'] ?? null)) {
            $status = $this->literalInt($args[$config['status_argument']] ?? null);
        }

        $dataArgument = is_int($config['data_argument'] ?? null) ? $config['data_argument'] : null;
        $data = $dataArgument === null ? ['kind' => 'none'] : $this->describe($args[$dataArgument] ?? null);

        $calls[] = ['macro' => $name, 'status' => $status, 'data' => $data];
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
