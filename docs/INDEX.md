# Laravel API Specs — AI Agent Index & Navigation Map

## Package Identity & Stack

- **Package**: `turkeryildirim/laravel-api-specs` (MIT license)
- **Repository**: <https://github.com/turkeryildirim/laravel-api-specs> (`git@github.com:turkeryildirim/laravel-api-specs.git`)
- **Description**: Auto-generate OpenAPI 3.1, AsyncAPI 3.1, and Postman Collection v2.1 specifications from Laravel projects.
- **Root Namespaces**:
  - Production code: `Turker\LaravelApiSpecs\` -> [`src/`](../src)
  - Test code: `Turker\LaravelApiSpecs\Tests\` -> [`tests/`](../tests)
- **Laravel Auto-Discovery**: Registers [`LaravelApiSpecsServiceProvider`](../src/LaravelApiSpecsServiceProvider.php) via `extra.laravel.providers` in [`composer.json`](../composer.json).
- **Runtime Dependencies**:
  - PHP `^8.2` with `ext-json`
  - `laravel/framework` `^11.0|^12.0|^13.0`
  - `nikic/php-parser` `^5.0` (AST parsing of `JsonResource` classes)
  - `phpstan/phpdoc-parser` `^2.0` (parsing `@return array{...}` docblock shapes of `JsonResource` classes)
  - `symfony/yaml` `^7.0|^8.0` (YAML spec output)
- **Development & Quality Tooling**:
  - `phpunit/phpunit` `^11.0|^12.0` + `orchestra/testbench` `^9.0|^10.0|^11.0` + `turkeryildirim/phpunit-json-coverage-report` `^1.0`
  - `phpstan/phpstan` `^2.3` + `larastan/larastan` `^3.15`
  - `squizlabs/php_codesniffer` `^4.0`

---

## Repository Directory Map

| Path | Purpose |
|---|---|
| [`config/api-spec.php`](../config/api-spec.php) | Default configuration (`auto_discovery`, `route_blocklist`, `response_macros`, `shared_responses`, `openapi`, `asyncapi`, `postman`, `scan` including `schemas`, `middleware_map`). |
| [`src/LaravelApiSpecsServiceProvider.php`](../src/LaravelApiSpecsServiceProvider.php) | Merges package config, registers Artisan commands, publishes `api-spec-config`, and registers `AboutCommand` metadata. |
| [`src/AST/`](../src/AST) | Static AST analysis: `ResourceParser`, `PhpDocShapeParser` and `ModelAttributeTypes` for Laravel `JsonResource` classes (PHPDoc shapes, `@mixin` models, casts), `ResponseMacroParser` for response macro calls. |
| [`src/Attributes/`](../src/Attributes) | PHP attributes for explicit OpenAPI and AsyncAPI metadata (`ApiResponse`, `AsyncApiChannel`, `DefineSchema`, `ExcludeRoute`, `HeaderParameter`, `Operation`, `PathParameter`, `QueryParameter`, `RequestBody`, `Response`, `SchemaField`). |
| [`src/Console/`](../src/Console) | Artisan spec generation commands (`spec:generate`, `spec:openapi`, `spec:asyncapi`, `spec:postman`). |
| [`src/Contracts/`](../src/Contracts) | Package contracts (`SpecFormatterInterface`). Excluded from PHPUnit coverage instrumentation. |
| [`src/Discovery/`](../src/Discovery) | Project introspection pipeline (`DiscoveryEngine`, `ClassFileScanner`, `RouteDiscovery`, `FormRequestDiscovery`, `ModelDiscovery`, `SchemaRegistry`, `ResponseTemplateRegistry`, `MiddlewareDiscovery`, `EventDiscovery`). |
| [`src/Formatters/`](../src/Formatters) | Output serialization implementations (`JsonFormatter`, `YamlFormatter`). |
| [`src/Report/`](../src/Report) | Diagnostic accumulator and console renderer (`DiscoveryReport`). |
| [`src/Schema/OpenApi/`](../src/Schema/OpenApi) | OpenAPI 3.1 document builder (`OpenApiSpec`). |
| [`src/Schema/AsyncApi/`](../src/Schema/AsyncApi) | AsyncAPI 3.1 document builder (`AsyncApiSpec`). |
| [`src/Schema/Postman/`](../src/Schema/Postman) | Postman Collection v2.1 document builder (`PostmanCollection`). |
| [`tests/TestCase.php`](../tests/TestCase.php) | Orchestra Testbench base class that loads `LaravelApiSpecsServiceProvider`. |
| [`tests/Fixtures/`](../tests/Fixtures) | Reusable static test fixtures grouped by domain (`AST/`, `Discovery/`, `Engine/`, `Integration/`, `Macro/`, `Schemas/`). |
| [`tests/Integration/`](../tests/Integration) | End-to-end integration tests exercising full spec generation pipelines. |
| [`tests/Unit/`](../tests/Unit) | Unit test suites mirroring the `src/` directory layout. |
| [`scripts/smoke-test-external.sh`](../scripts/smoke-test-external.sh) | External-project smoke test runner for `about` and spec generation commands. |
| [`.github/workflows/`](../.github/workflows) | GitHub Actions workflows for CI matrix verification (`ci.yml`) and automated SemVer releases (`release.yml`). |

---

## Quick Verification Commands

All verification scripts are defined in [`composer.json`](../composer.json):

```bash
composer phpcs          # Check PSR-12 coding style across src, config, tests
composer phpstan        # Run PHPStan Level 8 + Larastan across src, config
composer test           # Run the PHPUnit test suite
composer test:coverage  # Run PHPUnit with Xdebug coverage report output
composer check          # Run @phpcs, @phpstan, and @test in sequence
```

To auto-fix fixable PSR-12 formatting issues:

```bash
composer phpcbf
```

---

## Documentation Navigation Map

- [`docs/ARCHITECTURE.md`](./ARCHITECTURE.md) — ServiceProvider config merging, discovery pipeline, AST parsing, schema builders, formatters, attributes, console commands, and architectural boundaries.
- [`docs/TESTING.md`](./TESTING.md) — PHPUnit attribute conventions, base `TestCase` selection, unit and integration suite layout, AAA & data-provider rules, fixture isolation, `phpunit.xml.dist` behavior, and coverage expectations.
- [`docs/CODE_STANDARDS.md`](./CODE_STANDARDS.md) — `strict_types`, PHP `^8.2` feature floor, PSR-12 rules, PHPStan Level 8 + Larastan type-narrowing patterns, and strict comment policy.
- [`docs/RELEASE_AND_SEMVER.md`](./RELEASE_AND_SEMVER.md) — Conventional Commit mapping, inline SemVer & `CHANGELOG.md` release automation, CI matrix rules, and `dev` sync workflow.

---

## Non-Negotiable Engineering Invariants

1. **Strict Types Everywhere**: Every PHP file in `src/`, `config/`, and `tests/` must start with `declare(strict_types=1);`.
2. **PHP `^8.2` Feature Floor**: Never introduce PHP 8.3+ syntax (such as `#[\Override]` or typed class constants); code must pass on PHP 8.2, 8.3, 8.4, and 8.5.
3. **PSR-12 Compliance**: All code under `src/`, `config/`, and `tests/` must pass `composer phpcs` with lines `<= 120` characters.
4. **PHPStan Level 8 + Larastan**: All code under `src/` and `config/` must pass `composer phpstan` with strict PHPDoc array shapes and explicit type narrowing.
5. **PHPUnit Attribute Metadata & Strictness**: Use `#[Test]`, `#[DataProvider]`, and `#[CoversClass]` attributes exclusively; tests run in random order with `failOnDeprecation`, `failOnNotice`, `failOnWarning`, `failOnRisky`, and `beStrictAboutOutputDuringTests` enabled.
6. **Comment Discipline**: Use PHPDoc blocks and PHP attributes; omit trivial inline comments and add brief "why" comments only for non-obvious or critical logic.
7. **Full Gate Before Done**: Run `composer check` after final edits and verify every check passes.
