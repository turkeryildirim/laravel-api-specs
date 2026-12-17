# Changelog

## [v2.1.0] - 2026-12-17

- Merge pull request #7 from turkeryildirim/dev
- refactor: remove httpCode from ApiResponse and require template refs
- docs: document schema attributes, response templates and macro inference
- feat: add attribute-driven schemas and response templates with model inference

## [v2.0.0] - 2026-12-17

- Merge pull request #6 from turkeryildirim/dev
- docs: document expanded shape, expression and @mixin inference
- feat: infer richer PHPDoc shapes, expression types and @mixin model attributes
- docs: list phpdoc-parser as a runtime dependency in the agent index
- test: cover the remaining happy paths of macro data inference
- feat: type date-time fields and resolve grouped use imports in PHPDoc shapes
- fix: match class-based middleware in shared response patterns
- docs: document PHPDoc shapes, macro data inference and shared responses
- feat: unwrap data chains, resolve resource collections, map named macro arguments and add shared responses
- feat!: type resource fields from PHPDoc array shapes

## [v1.3.0] - 2026-12-16

- Merge pull request #5 from turkeryildirim/dev
- feat: follow chained calls and controller helpers when inferring macro responses
- ci: audit newest dependency resolution for security advisories

## [v1.2.0] - 2026-12-16

- Merge pull request #4 from turkeryildirim/dev
- fix: accept ArgPlaceholder nodes in response macro parsing
- docs: document response macro inference
- feat: infer response bodies from configured response macros

## [v1.1.0] - 2026-12-12

- Merge pull request #3 from turkeryildirim/dev
- docs: document attribute usage with examples
- feat: describe path parameters with attributes and PHPDoc
- feat: drop the trailing period from operation summaries
- feat: declare operation tags at the document root

## [v1.0.0] - 2026-12-12

- Merge pull request #2 from turkeryildirim/dev
- ci: run the test matrix only for pull requests targeting main
- test: isolate discovery warnings from framework routes
- Merge branch 'test' into dev
- fix: quote numeric mapping keys in YAML specifications
- feat: express combined security requirements on operations
- feat: describe request and response headers
- feat: support explicit request bodies and composed schemas
- feat: register reusable OpenAPI components and resolve Postman schema references
- feat: document size and conditional required validation rules
- fix: normalize Laravel regex delimiters in OpenAPI patterns
- feat!: reflect nullable validation rules in generated schemas
- docs: plan OpenAPI schema and operation enhancements

## [v0.1.0] - 2026-11-30

- Merge pull request #1 from turkeryildirim/dev
- fix: rename package to turkeryildirim/laravel-api-specs and fix PHP 8.2/Laravel 12 CI tests
- fix: resolve Laravel 12/13 invokable middleware TypeError, Symfony YAML 8 map test, and CI Laravel 11 install
- feat: initial Laravel API Specs package for OpenAPI 3.1, AsyncAPI 3.1, and Postman v2.1

