# Laravel API Specs

[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE.md)
[![CI](https://github.com/turkeryildirim/laravel-api-specs/actions/workflows/ci.yml/badge.svg)](https://github.com/turkeryildirim/laravel-api-specs/actions/workflows/ci.yml)

Generate **OpenAPI 3.1.0**, **AsyncAPI 3.1.0**, and **Postman Collection v2.1** specifications directly from your Laravel codebase.

`turkeryildirim/laravel-api-specs` inspects your registered routes, controller signatures, `FormRequest` validation rules, `JsonResource` classes, Eloquent models, middleware, events, and observers using PHP reflection and `nikic/php-parser` AST analysis—with PHP 8 attributes available whenever you want explicit control.

---

## Table of Contents

- [What It Is & Why Use It](#what-it-is--why-use-it)
- [What It Does NOT Do / When Not to Use It](#what-it-does-not-do--when-not-to-use-it)
- [Requirements & Installation](#requirements--installation)
- [Usage & Artisan Commands](#usage--artisan-commands)
- [Auto-Discovery vs Explicit Mode](#auto-discovery-vs-explicit-mode) (including [Response Macros](#response-macros) and [Shared Responses](#shared-responses))
- [PHP 8 Attributes Reference](#php-8-attributes-reference)
- [Configuration Reference & Gotchas](#configuration-reference--gotchas)
- [Development & Quality Checks](#development--quality-checks)
- [License](#license)

---

## What It Is & Why Use It

`turkeryildirim/laravel-api-specs` produces machine-readable API specifications from your existing Laravel application without requiring you to maintain separate YAML/JSON documentation files by hand:

- **OpenAPI `3.1.0`** (JSON or YAML) from Laravel routes, controllers, `FormRequest` rules, `JsonResource` / `ResourceCollection` return types, Eloquent models, and route middleware.
- **AsyncAPI `3.1.0`** (JSON or YAML) from Laravel events, `ShouldBroadcast` events, Eloquent observers, and `#[AsyncApiChannel]` attributes.
- **Postman Collection `v2.1`** (JSON) grouped by controller tag with path variables, query parameters, `{{base_url}}`, `request.auth` security mapping, and generated JSON request body examples.

It is a good fit when your Laravel API follows standard conventions—controller classes or invokable controllers, `FormRequest` validation, `JsonResource` responses, and Eloquent models—and you want to generate specs in CI or locally via Artisan commands.

---

## What It Does NOT Do / When Not to Use It

Before adopting this package, be aware of its boundaries:

- **No web UI routes**: It does not serve Swagger UI, Redoc, or AsyncAPI Studio endpoints. It only writes generated specifications to a file or stdout.
- **No runtime request execution**: It never executes controller actions, sends HTTP requests, or runs database queries beyond `Schema::getColumnListing()` for model column discovery.
- **Limited `JsonResource::toArray()` AST support**: It parses direct `return [...]` array literals, `return array_merge([...], ...)`, and supported helpers (`$this->when(...)`, `$this->whenLoaded(...)`, `$this->whenCounted(...)`, `$this->count(...)`, resource `::make`/`::resolve`/`::collection`, `new Resource(...)`, ternaries, and `??`). Dynamically constructed arrays (such as building `$data = []` across statements or wrapping returns in helper methods) are not parsed.
- **No closure route support**: Routes backed by closures instead of controller actions are skipped with a warning in the discovery report.

If your endpoints rely heavily on dynamic runtime response builders or closure routes, consider maintaining specs with explicit `#[Response(schemaOverride: ...)]` definitions or using a contract-first OpenAPI workflow. Response factories registered with `Response::macro()` can be described once in `response_macros` (see [Response Macros](#response-macros)); only the literal call shape is analyzed, never the macro body.

---

## Requirements & Installation

- **PHP**: `^8.2` (`ext-json`; Laravel 13 requires PHP `^8.3`)
- **Laravel**: `^11.0 | ^12.0 | ^13.0`

Install via Composer:

```bash
composer require turkeryildirim/laravel-api-specs
```

The package uses Laravel package auto-discovery to register `Turker\LaravelApiSpecs\LaravelApiSpecsServiceProvider`.

Publish the configuration file if you want to customize defaults:

```bash
php artisan vendor:publish --tag=api-spec-config
```

This publishes `config/api-spec.php`.

---

## Usage & Artisan Commands

Generate specifications using the dedicated Artisan commands or the generic `spec:generate` command:

```bash
# OpenAPI 3.1.0 (JSON to stdout, or YAML to file)
php artisan spec:openapi
php artisan spec:openapi --format=yaml --output=docs/openapi.yaml

# AsyncAPI 3.1.0
php artisan spec:asyncapi
php artisan spec:asyncapi --format=yaml --output=docs/asyncapi.yaml

# Postman Collection v2.1 (JSON)
php artisan spec:postman --output=docs/postman-collection.json

# Generic generator (--type: openapi | asyncapi | postman, --format: json | yaml)
php artisan spec:generate --type=openapi --format=json
php artisan spec:generate --type=asyncapi --format=yaml --output=docs/asyncapi.yaml
php artisan spec:generate --type=postman --output=docs/collection.json
```

YAML output quotes numeric mapping keys, including OpenAPI response status codes. Other mapping keys are
quoted when needed by the YAML serializer. JSON output uses the existing JSON formatter.

### Stdout vs `--output=` and `DiscoveryReport` Behavior

All spec commands inspect the discovery report after building the specification:

- **Without `--output=`**: The generated specification is printed to **stdout**. If the discovery report contains any warnings or errors, the rendered `DiscoveryReport` is written to **stderr**, keeping stdout clean for shell redirection:

  ```bash
  php artisan spec:openapi > openapi.json
  ```

- **With `--output=`**: The specification is written to the target path (creating missing parent directories automatically). If the discovery report contains warnings or errors, it is printed to standard console output after the confirmation message.

Example report output when gaps or skipped routes are detected:

```text
═══ Discovery Report ═══

⚠ [routes] Skipping closure/invalid route: debug/ping
⚠ [request_body] No FormRequest for POST /api/items (ItemController::store)
⚠ [response] No JsonResource return type for GET /api/stats (StatsController::index)

Tip: Add FormRequests, JsonResource return types, or use attributes to fill gaps.
```

### `php artisan about` Integration

The service provider registers a **Laravel API Specs** section in `php artisan about` displaying the configured OpenAPI version, AsyncAPI version, and whether Auto Discovery is `ENABLED` or `DISABLED`.

---

## Auto-Discovery vs Explicit Mode

The `auto_discovery` flag in `config/api-spec.php` controls how aggressively the engine infers schema metadata:

- **`auto_discovery = true` (default)**: Discovers all non-fallback, non-blocklisted controller routes and infers tags, `operationId`, `FormRequest` request bodies, `JsonResource` response schemas, Eloquent model schemas, middleware security schemes, and convention-based events/observers.
- **`auto_discovery = false` (explicit mode)**:
  - **OpenAPI / Postman**: Only routes whose controller method has explicit metadata—a PHPDoc block or at least one of `#[Operation]`, `#[PathParameter]`, `#[QueryParameter]`, `#[HeaderParameter]`, `#[RequestBody]`, `#[Response]`, or `#[ApiResponse]`—are included. Automatic tag extraction, `Tag.method` `operationId` generation, `FormRequest` body inference, `JsonResource` return-type inference, middleware security mapping, model scanning, and resource directory scanning are disabled. Explicit attributes, PHPDoc summary/description/`@deprecated`, path parameters, named route `operationId`s, and `JsonResource` schemas referenced via `#[Response(resource: ...)]` or method return types on included routes still appear.
  - **AsyncAPI**: Convention-based event and observer discovery is disabled, while `#[AsyncApiChannel]` attribute discovery **remains active in both `auto_discovery = true` and `auto_discovery = false` modes**.

### Routes, Path Parameters, Operation IDs & CRUD Semantics

`RouteDiscovery` iterates over registered Laravel routes (skipping fallback routes, `route_blocklist` matches, closure/invalid actions, and methods/classes marked with `#[ExcludeRoute]`):

- **Path parameters**: Extracted from route URI placeholders (`{id}`, `{slug?}` marks `required: false`). Parameter types are resolved from matching controller method parameter type hints (`int` -> `integer`, `float` -> `number`, `bool` -> `boolean`, otherwise `string`), and any `$route->wheres` regex constraints are attached as `schema.pattern`.
- **Tags & `operationId`**: In auto-discovery mode, the default tag is the controller short name without `Controller` (e.g., `ProductController` -> `Product`). The base `operationId` uses `$route->getName()` if named, or `Tag.method` otherwise. Invokable controllers (`__invoke`) map to `Tag.invoke`. Every tag used by an operation (auto-derived or set via `#[Operation(tags: ...)]`) is automatically declared in the root `tags` list as `{name: ...}`, in both discovery modes. Tags configured in `openapi.tags` are listed first, keep their order and extra fields (`description`, `externalDocs`), and take precedence over auto-declared entries with the same name. No `tags` key is emitted when there are none.
- **Multi-method & duplicate `operationId` disambiguation**: When a single route responds to multiple HTTP methods (excluding `HEAD`), `DiscoveryEngine` appends the lowercase HTTP method (e.g., `Product.update.put`, `Product.update.patch`). Any remaining collisions across routes receive numeric suffixes (`.2`, `.3`, ...).
- **PHPDoc metadata**: The first line of a controller method docblock becomes `summary`, subsequent non-tag lines become `description`, and `@deprecated` marks `deprecated: true`. A single trailing period is stripped from the summary (`List items.` -> `List items`; `...` is kept). `@param <type> $name Text` lines for a URI placeholder supply the path parameter `description` (single-line; `#[PathParameter]` takes precedence).
- **CRUD status codes**: When no explicit `#[Response]` attribute is present, `index` defaults to `200`, `store` to `201`, `destroy` to `204` (`No content` with no response body), and other methods to `200`.

### FormRequest Two-Pass Rule Mapping

When a `POST`, `PUT`, or `PATCH` action type-hints a `FormRequest` subclass in auto-discovery mode, `FormRequestDiscovery` resolves the `FormRequest` through the service container—falling back to `ReflectionClass::newInstanceWithoutConstructor()` if container resolution throws `ValidationException` (from `ValidatesWhenResolved`) or any other `Throwable`—and compiles `rules()` into a schema tree where each field's rules are parsed in two passes:

1. **Base type resolution**:
   - `string`, `digits:*` -> `string`
   - `integer` -> `integer`
   - `numeric` -> `number`
   - `boolean` -> `boolean`
   - `array` -> `array` (with `items: {}`)
   - `file`, `image` -> `string` (`format: binary`)
   - `date` -> `string` (`format: date`)
   - `email` -> `string` (`format: email`)
   - `url` -> `string` (`format: uri`)
   - `uuid` -> `string` (`format: uuid`)
   - `ip` -> `string` (`format: ipv4`)
   - `json` -> `object`
   - `Rule::enum(...)` -> `integer` for `int`-backed `BackedEnum`, `string` for `string`-backed `BackedEnum` and `UnitEnum`
   - Unmatched rules default to `string`.
2. **Constraint application & `required`**:
   - `min:N`, `max:N`, `between:N,M` -> `minLength`/`maxLength` on `string`, `minItems`/`maxItems` on `array`, `minimum`/`maximum` on `integer`/`number`
   - `size:N` sets both bounds for strings, arrays, nested objects, and numeric fields. Binary files expose the size in
     kilobytes as `x-laravel-size-kb` because JSON Schema string length does not measure uploaded file size.
     Fractional or negative lengths are represented as unsatisfiable for non-null strings and arrays.
   - `required_if:field,value,...` produces JSON Schema `if`/`then` conditions for fields on the same object,
     including sibling fields within wildcard array items. The condition requires the trigger to be present
     and rejects null, empty arrays, empty objects, and empty or whitespace-only strings in the required field.
     Cross-object dependencies and `Rule::requiredIf(...)` produce discovery warnings and are omitted.
     Laravel's loose comparison of differently formatted numeric strings cannot always be represented exactly.
   - `in:a,b,c` and `Rule::in(...)` (scalars, `BackedEnum` values, and `UnitEnum` names) -> `enum`
   - `Rule::enum(...)` -> `enum` from `BackedEnum` values or `UnitEnum` case names, honoring `only()` and `except()`
   - `regex:pattern` -> `pattern` with the PCRE delimiters removed. Rules containing `|` must use array
     syntax, for example `['regex:/^(draft|published)$/']`. Invalid patterns, modifiers, and detected
     PCRE-specific constructs produce a discovery warning and omit `pattern`. Other PCRE constructs may
     still differ from the regular-expression dialect used by OpenAPI consumers.
   - `digits:N` -> `type: string` with `pattern: ^\d{N}$`
   - `confirmed` -> `x-confirmed: true`
   - `nullable` allows `null` through a type union and adds `null` to an `enum`, when present.
   - `required` adds the field to the schema's `required` list and rejects null even with `nullable`.
     With `sometimes`, the field is optional but still rejects null when `required` is present.
     Laravel also rejects empty values for `required`, which the generated schema does not fully model.

**Nested dot-notation keys** compile into nested OpenAPI `object` and `array` schemas (including nested `required` arrays):
- `address.city` compiles `address` as `type: object` with `properties.city` (and adds `'city'` to `address.required` when `required` is present without `sometimes`).
- `items.*` compiles `items` as `type: array` with the element schema under `items` (preserving array constraints such as `min` or `max` defined on `items`).
- `items.*.name` compiles `items` as an `array` of `object` items with nested `properties.name` and a nested `required` array inside `items.items`.

### `JsonResource` AST Parsing

Controller return types (including union return types containing a `JsonResource` or `ResourceCollection` subclass) and `#[Response(resource: ...)]` references are analyzed via `ResourceParser` (`nikic/php-parser`):

- `ResourceCollection` subclasses wrap the item schema in `{ type: "object", properties: { data: { type: "array", items: ... } } }` and are inlined per endpoint rather than registered in `components.schemas`.
- `JsonResource` subclasses are registered in `components.schemas` under their short class name.
- Nested resource expressions (`SomeResource::make(...)`, `SomeResource::resolve(...)`, `new SomeResource(...)`, `SomeResource::collection(...)`) pass through AST `NameResolver`, resolving aliased `use` imports before normalizing `$ref` targets to short class names (`#/components/schemas/{ShortName}`).
- Conditional helpers:
  - `$this->when(...)` and `$this->whenLoaded(...)` inspect the second argument expression; single-argument `$this->whenLoaded('rel')` falls back to key-name heuristics. Passing `null` as the third argument produces a nullable schema.
  - `$this->whenCounted(...)` and `$this->count(...)` produce `{ type: "integer" }`.
- OpenAPI 3.1 nullable schemas:
  - Null-coalescing (`$expr ?? null`), ternaries returning `null`, `null` literals, and 3-arg `when(..., ..., null)` convert scalar types into OpenAPI 3.1 type arrays (e.g., `['string', 'null']`) and `$ref` schemas into `anyOf` with `['type' => 'null']`.
- PHPDoc array shapes: a `@return array{...}` tag on `toArray()` (phpstan/psalm syntax, parsed with `phpstan/phpdoc-parser`) wins over the code-based inference for the keys it lists; keys that are only in the code keep their inference, keys that are only in the shape are added, and non-optional shape keys become `required`. When `toArray()` is not a literal array, the shape alone describes the resource.
- `@mixin <Model>` and `@property` tags: the resource class docblock can mix in an Eloquent model. Property types are read from the model's `$casts`, `@property` tags (`ModelAttributeTypes`, casts winning over tags), and typed properties of the resource; `$this->attr` / `$this->resource->attr` expressions and shape keys absent from the code use those types. Shape entries win per key, then declared attribute types, then code inference.
- Expression inference also covers `(int)`/`(string)`/`(bool)`/`(float)`/`(array)`/`(object)` casts, `now()`/`today()`/`tomorrow()`/`yesterday()` and DateTime/Carbon constructors and `parse()`, common Carbon/Collection methods (`count`, `sum`, `avg`, `isEmpty`, `keys`, `all`, `filter`, `map`, `pluck`, `toJson`, `format`, `toIso8601String`, `toDateString`, `getTimestamp`, `diffForHumans`, among others), binary operators (arithmetic, concatenation, bitwise, shifts, comparisons, logical), unary `-`/`+`/`!`, interpolated strings, class constants and enum cases, and literal arrays (string-keyed arrays become objects, homogeneous lists carry item schemas).

```php
/**
 * @return array{
 *     uuid: string,
 *     sort_order: int,
 *     price: float|null,
 *     translations: list<array{locale: string, title: string}>,
 *     buttons: array<int, ButtonResource>,
 *     meta?: array<string, mixed>
 * }
 */
public function toArray(Request $request): array
```

  Mapping: `string`/`non-empty-string` (`minLength: 1`), `numeric-string`/`literal-string`/`class-string`/`non-falsy-string` -> `string`, `int`/`integer` -> `integer`, `positive-int`/`negative-int`/`non-negative-int`/`non-positive-int` and `int<min, max>` -> `minimum`/`maximum` bounds, `float`/`double` -> `number`, `bool`/`boolean`/`true`/`false` -> `boolean`, `null` unions -> nullable, `mixed` -> `{}`, `scalar` -> `['boolean', 'integer', 'number', 'string']`, `array-key` -> `['integer', 'string']`, literal types (`'a'|'b'`, `1|2`, `1|2.5`) -> `enum` (compatible union members merge), `list<T>`/`array<int, T>`/`T[]`/`iterable<T>`/`Traversable<T>` -> array of `T`, `non-empty-list`/`non-empty-array` -> `minItems: 1`/`minProperties: 1`, `array{...}`/`list{...}` -> object/list shapes (optional `key?:` entries are not `required`; numeric indexes still produce object `properties`), `array<string, T>` -> object with `additionalProperties`, a `BackedEnum` -> `enum` of backing values with the backing type, a `UnitEnum` -> `enum` of case names, a class constant or enum case (`Foo::BAR`, `Priority::High`) -> literal schema of its value, a `JsonResource` class (resolved through fully qualified names, `use` imports and group `use` imports) -> `$ref` to its component schema, a `ResourceCollection` -> `{}`, `self`/`static` -> `$ref` to the current resource, `Carbon` and other `DateTimeInterface` implementations -> `string` with `format: date-time`, unknown classes -> `{}`. A shape entry that repeats the `type` inferred from the code keeps the keywords inference added, so `created_at: string` stays `string` with `format: date-time`.
- Key-name heuristics (`ResourceParser::guessTypeFromKey()`) when an expression cannot be statically typed and no shape covers the key:
  - `id`, `*_id` -> `integer`
  - `count`, `count_*`, `*_count` -> `integer`
  - `*_at`, `*date*` -> `string` (`format: date-time`)
  - `is_*`, `has_*` -> `boolean`
  - `*price*`, `*amount*`, `*total*` -> `number` (`format: double`)
  - Fallback -> unspecified schema (`{}`), because a guessed `string` is wrong for ints, bools and lists more often than it is right

### Response Macros

Apps that build every response through `Response::macro(...)` can declare those macros in `response_macros`; no `#[Response]` attributes are needed. In auto-discovery mode, `return response()->macroName(...)` and `return Response::macroName(...)` statements (also inside ternary branches) in a controller method are read with `ResponseMacroParser`:

- The macro's `envelope` schema is emitted as the response body and the argument named by `data_argument` fills the envelope property `data_property`: `new XResource(...)` / `XResource::make(...)` becomes the resource schema, `XResource::collection(...)` an array of it, a literal array an object with the literal keys (scalar value types inferred, anything else unspecified), no argument or `null` becomes `{ type: "null" }`, and any other expression is left unspecified.
- Chained calls on the result (`response()->success(...)->header(...)->withHeaders(...)`) are unwrapped to the macro call.
- A `return $this->helper(...)`, `self::helper(...)` or `static::helper(...)` is followed into that method of the same controller (private, protected, inherited and trait methods included) and its return statements are analyzed the same way, up to 5 levels deep; cycles are cut and a helper without a macro call contributes nothing.
- Method chains on the data argument (`(new WalletResource($w))->additional(...)`) are unwrapped down to the `new X(...)` / `X::make(...)` / `X::collection(...)` call. Eloquent model queries on the argument (`User::findOrFail(...)`, `User::create(...)`, `User::all()`, `User::where(...)->get()`, ...) become `$ref` to the auto-discovered model schema, or `type: array` with that item schema for collection queries.
- `ResourceCollection` subclasses resolve the collected resource from `$collects`, else from Laravel's naming convention (`WalletCollection` -> `Wallet` or `WalletResource` in the same namespace). A collection that overrides `toArray()` with a literal array is parsed like a resource (`$this->collection` becomes an array of the collected resource); otherwise the data is an array of the collected resource.
- Named arguments are mapped to the macro's parameters. The parameter names are read by reflection from the registered macro closure at the configured `data_argument` / `status_argument` position; `data_parameter` / `status_parameter` override or replace that (for macros not registered at generation time). A missing data argument means `null`.
- The status comes from `status`, or from the literal integer at `status_argument` (positional or by name); a macro call whose status is not a literal is skipped.
- A call with status below 400 replaces the CRUD default status and body (`store` 201, `destroy` 204 and so on). Calls with status 400 or higher are added next to the default success response, which stays when no success macro call is found.
- Several calls with the same status are merged: identical schemas collapse, different ones are combined with `oneOf`.
- `#[Response]` attributes still replace everything. With `auto_discovery` set to `false`, macro calls are not analyzed, like return type inference.
- Class-level `#[ApiResponse(name: 'success', ...)]` templates act as macro definitions when no `response_macros` config entry uses the same name, so `response()->success(...)` can be inferred without adding anything to the controller method.

```php
'response_macros' => [
    'success' => [
        'status' => 200,
        'envelope' => [
            'type' => 'object',
            'properties' => [
                'status' => ['type' => 'string', 'example' => 'ok'],
                'message' => ['type' => ['string', 'null']],
            ],
        ],
    ],
    'error' => [
        'status_argument' => 2,
        'envelope' => [
            'type' => 'object',
            'properties' => [
                'status' => ['type' => 'string', 'example' => 'error'],
                'message' => ['type' => 'string'],
                'code' => ['type' => 'string'],
                'request_id' => ['type' => ['string', 'null']],
            ],
        ],
    ],
],
```

### Shared Responses

`shared_responses` declares responses (typically 401/403/422/500) that are added to operations without writing `#[Response]` on every action. Operations with `#[Response]` attributes are never extended, since explicit attributes replace everything. A status already present on the operation (inferred from a macro, a return type or the CRUD default) always wins over a shared entry.

```php
'shared_responses' => [
    ['status' => 401, 'description' => 'Unauthenticated', 'schema' => ['$ref' => '#/components/schemas/Error'],
        'when' => ['middleware' => ['auth:*']]],
    ['status' => 422, 'description' => 'Validation failed', 'when' => ['request_body' => true]],
    ['status' => 500, 'description' => 'Server error'],
],
```

Each entry takes `status` (int, required), `description` (defaults to the HTTP status text), `schema` (any schema, including a `$ref` to a configured component) and `when`. Without `when` the entry applies to every operation; with it, all given conditions must match: `middleware` (list of `fnmatch` patterns tested against the route's middleware names, such as `auth:*` or `App\Http\Middleware\EnsureTokenIsValid`; backslashes match literally. This condition requires auto-discovery), `request_body` (`true` only operations with a request body, `false` only without) and `methods` (HTTP methods).

### Eloquent Models

In auto-discovery mode, `ModelDiscovery` scans configured model directories (`app/Models` by default) for non-abstract `Model` subclasses and registers schemas under `components.schemas`:

1. Attempts `Schema::getColumnListing($model->getTable())` (wrapped safely via `rescue()`).
2. If no database connection or table columns are available, falls back to `$model->getFillable()`, prepending `id` if missing and appending `created_at` / `updated_at` when `$model->usesTimestamps()` is true. (Models with empty `$fillable` and no database columns yield an empty `properties` object.)
3. Applies `$hidden` exclusions and `$visible` allowlists.
4. Maps `$casts` first (`ModelAttributeTypes::castToSchema()`: `string`/`hashed`, `int`/`integer`/`timestamp`, `real`/`float`/`double`, `decimal`, `bool`/`boolean`, `array`, `json`/`object`/`collection`, `date`/`immutable_date`, `datetime`/`immutable_datetime`/custom variants, `encrypted:<cast>`, enum casts, and `AsArrayObject`/`AsCollection`/`AsEncryptedArrayObject`/`AsEnumArrayObject`/`AsEnumCollection`), then reads the model's `@property` tags, and finally falls back to column-name heuristics (`id`/`*_id`, `*_at`, `date`/`date_*`/`*_date`, `is_*`/`has_*`, `*price*`/`*amount*`/`*total*`, `count*`/`*_count`, `email`, `uuid`/`*_uuid`). Without a database connection, declared casts and `@property` attributes stand in for columns.

### Middleware Security Mapping

`MiddlewareDiscovery` inspects route middleware against `api-spec.middleware_map`:

- **Exact match**: e.g. `auth:sanctum` or `auth.basic` matches the exact key.
- **Prefix fallback**: Parameterized middleware such as `auth:api-token` matches the first `middleware_map` entry sharing the same prefix before `:` (e.g., `auth:*`).
- **OAuth2 flows**: Entries with `'type' => 'oauth2'` in `middleware_map` automatically receive a `clientCredentials` flow using the entry's optional `'tokenUrl'` value, falling back to `url('/oauth/token')` when omitted or empty.

Matched schemes are added to `components.securitySchemes` and attached as alternatives to each operation's `security` array. `#[Operation(security: ...)]` overrides middleware discovery. For example, `#[Operation(security: [['bearer' => [], 'apiKey' => []], ['oauth' => ['read']]])]` requires both bearer and apiKey, or OAuth with the `read` scope. Define referenced schemes in `openapi.components.securitySchemes` or discover them through middleware. Unknown schemes produce warnings.

Omitting `security` inherits root security when middleware did not set operation security. `security: []` disables root security for the operation. `security: [[]]` emits an anonymous alternative as `{}`. Scope lists are preserved in OpenAPI.

Postman selects the first fully representable alternative. It can combine one HTTP or OAuth authentication method with API keys in headers or query parameters. Additional keys use `{{api_key_<scheme-name>}}` placeholders. OAuth credentials use a bearer token placeholder, which must carry the required scopes. When no alternative can be represented, a warning is emitted and no partial authentication is generated.

### Reusable OpenAPI Components

Declare named schemas and security schemes in `openapi.components`. References such as
`#/components/schemas/ErrorResponse` can be used in `#[Response(schemaOverride: ...)]` and other schemas.
Component names may contain letters, digits, `.`, `_`, and `-`. Configured definitions take precedence over
discovered definitions with the same name and produce a discovery warning. Short-name collisions between
discovered classes also produce a warning. Invalid component names and unresolved local component references
are reported. Other component categories are not currently supported in configuration.

Postman request examples resolve local schema references. An optional recursive property is omitted when it
would recurse, and a nullable recursive reference can produce `null`. When a required recursive value has no
finite example, the request body example is omitted and a warning is reported.
Additional validation constraints alongside `$ref` are reported when generating Postman examples.

### Attribute-Driven Schemas & `ApiResponse`

Automatic inference stays the first choice: Eloquent models are discovered from `scan.models` without `#[DefineSchema]`, resources/form requests are parsed from their source, and response macro calls are inferred from controller bodies. The attributes below only fill the gaps—reusable schemas, custom combinations, or responses that cannot be inferred.

```php
use App\Models\User;
use Turker\LaravelApiSpecs\Attributes\ApiResponse;
use Turker\LaravelApiSpecs\Attributes\DefineSchema;
use Turker\LaravelApiSpecs\Attributes\SchemaField;

// Global response templates; usable via #[ApiResponse(ref: ...)] or as macro names.
#[ApiResponse(name: 'success', status: 200, message: null, data: 'any')]
#[ApiResponse(name: 'error', description: 'Error', status: 'integer', code: 'string', message: 'string', data: null)]
class ResponseTemplates {}

#[DefineSchema(name: 'Address', description: 'Kullanıcı adres bilgisi')]
class AddressSchema
{
    #[SchemaField(example: 'İstanbul')]
    public string $city;

    #[SchemaField(nullable: true, example: '34710')]
    public ?string $postalCode;
}

#[DefineSchema(
    name: 'DetailedUser',
    merge: [User::class, 'Timestamps', 'AuditMeta'],
    omit: ['remember_token', 'email_verified_at'],
)]
#[SchemaField(name: 'full_name', type: 'string', example: 'Ahmet Yılmaz')]
#[SchemaField(name: 'email', type: 'string', description: 'Güncellenmiş açıklama')]
class DetailedUserSchema {}

#[DefineSchema(name: 'AdminUser', allOf: [User::class, 'AuditMeta'])]
#[SchemaField(name: 'permissions', type: 'array', items: 'string', example: ['users.manage'])]
class AdminUserSchema {}

class UserController
{
    // No attribute needed: the success template and model are inferred from the macro call.
    public function getUser(int $id)
    {
        return response()->success(User::findOrFail($id));
    }

    // Minimal attribute: only the data override is declared; status/message come from 'success'.
    #[ApiResponse(ref: 'success', data: User::class)]
    public function userWithStats()
    {
        return response()->success(User::findOrFail(1));
    }

    #[DefineSchema(name: 'InlinePing')]
    #[SchemaField(name: 'message', type: 'string', required: true, example: 'pong')]
    #[ApiResponse(ref: 'success', data: 'InlinePing')]
    public function ping(): void {}
}
```

- **Collection & resolution order**: `scan.schemas` (defaults to `app/`; `[]` disables directory scanning) is scanned for classes carrying `#[DefineSchema]` and class-level `#[ApiResponse]` templates. Controller class and method definitions are always collected from routes. Models, resources and form requests are resolved lazily into the same `SchemaRegistry` by class name, so a model needs no `DefineSchema` to be referenced. Definitions can reference them with `ref:` / `merge:` / `allOf:`.
- **Fields**: `#[SchemaField]` on a typed property infers `type` and `nullable` from the property declaration; `name` defaults to the property name. On a class or method, `name` is required and groups with the preceding `#[DefineSchema]` in source order. Fields added on a definition override merged fields of the same name. A non-nullable field is required unless `required: false` is given.
- **References**: `#[SchemaField(ref: User::class)]` emits `{ "$ref": "#/components/schemas/User" }`; a definition name such as `'Address'` works the same way. `items:` accepts a primitive type, enum class, definition name or model/resource/form-request class for array fields.
- **Merge / omit / pick**: `merge:` flattens `properties` and `required` from the listed sources in order; `omit:` removes fields afterwards; `pick:` keeps only the listed keys. `allOf:` takes precedence over `merge:` (a warning is reported if both are set) and emits `{ "allOf": [ { "$ref": ... }, ..., { "type": "object", "properties": { ... } } ] }` with local fields in the trailing inline object.
- **`#[ApiResponse]` templates**: Class-level attributes with `name:` register reusable body templates. `description` and named variadic fields (`status: 200`, `message: null`, `data: User::class`, ...) are merged with the template named by `ref:`; method arguments override template fields. Method-level `#[ApiResponse]` requires `ref:` (it acts as a wrapper around a template; unconditional attributes are skipped with a warning) and resolves under HTTP status `200`—control the status through configured `response_macros`/`#[Response]` when a non-200 status is needed. Value conversion: scalars become typed fields with `example`, `null` becomes `nullable: true` with `example: null`, `'any'` becomes `{}`, a model/definition class becomes `$ref`, `[User::class]` becomes an array of `$ref`, and `['merge' => [User::class, 'AuditMeta']]` merges schema properties.
- **Macro integration**: configured `response_macros` win; any `#[ApiResponse]` template whose name matches a macro call (`response()->success(...)`) supplies that macro's envelope/status when no config entry exists. The macro data argument can be a resource, a literal array, or an Eloquent model query (`User::findOrFail(...)` -> `$ref` to the auto-discovered `User` schema, `User::all()` -> array of it). Explicit `#[Response]` attributes win over `#[ApiResponse]` for the same status.
- **Warnings**: Duplicate definition/template names, circular definitions or templates, unresolved references, and property-level `#[SchemaField]` on a class that defines several schemas (ignored) are reported through `DiscoveryReport`.

### Events & Observers (AsyncAPI)

`EventDiscovery` scans the directories configured under `scan.events` and `scan.observers`:

- **Events** (`auto_discovery = true`): Discovers classes implementing `Illuminate\Contracts\Broadcasting\ShouldBroadcast`, classes in directories whose path contains `event` (case-insensitive, excluding observers), or classes whose short name ends with `Event` (excluding `*Observer`). Constructor parameter types (`int`, `float`, `bool`, `array`, fallback `string`) build the message payload. `ShouldBroadcast` events prefix the channel address with `broadcast.`.
- **Observers** (`auto_discovery = true`): Discovers classes with an `Observer` suffix or in an `observer` directory that implement any of `created`, `updated`, `deleted`, `restored`, or `forceDeleted`. Strips `Observer` from the class name and derives the channel address prefix with `Str::plural(Str::snake($modelName))` (e.g., `OrderItemObserver::created` -> channel address `order_items.created`), linking the payload `$ref` to `#/components/schemas/{Model}`.
- **`#[AsyncApiChannel]`** (`auto_discovery = true` or `false`): Scans classes and methods in the configured event/observer directories for explicit channel attributes and merges them into the discovered channels. Only `'send'` and `'receive'` are valid `action` values; any other value triggers a warning in `DiscoveryReport` and defaults to `'send'`.

---

## PHP 8 Attributes Reference

All attributes live in `Turker\LaravelApiSpecs\Attributes`. Each attribute fills or overrides what auto-discovery
infers, and any one of them on a controller method also includes that route in explicit mode
(`auto_discovery = false`).

| Attribute | Target | Purpose |
|---|---|---|
| [`#[Operation]`](#operation) | Method | `operationId`, tags, deprecation, and security requirements |
| [`#[QueryParameter]`](#queryparameter) | Method (repeatable) | Query string parameters |
| [`#[PathParameter]`](#pathparameter) | Method (repeatable) | Descriptions and schema details for URI placeholders |
| [`#[HeaderParameter]`](#headerparameter) | Method (repeatable) | Request headers |
| [`#[RequestBody]`](#requestbody) | Method | Full request body, replacing the `FormRequest` inference |
| [`#[Response]`](#response) | Method (repeatable) | Response status codes, schemas, and headers |
| [`#[DefineSchema]`](#defineschema) | Class or method (repeatable) | Reusable component schema, merging, picking/omitting, and `allOf` composition |
| [`#[SchemaField]`](#schemafield) | Class, method, or property (repeatable) | Field metadata, inferred types, examples, constraints, and references |
| [`#[ApiResponse]`](#apiresponse) | Class or method (repeatable) | Response templates and per-method responses built from variadic body field declarations |
| [`#[ExcludeRoute]`](#excluderoute) | Class or method | Removes routes from the generated specs |
| [`#[AsyncApiChannel]`](#asyncapichannel) | Class or method (repeatable) | Explicit AsyncAPI channels |

### PHPDoc Metadata

Controller method docblocks are read without any attribute:

```php
/**
 * Show a product.
 *
 * Returns the product with its variants and current price.
 *
 * @param string $product Product UUID.
 * @deprecated Use the v2 endpoint.
 */
public function show(string $product): ProductResource
{
    // ...
}
```

- The first line becomes `summary`, and a single trailing period is removed: `Show a product`.
- The following non-tag lines become `description`.
- `@deprecated` marks the operation `deprecated: true`.
- `@param <type> $name Text` supplies the description of the path parameter with the same name. Only the first line
  of the text is used, and `#[PathParameter(description: ...)]` takes precedence.

### Complete Example

```php
use App\Http\Requests\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use Turker\LaravelApiSpecs\Attributes\HeaderParameter;
use Turker\LaravelApiSpecs\Attributes\Operation;
use Turker\LaravelApiSpecs\Attributes\PathParameter;
use Turker\LaravelApiSpecs\Attributes\Response;

class ProductController
{
    /**
     * Update a product.
     *
     * Needs the X-Request-Id header.
     */
    #[Operation(id: 'products.update', tags: ['Catalog'], security: [['sanctum' => []]])]
    #[PathParameter(name: 'product', description: 'Product UUID', format: 'uuid')]
    #[HeaderParameter(name: 'X-Request-Id', required: true, description: 'Idempotency key', example: 'req-123')]
    #[Response(status: 200, description: 'Updated product', resource: ProductResource::class)]
    #[Response(status: 404, description: 'Product not found', schema: 'ErrorResponse')]
    #[Response(status: 422, description: 'Validation failed', schema: 'ErrorResponse')]
    public function update(UpdateProductRequest $request, string $product): ProductResource
    {
        // ...
    }
}
```

Here the request body still comes from `UpdateProductRequest`, and `ErrorResponse` must be defined in
`openapi.components.schemas` (it is in the default config). The `sanctum` scheme is discovered from `auth:sanctum`
middleware. `#[Response]` attributes replace the inferred responses,
so list the success response as well.

### `#[Operation]`

Target: controller method. Overrides generated operation metadata.

```php
use Turker\LaravelApiSpecs\Attributes\Operation;

#[Operation(id: 'catalog.listProducts', tags: ['Catalog', 'Products'], deprecated: true)]
public function index(): ProductCollection
{
    // ...
}
```

Parameters: `id` (`?string`), `tags` (`?list<string>`), `deprecated` (`bool = false`), `security` (`?list<array<string, list<string>>> = null`).

### `#[QueryParameter]`

Target: controller method (repeatable). Declares OpenAPI query parameters (and Postman query params).

```php
use Turker\LaravelApiSpecs\Attributes\QueryParameter;

#[QueryParameter(name: 'page', type: 'integer', minimum: 1, description: 'Page number')]
#[QueryParameter(name: 'status', type: 'string', enum: ['active', 'archived'], required: true)]
#[QueryParameter(name: 'search', type: 'string', minLength: 2, maxLength: 100, pattern: '^[a-zA-Z0-9 ]+$')]
public function index(): ProductCollection
{
    // ...
}
```

Parameters: `name`, `type = 'string'`, `format = null`, `description = null`, `required = false`, `enum = null`, `minimum = null`, `maximum = null`, `minLength = null`, `maxLength = null`, `pattern = null`, `example = null`.

### `#[PathParameter]`

Target: controller method (repeatable). Documents a URI placeholder (OpenAPI path parameter, Postman path variable). Values override what is inferred from the method's type hint and route `where()` constraints.

```php
use Turker\LaravelApiSpecs\Attributes\PathParameter;

#[PathParameter(name: 'product', description: 'Product identifier', format: 'uuid')]
public function show(string $product): ProductResource
{
    // ...
}
```

Parameters: `name`, `description = null`, `type = null` (inferred type is kept when omitted), `format = null`, `enum = null`, `minimum = null`, `maximum = null`, `minLength = null`, `maxLength = null`, `pattern = null`, `example = null`. A name that matches no URI placeholder is ignored with a warning; for duplicate names the first wins with a warning. Without the attribute, a `@param` description from the method docblock is used. Descriptions are never invented.

### `#[HeaderParameter]`

Target: controller method (repeatable). Declares an OpenAPI request header with the same parameters as
`#[QueryParameter]`.

```php
use Turker\LaravelApiSpecs\Attributes\HeaderParameter;

#[HeaderParameter(name: 'X-Request-Id', required: true, description: 'Idempotency key', example: 'abc')]
#[HeaderParameter(name: 'X-Locale', enum: ['en', 'tr'], description: 'Response language')]
public function store(StoreOrderRequest $request): OrderResource
{
    // ...
}
```

The first header is required and uses `abc` as its Postman example. Optional headers are disabled in Postman.
Duplicate names are matched case-insensitively and the first definition is retained with a warning.
`Accept`, `Content-Type`, and `Authorization` are reserved by OpenAPI and are reported and omitted.

### `#[RequestBody]`

Target: controller method. Defines the complete request body's media types and schemas. The explicit body takes precedence over an automatically discovered `FormRequest` body and also includes the route in explicit mode.

```php
use Turker\LaravelApiSpecs\Attributes\RequestBody;

#[RequestBody(
    content: [
        'application/json' => ['schema' => ['oneOf' => [
            ['$ref' => '#/components/schemas/CreateProduct'],
            ['allOf' => [
                ['$ref' => '#/components/schemas/CreateProduct'],
                ['type' => 'object', 'properties' => ['quantity' => ['type' => 'integer']]],
            ]],
        ]]],
        'application/xml' => ['schema' => ['type' => 'string']],
    ],
    required: true,
    description: 'Product payload',
)]
public function store(): void
{
    // ...
}
```

Parameters: `content` (a non-empty map of media types to OpenAPI Media Type Objects), `required = false`, `description = null`. Define referenced schemas in `openapi.components.schemas`. A schema may contain `oneOf`, `allOf`, nested schemas, and `$ref` values. The attribute defines the body inline, with references inside its media type schemas. Multiple attributes produce a discovery warning and the first is used. Invalid or empty content produces a warning and omits the request body.

For Postman JSON bodies, a media-type `example` takes precedence over a named inline example and a generated schema example. Composition examples use a deterministic `oneOf` branch and merge compatible object `allOf` branches. The generator checks a limited set of schema constraints and emits a warning when it cannot establish a unique or compatible example. Supply an explicit media-type example for other compositions.

### `#[Response]`

Target: controller method (repeatable). Replaces inferred responses for the operation with explicit definitions.

```php
use Turker\LaravelApiSpecs\Attributes\Response;

#[Response(status: 200, description: 'Authenticated user', resource: UserResource::class)]
#[Response(status: 404, description: 'User not found', schema: 'ErrorResponse')]
#[Response(status: 429, description: 'Rate limit reached', headers: [
    'Retry-After' => ['description' => 'Seconds until retry', 'schema' => ['type' => 'integer']],
])]
#[Response(status: 422, description: 'Validation failed', schemaOverride: [
    'type' => 'object',
    'properties' => [
        'message' => ['type' => 'string'],
    ],
])]
public function show(int $id): JsonResponse
{
    // ...
}
```

Parameters: `status = 200`, `description = null`, `resource = null`, `schema = null`, `schemaOverride = null`, `headers = []`.

- When `schemaOverride` is provided, it is used directly as the response schema.
- When `resource` is a `JsonResource` class, `ResourceParser` parses it for the response and registers the resource in `components.schemas` (if not a `ResourceCollection`).
- When `schema` is provided, it is resolved through `SchemaRegistry` (models, resources, form requests, and `#[DefineSchema]` names) to `['$ref' => '#/components/schemas/<name>']`, falling back to a literal `$ref` when unresolved.
- `headers` maps names to OpenAPI Header Objects for that response status. Duplicate names are matched
  case-insensitively and the first is retained. `Content-Type` is ignored with a warning as required by OpenAPI.

### `#[DefineSchema]`

Target: class or controller method (repeatable). Registers a component schema under `components.schemas`.

Parameters: `name` (string, required), `description = null`, `merge = []`, `omit = []`, `pick = null`, `allOf = []`.

- `merge` flattens the `properties` and `required` lists of each resolved source (model class, resource class, form request class, or a definition name) in order.
- `omit` removes the listed field names after merging; `pick` keeps only the listed field names (when not `null`).
- `allOf` emits `$ref` entries and remains composed instead of flattening; local `#[SchemaField]` definitions are appended as an inline object when present. If both `merge` and `allOf` are given, `allOf` wins and a warning is reported.
- Class-level `#[SchemaField]` attributes group with the closest preceding `#[DefineSchema]` in source order. Property-level `#[SchemaField]` attributes apply when the class defines a single schema; if several are defined, they are ignored with a warning.

### `#[SchemaField]`

Target: class, controller method, or typed property (repeatable). Declares one field of the nearest `#[DefineSchema]`.

Parameters: `name = null` (required on class/method, defaults to the property name on properties), `type = null`, `format = null`, `description = null`, `required = null`, `nullable = false`, `example = null`, `ref = null`, `items = null`, `enum = null`, `minimum = null`, `maximum = null`, `minLength = null`, `maxLength = null`, `pattern = null`.

- Without `type`, the field schema is inferred from the PHP property type (`int`, `float`, `string`, `bool`, `array`, `object`, enums, `DateTimeInterface`, and registered class references). `?T` and `nullable: true` emit nullable types (`anyOf` with `{ "type": "null" }` for `$ref`s).
- `ref` resolves a class or definition name to a `$ref`. `items` works with `type: 'array'` and accepts primitives, enums, definition names, or class names.
- `required` defaults to `true` unless the field is nullable; a merged field's required state is overridden accordingly.

### `#[ApiResponse]`

Target: class or controller method (repeatable). Class-level attributes define named response templates; method-level attributes define responses and can inherit a template with `ref`.

Parameters: `name = null`, `description = null`, `ref = null`, plus named variadic `...$fields` for body properties.

```php
#[ApiResponse(name: 'success', status: 200, message: null, data: 'any')]
class ResponseTemplates {}

#[ApiResponse(ref: 'success', data: [User::class])]
public function listUsers(): void {}

#[ApiResponse(ref: 'success', status: 201, message: 'Created', data: User::class)]
public function createUser(): void {}

#[ApiResponse(ref: 'success', data: ['merge' => [User::class, 'UserStats']])]
public function getUserWithStats(): void {}
```

- Class-level `name` is required; method-level `ref` is required and points to a template, so templates act as wrappers. An unknown template or missing `ref` reports a warning.
- `ref` merges the named template's fields with the method's fields (method fields win); `description` is inherited from the template unless passed on the method.
- Method-level responses resolve under HTTP status `200`. To emit another status, use `#[Response]`, a configured `response_macros` entry, or `crud_semantics.success_status`.
- Field values map to schemas as follows: `null` -> `{ nullable: true, example: null }`; `'string'`/`'integer'`/`'number'`/`'boolean'`/`'array'`/`'object'` -> type keywords; `'any'` -> `{}`; scalar literals -> typed schema with `example`; `User::class` or a definition name -> `$ref`; `[User::class]` -> array with `$ref` items; `['merge' => [...]]` -> merged object properties.
- Class-level templates are also exposed as macro configs when no `response_macros` entry uses that name, so `response()->success(...)` calls are inferred automatically.
- Explicit `#[Response]` attributes for the same status take precedence over `#[ApiResponse]`.

### `#[ExcludeRoute]`

Target: controller class or controller method. Excludes an entire controller or an individual action from route discovery in both `auto_discovery` modes.

```php
use Turker\LaravelApiSpecs\Attributes\ExcludeRoute;

#[ExcludeRoute]
class InternalHealthController
{
    // All methods excluded
}

class UserController
{
    #[ExcludeRoute]
    public function debug(): void
    {
        // Excluded from generated specs
    }
}
```

### `#[AsyncApiChannel]`

Target: class or method (repeatable). Declares an explicit AsyncAPI channel. Works in both `auto_discovery = true` and `auto_discovery = false` modes for classes located in the configured `scan.events` / `scan.observers` directories.

```php
use Turker\LaravelApiSpecs\Attributes\AsyncApiChannel;

#[AsyncApiChannel(
    address: 'orders.created',
    action: 'send',
    description: 'Emitted when a new order is placed',
    messageSchema: 'Order',
)]
class OrderCreated
{
    // ...
}
```

Parameters: `address` (`string`), `action` (`'send'|'receive'`, default `'send'`), `description` (`?string = null`), `messageSchema` (`?string = null`, resolves to `#/components/schemas/{messageSchema}`).

---

## Configuration Reference & Gotchas

`config/api-spec.php`:

```php
return [
    'auto_discovery' => true,
    'route_blocklist' => [
        '_debug*',
    ],

    // Response macros read from controller return statements; [] disables inference.
    // Per macro: 'status' (fixed int) or 'status_argument' (index of a literal int argument), 'envelope' (schema),
    // 'data_argument' (default 0, null for none), 'data_property' (envelope property filled with the data).
    'response_macros' => [],

    // Responses added to every operation without #[Response]; a status already inferred for the operation wins.
    // Entry: 'status' (int), 'description', 'schema' (may be a $ref) and 'when' (all given conditions must match):
    // 'middleware' (fnmatch patterns), 'request_body' (bool), 'methods' (list). No 'when' means every operation.
    'shared_responses' => [],

    'openapi' => [
        'version' => '3.1.0',
        'info' => [
            'title' => 'Laravel API',
            'version' => '1.0.0',
            'description' => null,
            'termsOfService' => null,
            'contact' => null,
            'license' => null,
        ],
        'servers' => [
            // A null url falls back to config('app.url', 'http://localhost') at runtime.
            ['url' => null, 'description' => 'Default'],
        ],
        'tags' => [],
        'security' => [],
        'components' => [
            'schemas' => [
                'ErrorResponse' => [
                    'type' => 'object',
                    'properties' => ['message' => ['type' => 'string']],
                ],
            ],
            'securitySchemes' => [],
        ],
    ],

    'asyncapi' => [
        'version' => '3.1.0',
        'id' => null,
        'info' => [
            'title' => 'Laravel Async API',
            'version' => '1.0.0',
            'description' => null,
        ],
        'servers' => [],
        'default_content_type' => 'application/json',
    ],

    'postman' => [
        'info' => [
            'name' => 'Laravel API Collection',
            'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
        ],
        'variable' => [
            // A null value falls back to config('app.url', 'http://localhost') at runtime.
            ['key' => 'base_url', 'value' => null],
        ],
    ],

    // null scans the default app/* directory; [] disables scanning that category.
    'scan' => [
        'models' => null,
        'events' => null,
        'observers' => null,
        'resources' => null,
        'schemas' => null,
    ],

    // Keys also match parameterized variants by prefix before ':' (e.g., auth:sanctum matches auth:api-token).
    'middleware_map' => [
        'auth:sanctum' => ['type' => 'http', 'scheme' => 'bearer', 'bearerFormat' => 'JWT'],
        'auth:api' => ['type' => 'oauth2'],
        'auth.basic' => ['type' => 'http', 'scheme' => 'basic'],
        'auth.session' => ['type' => 'apiKey', 'in' => 'cookie', 'name' => 'laravel_session'],
    ],
];
```

### Runtime Defaults & Config Merging

- **Runtime URL and title resolution**: Leaving `openapi.servers[0].url` or `postman.variable[0].value` (`base_url`) as `null` resolves `config('app.url', 'http://localhost')` at generation time. Default titles (`'Laravel API'`, `'Laravel Async API'`, `'Laravel API Collection'`) resolve dynamically from `config('app.name', 'Laravel API')`.
- **Recursive config merging**: The service provider recursively merges associative arrays while replacing list arrays wholesale. Overriding `openapi.info.title` preserves sibling `openapi.info` keys; overriding `route_blocklist` or `openapi.servers` replaces that list.
- **`scan` behavior (`null` vs `[]`)**:
  - `null` scans `[app_path('Models')]`, `[app_path('Events')]`, and `[app_path('Observers')]` respectively (`resources` defaults to `[]` when `null`, since resources referenced by routes or `#[Response]` are already parsed automatically). An absent or `null` `schemas` entry scans `app_path()` for classes with `#[DefineSchema]`.
  - `[]` explicitly disables directory scanning for that category (`schemas => []` still collects controller class/method definitions from routes).

- **`response_macros` keys**: `status` (int) or `status_argument` (zero-based index of an integer-literal argument) selects the status, `status_parameter` / `data_parameter` name the parameters used for named arguments (default: read from the registered macro closure), `envelope` is a schema array (defaults to `type: object`), `data_argument` (default `0`, `null` for a macro without data) and `data_property` (default `'data'`, `null` to leave the envelope untouched) say where the data goes.

### Practical Gotchas

- **Closure routes are skipped**: Only controller class methods and invokable controllers are included.
- **`FormRequest` constructor/container side effects**: `FormRequestDiscovery` resolves `FormRequest` classes via the container before falling back to `newInstanceWithoutConstructor()` on `ValidationException` or other throwables. Avoid side effects in `FormRequest` constructors or `prepareForValidation()` that shouldn't run during CLI generation.
- **Database connection fallback in `ModelDiscovery`**: If the CLI environment cannot connect to the database (for example, in CI without a live DB), `Schema::getColumnListing()` fails silently via `rescue()` and falls back to `$fillable` + timestamps. Ensure `$fillable` is defined or run generation with access to the schema if you want full model property coverage.
- **`#[AsyncApiChannel]` scan scope**: Explicit `#[AsyncApiChannel]` attributes are discovered inside the directories configured in `scan.events` and `scan.observers`. If you place annotated classes elsewhere (such as `app/Listeners`), add that directory to `scan.events`.

---

## Development & Quality Checks

Run the project checks locally with Composer:

```bash
# Run code style, static analysis, and tests together
composer check

# Individual checks
composer test
composer phpstan
composer phpcs
```

For contributors and AI agents working on this repository, see [docs/INDEX.md](docs/INDEX.md).
Source repository and issue tracker: <https://github.com/turkeryildirim/laravel-api-specs>.

---

## License

The MIT License (MIT). Please see [LICENSE.md](LICENSE.md) for more information.
