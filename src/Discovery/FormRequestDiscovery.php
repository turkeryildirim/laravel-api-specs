<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Discovery;

use BackedEnum;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\In;
use Illuminate\Validation\ValidationException;
use ReflectionClass;
use ReflectionEnum;
use ReflectionNamedType;
use ReflectionObject;
use stdClass;
use Throwable;
use Turker\LaravelApiSpecs\Report\DiscoveryReport;
use UnitEnum;

class FormRequestDiscovery
{
    /** @var array<string, array<string, mixed>> */
    private array $discovered = [];

    public function __construct(
        private readonly DiscoveryReport $report,
        private readonly ?Application $app = null,
    ) {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function discover(string $formRequestClass): ?array
    {
        if (isset($this->discovered[$formRequestClass])) {
            return $this->discovered[$formRequestClass];
        }

        if (!class_exists($formRequestClass)) {
            return null;
        }

        $reflection = $this->reflectClassIfExists($formRequestClass);
        if ($reflection === null) {
            return null;
        }

        if (!$reflection->hasMethod('rules')) {
            $this->report->addWarning('form_request', "$formRequestClass has no rules() method");

            return null;
        }

        try {
            $instance = $this->resolveFormRequestInstance($reflection, $formRequestClass);
            $rules = $reflection->getMethod('rules')->invoke($instance);
        } catch (Throwable $e) {
            $this->report->addWarning(
                'form_request',
                "Could not instantiate $formRequestClass: {$e->getMessage()}",
            );

            return null;
        }

        if (!is_array($rules)) {
            return null;
        }

        $schema = $this->parseRules($rules);
        $this->discovered[$formRequestClass] = $schema;

        $shortName = $reflection->getShortName();
        $propertyCount = count($schema['properties']);
        $this->report->addSuccess('form_request', "$shortName schema generated ($propertyCount properties)");

        return $schema;
    }

    /**
     * @param ReflectionClass<object> $reflection
     * @param class-string $formRequestClass
     */
    private function resolveFormRequestInstance(ReflectionClass $reflection, string $formRequestClass): object
    {
        try {
            $container = $this->app ?? app();

            return $container->make($formRequestClass);
        } catch (ValidationException) {
            // ValidatesWhenResolved runs validation during container resolution.
            return $reflection->newInstanceWithoutConstructor();
        } catch (Throwable) {
            return $reflection->newInstanceWithoutConstructor();
        }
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

    /**
     * @param array<int|string, mixed> $rules
     * @return array{type: string, properties: array<string, array<string, mixed>>, required?: list<string>}
     */
    private function parseRules(array $rules): array
    {
        $root = ['rules' => null, 'children' => []];

        foreach ($rules as $field => $fieldRules) {
            $segments = $this->splitFieldSegments((string) $field);
            $normalizedRules = $this->normalizeFieldRules($fieldRules);
            $root = $this->insertRuleNode($root, $segments, 0, $normalizedRules);
        }

        /** @var array<string, array<string, mixed>> $children */
        $children = $root['children'];
        $namedChildren = array_filter(
            $children,
            static fn (string $key): bool => $key !== '*',
            ARRAY_FILTER_USE_KEY,
        );

        return $this->buildObjectSchema($namedChildren);
    }

    /**
     * @return non-empty-list<string>
     */
    private function splitFieldSegments(string $fieldName): array
    {
        if (!str_contains($fieldName, '.')) {
            return [$fieldName];
        }

        $segments = array_values(array_filter(
            explode('.', $fieldName),
            static fn (string $segment): bool => $segment !== '',
        ));

        return $segments !== [] ? $segments : [$fieldName];
    }

    /**
     * @param array<string, mixed> $node
     * @param non-empty-list<string> $segments
     * @param Collection<int, string|object> $rules
     * @return array<string, mixed>
     */
    private function insertRuleNode(array $node, array $segments, int $index, Collection $rules): array
    {
        $segment = $segments[$index];
        /** @var array<string, array<string, mixed>> $children */
        $children = is_array($node['children'] ?? null) ? $node['children'] : [];
        $child = $children[$segment] ?? ['rules' => null, 'children' => []];

        if ($index === count($segments) - 1) {
            $child['rules'] = $rules;
        } else {
            $child = $this->insertRuleNode($child, $segments, $index + 1, $rules);
        }

        $children[$segment] = $child;
        $node['children'] = $children;

        return $node;
    }

    /**
     * @param array<string, array<string, mixed>> $namedChildren
     * @return array{type: string, properties: array<string, array<string, mixed>>, required?: list<string>}
     */
    private function buildObjectSchema(array $namedChildren): array
    {
        $properties = [];
        $required = [];

        foreach ($namedChildren as $name => $childNode) {
            $properties[$name] = $this->buildNodeSchema($childNode);
            $childRules = $childNode['rules'] ?? null;

            if ($childRules instanceof Collection && $this->isFieldRequired($childRules)) {
                $required[] = $name;
            }
        }

        $schema = [
            'type' => 'object',
            'properties' => $properties,
        ];

        if ($required !== []) {
            $schema['required'] = $required;
        }

        return $schema;
    }

    /**
     * @param array<string, mixed> $node
     * @return array<string, mixed>
     */
    private function buildNodeSchema(array $node): array
    {
        /** @var array<string, array<string, mixed>> $children */
        $children = is_array($node['children'] ?? null) ? $node['children'] : [];
        $namedChildren = array_filter(
            $children,
            static fn (string $key): bool => $key !== '*',
            ARRAY_FILTER_USE_KEY,
        );

        $rules = $node['rules'] instanceof Collection ? $node['rules'] : collect();

        if ($namedChildren !== []) {
            $schema = $this->buildObjectSchema($namedChildren);
            $this->applyConstraints($schema, $rules);
            $this->applyNullable($schema, $rules);

            return $schema;
        }

        if (isset($children['*'])) {
            $schema = [
                'type' => 'array',
                'items' => $this->buildNodeSchema($children['*']),
            ];
            $this->applyConstraints($schema, $rules);
            $this->applyNullable($schema, $rules);

            return $schema;
        }

        return $this->parseFieldRules($rules);
    }

    /**
     * @param Collection<int, string|object> $rules
     */
    private function isFieldRequired(Collection $rules): bool
    {
        return $rules->contains(static fn (string|object $rule): bool => $rule === 'required')
            && !$rules->contains(static fn (string|object $rule): bool => $rule === 'sometimes');
    }

    /**
     * @return Collection<int, string|object>
     */
    private function normalizeFieldRules(mixed $fieldRules): Collection
    {
        if (is_string($fieldRules)) {
            $fieldRules = explode('|', $fieldRules);
        } elseif (!is_array($fieldRules)) {
            $fieldRules = [$fieldRules];
        }

        return collect($fieldRules)->values()->map(
            static fn (mixed $rule): string|object => is_object($rule)
                ? $rule
                : (is_scalar($rule) ? (string) $rule : ''),
        );
    }

    /**
     * @param Collection<int, string|object> $rules
     * @return array<string, mixed>
     */
    private function parseFieldRules(Collection $rules): array
    {
        $prop = $this->resolveBaseType($rules);

        if ($prop['type'] === 'array') {
            $prop['items'] = new stdClass();
        }

        $this->applyConstraints($prop, $rules);
        $this->applyNullable($prop, $rules);

        return $prop;
    }

    /**
     * @param array<string, mixed> $schema
     * @param Collection<int, string|object> $rules
     */
    private function applyNullable(array &$schema, Collection $rules): void
    {
        if (
            !$rules->contains(static fn (string|object $rule): bool => $rule === 'nullable')
            || $rules->contains(static fn (string|object $rule): bool => $rule === 'required')
        ) {
            return;
        }

        if (is_string($schema['type'] ?? null)) {
            $schema['type'] = [$schema['type'], 'null'];
        }

        if (isset($schema['enum']) && is_array($schema['enum']) && !in_array(null, $schema['enum'], true)) {
            $schema['enum'][] = null;
        }
    }

    /**
     * @param Collection<int, string|object> $rules
     * @return array{type: string, format?: string}
     */
    private function resolveBaseType(Collection $rules): array
    {
        $prop = [];

        foreach ($rules as $rule) {
            if ($rule instanceof Enum) {
                $enumData = $this->extractEnumData($rule);
                if ($enumData !== null) {
                    $prop['type'] = $enumData['type'];
                }

                continue;
            }

            if (!is_string($rule)) {
                continue;
            }

            $matched = match (true) {
                str_starts_with($rule, 'string') => ['type' => 'string'],
                str_starts_with($rule, 'integer') => ['type' => 'integer'],
                str_starts_with($rule, 'numeric') => ['type' => 'number'],
                str_starts_with($rule, 'boolean') => ['type' => 'boolean'],
                str_starts_with($rule, 'array') => ['type' => 'array'],
                str_starts_with($rule, 'file'),
                str_starts_with($rule, 'image') => ['type' => 'string', 'format' => 'binary'],
                str_starts_with($rule, 'date') => ['type' => 'string', 'format' => 'date'],
                str_starts_with($rule, 'email') => ['type' => 'string', 'format' => 'email'],
                str_starts_with($rule, 'url') => ['type' => 'string', 'format' => 'uri'],
                str_starts_with($rule, 'uuid') => ['type' => 'string', 'format' => 'uuid'],
                str_starts_with($rule, 'ip') => ['type' => 'string', 'format' => 'ipv4'],
                str_starts_with($rule, 'json') => ['type' => 'object'],
                str_starts_with($rule, 'digits:') => ['type' => 'string'],
                default => null,
            };

            if ($matched !== null) {
                $prop = array_merge($prop, $matched);
            }
        }

        if (!isset($prop['type'])) {
            $prop['type'] = 'string';
        }

        return $prop;
    }

    /**
     * @param array<string, mixed> $prop
     * @param Collection<int, string|object> $rules
     */
    private function applyConstraints(array &$prop, Collection $rules): void
    {
        $type = is_string($prop['type'] ?? null) ? $prop['type'] : 'string';

        foreach ($rules as $rule) {
            if ($rule instanceof In) {
                $values = $this->extractInValues($rule);
                if ($values !== []) {
                    $prop['enum'] = $values;
                }

                continue;
            }

            if ($rule instanceof Enum) {
                $enumData = $this->extractEnumData($rule);
                if ($enumData !== null && $enumData['values'] !== []) {
                    $prop['enum'] = $enumData['values'];
                }

                continue;
            }

            if (!is_string($rule)) {
                continue;
            }

            if (preg_match('/^min:(-?\d+(?:\.\d+)?)$/', $rule, $m)) {
                $this->applyBoundConstraint($prop, $type, 'min', $m[1]);
            }

            if (preg_match('/^max:(-?\d+(?:\.\d+)?)$/', $rule, $m)) {
                $this->applyBoundConstraint($prop, $type, 'max', $m[1]);
            }

            if (preg_match('/^between:(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)$/', $rule, $m)) {
                $this->applyBoundConstraint($prop, $type, 'min', $m[1]);
                $this->applyBoundConstraint($prop, $type, 'max', $m[2]);
            }

            if (preg_match('/^in:(.+)$/', $rule, $m)) {
                $prop['enum'] = array_map('trim', explode(',', $m[1]));
            }

            if (preg_match('/^regex:(.+)$/', $rule, $m)) {
                $pattern = $this->parseRegexPattern($m[1]);
                if ($pattern !== null) {
                    $prop['pattern'] = $pattern;
                }
            }

            if (str_starts_with($rule, 'confirmed')) {
                $prop['x-confirmed'] = true;
            }

            if (str_starts_with($rule, 'digits:')) {
                $prop['type'] = 'string';
                $prop['pattern'] = '^\d{' . substr($rule, 7) . '}$';
            }
        }
    }

    private function parseRegexPattern(string $regex): ?string
    {
        $length = strlen($regex);
        $open = $regex[0];
        $pairs = ['(' => ')', '[' => ']', '{' => '}', '<' => '>'];
        $close = $pairs[$open] ?? $open;

        if (ctype_alnum($open) || ctype_space($open) || $open === '\\' || $length < 2) {
            $this->report->addWarning('form_request', "Invalid regex rule: $regex");
            return null;
        }

        $depth = 1;
        $inClass = false;
        $end = null;
        for ($i = 1; $i < $length; $i++) {
            $char = $regex[$i];
            if ($char === '\\') {
                $i++;
                continue;
            }
            if ($open !== '[' && $char === '[') {
                $inClass = true;
            } elseif ($open !== '[' && $char === ']') {
                $inClass = false;
            }
            if ($inClass) {
                continue;
            }
            if ($open !== $close && $char === $open) {
                $depth++;
            } elseif ($char === $close && --$depth === 0) {
                $end = $i;
                break;
            }
        }

        if ($end === null || @preg_match($regex, '') === false) {
            $this->report->addWarning('form_request', "Invalid regex rule: $regex");
            return null;
        }

        $pattern = substr($regex, 1, $end - 1);
        $flags = substr($regex, $end + 1);
        $scanPattern = preg_replace('/\\\\\\\\/', '', $pattern) ?? $pattern;
        if (
            $flags !== ''
            || preg_match('/\(\?(?:[a-zA-Z-]|[|#(\x27>])|\(\*|\\\\[AaEeGhHKNRvVXZzQpP]/', $scanPattern) === 1
            || preg_match('/(?:[*+?]|\{\d+(?:,\d*)?\})\+|\[\[:\^?[a-z]+:\]\]/i', $scanPattern) === 1
        ) {
            $this->report->addWarning('form_request', "Regex uses unsupported PCRE features: $regex");
            return null;
        }

        if (!str_contains('()[]{}.^$*+?|\\', $close)) {
            $pattern = str_replace('\\' . $close, $close, $pattern);
        }

        return $pattern;
    }

    /**
     * @return list<string|int|float|bool>
     */
    private function extractInValues(In $rule): array
    {
        $reflection = new ReflectionObject($rule);
        if (!$reflection->hasProperty('values')) {
            return [];
        }

        $rawValues = $reflection->getProperty('values')->getValue($rule);
        if (!is_array($rawValues)) {
            return [];
        }

        $values = [];
        foreach ($rawValues as $value) {
            if ($value instanceof BackedEnum) {
                $values[] = $value->value;
            } elseif ($value instanceof UnitEnum) {
                $values[] = $value->name;
            } elseif (is_scalar($value)) {
                $values[] = $value;
            }
        }

        return $values;
    }

    /**
     * @return array{type: 'integer'|'string', values: list<int|string>}|null
     */
    private function extractEnumData(Enum $rule): ?array
    {
        $reflection = new ReflectionObject($rule);
        if (!$reflection->hasProperty('type')) {
            return null;
        }

        $enumClass = $reflection->getProperty('type')->getValue($rule);
        if (!is_string($enumClass) || !enum_exists($enumClass) || !is_subclass_of($enumClass, UnitEnum::class)) {
            return null;
        }

        $only = $reflection->hasProperty('only')
            ? $reflection->getProperty('only')->getValue($rule)
            : [];
        $except = $reflection->hasProperty('except')
            ? $reflection->getProperty('except')->getValue($rule)
            : [];

        $cases = $enumClass::cases();
        if (is_array($only) && $only !== []) {
            $cases = array_values(array_filter(
                $cases,
                static fn (UnitEnum $case): bool => in_array($case, $only, true),
            ));
        } elseif (is_array($except) && $except !== []) {
            $cases = array_values(array_filter(
                $cases,
                static fn (UnitEnum $case): bool => !in_array($case, $except, true),
            ));
        }

        if (is_subclass_of($enumClass, BackedEnum::class)) {
            $reflectionEnum = new ReflectionEnum($enumClass);
            $backingType = $reflectionEnum->getBackingType();
            $type = $backingType instanceof ReflectionNamedType && $backingType->getName() === 'int'
                ? 'integer'
                : 'string';

            $values = [];
            foreach ($cases as $case) {
                if ($case instanceof BackedEnum) {
                    $values[] = $case->value;
                }
            }

            return ['type' => $type, 'values' => $values];
        }

        $values = array_map(
            static fn (UnitEnum $case): string => $case->name,
            $cases,
        );

        return ['type' => 'string', 'values' => $values];
    }

    /**
     * @param array<string, mixed> $prop
     */
    private function applyBoundConstraint(array &$prop, string $type, string $bound, string $rawValue): void
    {
        $isMin = $bound === 'min';

        if ($type === 'string') {
            $prop[$isMin ? 'minLength' : 'maxLength'] = (int) $rawValue;

            return;
        }

        if ($type === 'array') {
            $prop[$isMin ? 'minItems' : 'maxItems'] = (int) $rawValue;

            return;
        }

        if ($type === 'integer' || $type === 'number') {
            $prop[$isMin ? 'minimum' : 'maximum'] = str_contains($rawValue, '.')
                ? (float) $rawValue
                : (int) $rawValue;
        }
    }
}
