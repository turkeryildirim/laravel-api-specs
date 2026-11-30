# PHP, Laravel, PSR-12 & Static Analysis Standards

## Strict Types & PHP `^8.2` Compatibility

- Every PHP file in `src/`, `config/`, and `tests/` must declare `declare(strict_types=1);` immediately after `<?php`.
- [`composer.json`](../composer.json) targets `"php": "^8.2"` and CI runs against PHP `8.2`, `8.3`, `8.4`, and `8.5`.
- **Do not use PHP 8.3+ language features**: avoid `#[\Override]`, typed class constants, `json_validate()`, dynamic class constant fetches, and property hooks. Stick to PHP 8.2-supported features (`readonly` properties, constructor property promotion, `match`, enums, attributes, union/intersection types).

---

## PSR-12 Coding Style (`phpcs.xml.dist`)

[`phpcs.xml.dist`](../phpcs.xml.dist) enforces `<rule ref="PSR12"/>` across `src`, `config`, and `tests`:

- Keep lines at or below `120` characters.
- Use 4 spaces for indentation, LF line endings, and a single trailing newline.
- Place opening braces for classes and methods on a new line; keep control structure braces on the same line.
- Keep `use` imports sorted/clean with no unused imports.
- Verify with `composer phpcs` (or auto-fix formatting with `composer phpcbf`).

---

## PHPStan Level 8 & Larastan (`phpstan.neon.dist`)

[`phpstan.neon.dist`](../phpstan.neon.dist) runs `level: 8` with `vendor/larastan/larastan/extension.neon` across `src` and `config`:

- **Explicit Iterable & Array Shapes**: Annotate array properties, parameters, and return types with precise PHPDoc shapes (for example `list<string>`, `array<string, mixed>`, `array<int|string, mixed>`, or `array{type: 'success'|'warning'|'error', category: string, message: string}`).
- **Generic `ReflectionClass<object>`**: Always parameterize `ReflectionClass` in PHPDoc (`@return ReflectionClass<object>|null`, `@param ReflectionClass<object> $reflection`).
- **Generic `Collection`**: Parameterize `Illuminate\Support\Collection` types (for example `@return Collection<int, string>`).
- **Narrowing `Command::option()`**: `Illuminate\Console\Command::option()` returns `array|bool|string|null`. Narrow with `is_string($value)` (and `!== ''` for file paths) before passing to string helpers or interpolation.
- **Narrowing `config()` & Mixed Payloads**: `config()` returns `mixed`. Validate with `is_array(...)`, `is_string(...)`, `is_int(...)`, or `(bool)` casts before array access or typed returns.
- **Checking `file_get_contents()`**: Explicitly handle `=== false` before passing file contents to `json_decode()`, `PhpToken::tokenize()`, or `nikic/php-parser`.
- **Safe JSON Handling**: Always pass `JSON_THROW_ON_ERROR` to `json_encode()` and `json_decode()`.
- **Empty JSON Objects**: Use `new stdClass()` where specification formats require `{}` rather than `[]`.
- **Testability Seams**: Classes using runtime reflection expose `protected function reflectClassIfExists(string $className): ?ReflectionClass` returning `ReflectionClass<object>|null` after `class_exists($className)`.

---

## Strict Comment Policy

- **Use PHPDoc & Attributes**: Document classes, typed signatures/array shapes, and metadata via PHPDoc blocks and PHP attributes.
- **No Trivial Inline Comments**: Never add inline comments that restate what the code already expresses (no step-by-step narration or AAA phase labels).
- **Why-Only Inline Comments**: Brief inline comments are permitted only for non-obvious invariants or critical edge cases (for example explaining why `ClassFileScanner` skips `::class` / `new readonly class` tokens, why `DiscoveryEngine` inlines `ResourceCollection` wrappers, why `FormRequestDiscovery` catches `ValidationException`, or why `ResourceParser` falls back on single-argument `whenLoaded()`).
