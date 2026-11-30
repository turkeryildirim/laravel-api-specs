# Testing Rules & Authoring Guide

## PHPUnit Metadata & File Conventions

- **Strict Types**: Every test and fixture file must begin with `declare(strict_types=1);`.
- **Attribute-Only Metadata**: Use PHPUnit attributes exclusively (`#[CoversClass(...)]`, `#[Test]`, `#[DataProvider('...')]`). Do not use docblock annotations (`@test`, `@dataProvider`, `@covers`).
- **Class Coverage Attribute**: Every unit test class must carry `#[CoversClass(TargetClass::class)]` at class level.
- **Final Test Classes**: Prefer `final class ...Test extends ...TestCase`.
- **AAA Pattern**: Structure each test method into Arrange, Act, and Assert sections separated by blank lines without trivial section comments.
- **Strict Assertions**: Prefer `assertSame()` over `assertEquals()`. Use `assertInstanceOf(stdClass::class, ...)` when verifying empty JSON object placeholders (`new stdClass()`).

---

## Data Providers

- Declare data provider methods as `public static function ...Provider(): array`.
- Always provide descriptive string keys for every dataset (for example `'empty file' => [...]`, `'openapi yaml' => [...]`).
- Document provider return shapes with PHPDoc (`@return array<string, array{...}>`).

---

## Choosing the Base `TestCase`

Select the minimal base class required by the unit under test:

- **Extend `PHPUnit\Framework\TestCase`** for pure PHP components that do not depend on Laravel container bindings, config, routing, facades, or Artisan:
  - [`tests/Unit/Attributes/`](../tests/Unit/Attributes)
  - [`tests/Unit/Formatters/`](../tests/Unit/Formatters)
  - [`tests/Unit/Report/`](../tests/Unit/Report)
  - [`tests/Unit/AST/ResourceParserTest.php`](../tests/Unit/AST/ResourceParserTest.php)
  - [`tests/Unit/Discovery/ClassFileScannerTest.php`](../tests/Unit/Discovery/ClassFileScannerTest.php)
- **Extend [`Turker\LaravelApiSpecs\Tests\TestCase`](../tests/TestCase.php)** (Orchestra Testbench, loading [`LaravelApiSpecsServiceProvider`](../src/LaravelApiSpecsServiceProvider.php)) when tests interact with `config()`, `app()`, `Artisan`, `Router`, `Schema`, `FormRequest`, or `Model`:
  - [`tests/Unit/LaravelApiSpecsServiceProviderTest.php`](../tests/Unit/LaravelApiSpecsServiceProviderTest.php)
  - [`tests/Unit/Console/`](../tests/Unit/Console)
  - [`tests/Unit/Schema/`](../tests/Unit/Schema)
  - [`tests/Unit/Discovery/`](../tests/Unit/Discovery) tests integrating with Laravel services (`DiscoveryEngineTest`, `RouteDiscoveryTest`, `FormRequestDiscoveryTest`, `ModelDiscoveryTest`, `MiddlewareDiscoveryTest`, `EventDiscoveryTest`).
  - [`tests/Integration/`](../tests/Integration) end-to-end integration tests ([`SpecGenerationIntegrationTest`](../tests/Integration/SpecGenerationIntegrationTest.php)) combining Testbench routing, in-memory SQLite schema migrations, `DiscoveryEngine`, and Artisan spec generation commands.

---

## Happy-Path & Sad-Path Strategy

Write happy-path tests covering primary behavior first, followed by comprehensive sad-path and edge-case coverage:

- Invalid CLI options (`--type`, `--format`), non-string option values, and filesystem failures (unwritable paths, blocked parent directories).
- Missing classes, missing methods (`toArray()`, `rules()`), non-existent files, empty files, and broken PHP syntax.
- Unparseable ASTs (`ResourceParser`) and constructor/method exceptions (`FormRequestDiscovery`, `ModelDiscovery`, `EventDiscovery`).
- Disabled `auto_discovery`, non-array config overrides, blocklisted/excluded routes, and key/operationId collisions.
- Protected testability seams: override `protected function reflectClassIfExists(string $className): ?ReflectionClass` in an anonymous subclass to test reflection-failure branches deterministically.
- **Handling Expected PHP Warnings**: Because [`phpunit.xml.dist`](../phpunit.xml.dist) enables `failOnWarning="true"` and `failOnNotice="true"`, wrap calls that intentionally trigger native PHP warnings (such as `file_put_contents()` or `mkdir()` failure tests) in `set_error_handler(static fn (): bool => true); try { ... } finally { restore_error_handler(); }`.
- **Global State Cleanup**: Call `AboutCommand::flushState()` in `tearDown()` when testing `AboutCommand` registration in [`LaravelApiSpecsServiceProviderTest`](../tests/Unit/LaravelApiSpecsServiceProviderTest.php).

---

## Fixture Isolation

- **Static Unit Fixtures**: Place reusable autoloaded unit test fixtures under [`tests/Fixtures/`](../tests/Fixtures) using domain-scoped namespaces (`Turker\LaravelApiSpecs\Tests\Fixtures\AST\*`, `...\Discovery\*`, `...\Engine\*`).
- **Static Integration Fixtures**: Place dedicated end-to-end integration fixtures (controllers, enums, events, models, observers, form requests, and resources) under [`tests/Fixtures/Integration/`](../tests/Fixtures/Integration) (`Turker\LaravelApiSpecs\Tests\Fixtures\Integration\*`), separate from unit fixtures under `tests/Fixtures/{AST,Discovery,Engine}/`.
- **Dynamic Temporary Files**: When tests need mutable files, broken syntax files, or generated output files, create a unique directory under `sys_get_temp_dir()` in `setUp()` (using `bin2hex(random_bytes(...))` or `uniqid('', true)`) and recursively delete it in `tearDown()`. Never write temporary test files into `src/` or `tests/Fixtures/`.

---

## PHPUnit Configuration & Coverage Expectations

Key settings in [`phpunit.xml.dist`](../phpunit.xml.dist):

- **Test Suites**: Defines separate `Unit` ([`tests/Unit/`](../tests/Unit)) and `Integration` ([`tests/Integration/`](../tests/Integration)) test suites.
- **`executionOrder="random"`**: Tests must never depend on execution order or leak static/global state.
- **Strict Failure Gates**: `beStrictAboutOutputDuringTests="true"`, `failOnDeprecation="true"`, `failOnNotice="true"`, `failOnWarning="true"`, and `failOnRisky="true"` are all enabled.
- **Source & Exclusions**: `<source ignoreIndirectDeprecations="true">` includes `src` and excludes `src/Contracts` (pure interface contracts).
- **Coverage Output**: Sets `XDEBUG_MODE=coverage` and registers `Turker\PHPUnitCoverageReporter\JsonReporterExtension` (writing `coverage.json`, which is gitignored).
- **Coverage Target**: Aim for full line coverage across `src/` (excluding `src/Contracts`). Pragmatically accept near-complete line coverage only when remaining uncovered lines are genuinely unreachable defensive guards or would require excessive/unrealistic fixture scaffolding.

## Local External-Project Smoke Testing

- Local real-world Laravel applications used for manual integration smoke testing belong in `test-projects/` (gitignored and excluded from Packagist archives and CI).
- Test suites under `tests/` must never depend on `test-projects/` existing on disk.
- [`scripts/smoke-test-external.sh`](../scripts/smoke-test-external.sh) executes `about`, `spec:openapi`, `spec:asyncapi`, and `spec:postman` against installed applications in `test-projects/` and validates JSON output without modifying repository state.
