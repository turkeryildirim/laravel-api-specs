# Live Architecture & Data Flow

## ServiceProvider & Configuration Merging

[`LaravelApiSpecsServiceProvider`](../src/LaravelApiSpecsServiceProvider.php) wires the package into Laravel:

- **`register()`**: Skips config loading if `$this->app` implements `CachesConfiguration` and `$this->app->configurationIsCached()` is `true`. Otherwise calls `mergeRecursive()` to merge [`config/api-spec.php`](../config/api-spec.php) into the `'api-spec'` config key.
- **`arrayMergeRecursive()`**: Recursively merges associative arrays while replacing list arrays (`array_is_list($value)`) wholesale. Nested associative maps (such as `openapi.info`, `scan`, and `middleware_map`) preserve package defaults for omitted keys, whereas list keys (such as `route_blocklist` or `openapi.servers`) are completely replaced by user overrides.
- **`boot()`**:
  - When `$this->app->runningInConsole()` is `true`, registers `GenerateCommand`, `GenerateOpenApiCommand`, `GenerateAsyncApiCommand`, and `GeneratePostmanCommand`.
  - Publishes [`config/api-spec.php`](../config/api-spec.php) to `config_path('api-spec.php')` under the `'api-spec-config'` tag.
  - Registers a `'Laravel API Specs'` entry in `AboutCommand` displaying `OpenAPI Version`, `AsyncAPI Version`, and `Auto Discovery` (`ENABLED` or `DISABLED`).

---

## Discovery Pipeline

### `DiscoveryEngine` Orchestration & DI Seams

[`DiscoveryEngine`](../src/Discovery/DiscoveryEngine.php) is the central coordinator for both OpenAPI and AsyncAPI discovery. Its constructor requires `Illuminate\Contracts\Routing\Registrar $router` and accepts optional overrides for:

- `?bool $autoDiscoveryEnabled` (defaults to `config('api-spec.auto_discovery', true)` when config is bound)
- `?array $scanConfig` (defaults to `config('api-spec.scan', [])` when config is bound)
- `?DiscoveryReport $report`
- `?RouteDiscovery $routeDiscovery`
- `?FormRequestDiscovery $formRequestDiscovery`
- `?ModelDiscovery $modelDiscovery`
- `?MiddlewareDiscovery $middlewareDiscovery`
- `?EventDiscovery $eventDiscovery`
- `?ResourceParser $resourceParser`
- `?ClassFileScanner $scanner`

When optional collaborators are omitted, `DiscoveryEngine` instantiates defaults sharing the same `DiscoveryReport` and `ClassFileScanner`.

#### OpenAPI Discovery Flow (`discoverOpenApi()`)

1. **Route Collection**: Calls `RouteDiscovery::discover()` to obtain normalized route descriptors.
2. **Schema Definition Collection (`collectSchemaDefinitions()`)**: Before path building, scans `scan.schemas` (defaults to `app/`; `[]` disables) via `SchemaRegistry::collectDirectories()` and `ResponseTemplateRegistry::collectDirectories()`, and always collects `#[DefineSchema]`/`#[SchemaField]` and class-level `#[ApiResponse]` templates from controller classes and methods of discovered routes.
3. **Path & Operation Construction (`buildPaths()`)**:
   - Iterates each route and its HTTP methods.
   - Disambiguates `operationId` via `resolveOperationId()`: appends `.strtolower($method)` when a route has multiple HTTP methods, and appends `.2`, `.3`, etc. on collisions. Empty or `null` `operation_id` values omit `operationId`.
   - Builds each operation (`buildOperation()`):
     - Attaches `tags`, `summary`, `description`, and `deprecated` when non-empty.
     - Merges route path parameters (described via `#[PathParameter]` or PHPDoc `@param`) with `#[QueryParameter]` and `#[HeaderParameter]` attributes. Invalid,
       reserved, and duplicate request header names produce warnings.
     - Uses `#[RequestBody]` content when present, including in explicit mode. Invalid explicit content is reported and omits the body. Otherwise, for `POST`, `PUT`, and `PATCH` when `autoDiscoveryEnabled` is `true`, resolves `requestBody` via `FormRequestDiscovery::discover()` or records a warning when no `FormRequest` is present.
     - Builds `responses` via `buildResponses()`.
     - Uses explicit `#[Operation(security: ...)]` when present. Otherwise discovers operation `security` via `MiddlewareDiscovery::discoverSecurity()` when `autoDiscoveryEnabled` is `true` and inherits root security when no operation security is set. Explicit `security: []` is retained.
     - Strips `null` and `[]` top-level keys from the operation array before attaching security.
4. **Response Resolution (`buildResponses()`)**:
   - Explicit `#[Response]` attributes are resolved by `getExplicitResponses()`, and `#[ApiResponse]` attributes by `getApiResponses()`; for the same status, explicit `#[Response]` wins (`array_replace($apiResponses, $explicitResponses)`). Within each `#[Response]`, precedence is: `schemaOverride` -> `resource` (parsed via `parseResourceReturnType()`) -> `schema` (resolved through `SchemaRegistry::reference()`, falling back to a literal `#/components/schemas/<name>`).
   - `#[ApiResponse]` attributes require `ref` on methods (otherwise a warning is reported and the attribute is skipped) and are handed to `ResponseTemplateRegistry::resolve()`: the referenced template's variadic fields are merged with the method's fields (`description` inherited unless explicitly passed), and each field value is converted into a property schema (`null` -> nullable/example null, type keywords, `'any'` -> `{}`, scalars with example, class/definition names -> `$ref`, `[Class]` -> array items, `['merge' => [...]]` -> merged properties). All method-level responses resolve under status `200`.
   - Macro call analysis uses `activeMacros()`: configured `response_macros` entries win, while `#[ApiResponse]` templates whose name matches a macro supply missing macro configs (`envelope`, status, `data_property`). Eloquent model queries in the data argument (`User::findOrFail(...)`, `User::all()`, `User::where(...)->get()`) produce model `$ref` / array-of-model schemas via `SchemaRegistry::reference()`.
   - Then, when `api-spec.response_macros` is non-empty and `autoDiscoveryEnabled` is `true`, `ResponseMacroParser` reads `response()->macro(...)` / `Response::macro(...)` calls in the method's `return` statements (`buildMacroResponses()`). A call with status below 400 replaces the default response; calls with status 400 or higher are added to it. Same-status schemas are deduplicated and combined with `oneOf`. Resource classes found there are registered by `buildComponents()`.
   - Otherwise uses `crud_semantics.success_status`: status `204` returns `'No content'`.
   - If `return_type` is a `ResourceCollection` subclass, wraps `parseResourceReturnType()` (or `new stdClass()`) in `{ type: 'object', properties: { data: { type: 'array', items: ... } } }`.
   - If `return_type` is a `JsonResource` subclass, uses `parseResourceReturnType()` (or `new stdClass()`).
   - Otherwise sets description `'Success'` and logs a `'response'` warning when `autoDiscoveryEnabled` is `true`.
   - `parseResourceReturnType()` calls `ResourceParser::parse()` and falls back to reflecting a non-empty static `$wrap` property on the resource class (`{ type: 'object', properties: { $wrap: stdClass } }`).
   - Finally, when `api-spec.shared_responses` is non-empty and the method has no `#[Response]` attributes, `addSharedResponses()` appends configured responses whose `when` conditions (`middleware` fnmatch, `request_body`, `methods`) match, skipping statuses the operation already has.
   - Macro data descriptors become schemas in `buildDataSchema()`: method chains on the data argument are unwrapped by `ResponseMacroParser`, and `ResourceCollection` subclasses go through `buildCollectionSchema()` (`ResourceParser::collectedClass()` resolves `$collects` or the naming convention). Named macro arguments are mapped via `data_parameter` / `status_parameter`, defaulting to the parameter names of the registered macro closure (`macroParameterNames()`).
5. **Components Construction (`buildComponents()`)**:
   - When `autoDiscoveryEnabled` is `true`:
     - Scans `scan.models` (defaults to `[app_path('Models')]`) via `ModelDiscovery::discoverAll()`.
     - Scans `scan.resources` (defaults to `[]`) via `ClassFileScanner` and `addResourceSchema()`.
     - Collects `scan.schemas` definitions and response templates through `SchemaRegistry` and `ResponseTemplateRegistry` (already collected before paths; guarded against duplicate collection).
   - Across all routes (even when `autoDiscoveryEnabled` is `false`), collects controller class/method definitions and calls `addResourceSchema()` for `return_type`, macro resource classes and every `#[Response(resource: ...)]` class. Model schemas referenced by macro calls or `#[ApiResponse]` fields are registered lazily in `SchemaRegistry` during path building.
   - `addResourceSchema()` skips `ResourceCollection` subclasses (inlined per endpoint), deduplicates by `$reflection->getShortName()`, and registers parsed schemas under `components.schemas`.
   - `SchemaRegistry::loadBase()` receives the discovered model/resource schemas and class aliases, then `resolveAll()` resolves every `DefineSchema` definition (merge/omit/pick/override, `allOf`, model/resource/form-request references) and the final registry schemas become `components.schemas`.
   - Attaches `MiddlewareDiscovery::getSecuritySchemes()` under `components.securitySchemes` when non-empty.
   - Merges configured `openapi.components.schemas` and `securitySchemes` into the same discovery result used by
     OpenAPI and Postman. Explicit definitions win collisions with a warning. Invalid component names and
     unresolved local component references are reported. Valid recursive references remain in the schema.

#### AsyncAPI Discovery Flow (`discoverAsyncApi()`)

1. Normalizes `scan.events` (defaulting to `[app_path('Events')]`) and `scan.observers` (defaulting to `[app_path('Observers')]`).
2. Calls `EventDiscovery::discover(array_merge($eventsDirs, $observersDirs), $this->autoDiscoveryEnabled)`.
3. Builds `operations` from discovered channels and their `messages`: generates operation keys (`on<Channel>` for single-message channels or `on<Channel><Message>` for multi-message channels, disambiguated with numeric suffixes), linking `$ref` pointers to `#/channels/<channelId>` and `#/channels/<channelId>/messages/<messageId>`.

---

### Individual Discovery Components

- **[`ClassFileScanner`](../src/Discovery/ClassFileScanner.php)**:
  - `phpFiles(string $directory)`: Recursively traverses `$directory` for `.php` files and returns sorted pathnames (`[]` if `$directory` does not exist).
  - `classFromFile(string $filePath)`: Tokenizes file contents with `PhpToken::tokenize()` (stripping ignorable tokens), tracks `T_NAMESPACE`, locates the first non-ignored `T_CLASS` declaration (skipping `::class`, `->class`, `?->class`, `new class`, and `new readonly class`), builds the FQCN, and returns it only if `class_exists($fqcn)` is `true`.

- **[`RouteDiscovery`](../src/Discovery/RouteDiscovery.php)**:
  - Iterates `$router->getRoutes()->getRoutes()`, skipping fallback routes and routes matching `api-spec.route_blocklist` via `Str::is()` (recording a `'routes'` warning on blocklist matches).
  - Resolves `Controller@method` strings or invokable controller classes implementing `__invoke` (logging a warning and skipping closures or invalid actions).
  - Excludes routes whose controller class or method carries `#[ExcludeRoute]`.
  - When `auto_discovery` is `false`, skips routes lacking explicit metadata (`getDocComment()`, `#[Operation]`, `#[PathParameter]`, `#[QueryParameter]`, `#[HeaderParameter]`, `#[RequestBody]`, `#[Response]`, or `#[ApiResponse]`).
  - Strips `HEAD` from route HTTP methods; maps CRUD semantics (`index` -> `200` collection, `store` -> `201`, `destroy` -> `204`, default -> `200`).
  - Extracts path parameters with PHP parameter type mapping (`int` -> `integer`, `float` -> `number`, `bool` -> `boolean`, default `string`) and `route->wheres` regex patterns.
  - Detects `FormRequest` parameter classes, `JsonResource`/`ResourceCollection` return types (including `ReflectionUnionType`), gathered middleware, PHPDoc summary/description/`@deprecated`, and `#[Operation]` overrides.

- **[`FormRequestDiscovery`](../src/Discovery/FormRequestDiscovery.php)**:
  - Memoizes discovered schemas in `$discovered` per class name.
  - Verifies `rules()` exists (logging a `'form_request'` warning if absent), resolves the `FormRequest` via container (`$this->app ?? app()`) falling back to `newInstanceWithoutConstructor()` on `ValidationException` or `Throwable`, and invokes `rules()`.
  - Normalizes pipe-delimited string rules, array rules, and rule objects (`Collection<int, string|object>`), preserving `Illuminate\Validation\Rules\In` and `Illuminate\Validation\Rules\Enum` instances alongside rule strings.
  - Splits field keys on `.` (`splitFieldSegments()`) into a nested rule tree (`insertRuleNode()`), building recursive schemas (`buildObjectSchema()` / `buildNodeSchema()`):
    - Named child segments produce nested `'object'` schemas with `properties` and per-object `required` lists (ignoring top-level `'*'` keys).
    - Wildcard `'*'` child segments produce `'array'` schemas whose `items` schema is built recursively from the `'*'` subtree, with parent-level constraints applied to the array schema.
  - Processes leaf fields sequentially:
    1. `resolveBaseType()`: Maps `Rule::enum(...)` via `extractEnumData()` (`'integer'` for `int`-backed `BackedEnum`, `'string'` for string-backed `BackedEnum` or `UnitEnum`), and string rules `string`, `integer`, `numeric`, `boolean`, `array` (`items: new stdClass()`), `file`/`image` (`binary`), `date`, `email`, `url` (`uri`), `uuid`, `ip` (`ipv4`), `json` (`object`), `digits:`. Defaults to `'string'`.
    2. `applyConstraints()`: Maps `Rule::in(...)` (`extractInValues()` extracting scalar values, `BackedEnum::$value`, or `UnitEnum::$name`) and `Rule::enum(...)` (`extractEnumData()` reflecting `type`, `only`, and `except` filters on `$enumClass::cases()`) to `enum`; applies string rules `min:`, `max:`, `between:` (to `minLength`/`maxLength`, `minItems`/`maxItems`, or `minimum`/`maximum`), `in:`, `regex:` (`pattern`), `confirmed` (`x-confirmed: true`), and `digits:N` (`pattern: ^\d{N}$`). Marks fields `required` when `'required'` is present without `'sometimes'`.
    3. Applies `nullable` to scalar, object, and array schemas, including enum values. An unconditional or `sometimes`-guarded `required` rule rejects null even when `nullable` is also present.
    4. `parseRegexPattern()` validates PCRE syntax, removes delimiters, and reports invalid patterns, modifiers,
       and detected PCRE-specific constructs. Detection is conservative and does not prove full compatibility
       with every OpenAPI consumer's regular-expression engine. Use array rules for patterns containing `|`.
    5. `size` supplies equal type-specific bounds, with `x-laravel-size-kb` for file uploads. Sibling
       `required_if` rules add `if`/`then` schemas on the containing object, including wildcard array items.
       Cross-object conditions, conditions on wildcard values, and `Rule::requiredIf` objects produce warnings.
       Numeric-string comparison uses explicit candidate values and cannot reproduce every loose comparison.

- **[`SchemaRegistry`](../src/Discovery/SchemaRegistry.php)**:
  - Collects `#[DefineSchema]` / `#[SchemaField]` attributes from scanned directories (`collectDirectories()`), controller classes (`collectClass()`, including property-level fields) and methods (`collectMethod()`, grouping fields with the preceding `DefineSchema`).
  - Registers model/resource/form-request schemas on demand (`resolveReference()` / `discoverClassSchema()`) and exposes `reference()` for `$ref` generation. Models use `ModelDiscovery`, resources use `ResourceParser`, form requests use `FormRequestDiscovery`.
  - Resolves definitions: merges source `properties`/`required` lists (unless `allOf` is set, in which case `$ref`s plus an inline local object are emitted), applies `omit`/`pick`, overrides with local fields, infers property types/nullability, and applies field constraints/examples. Warnings cover duplicate definitions, circular definitions, unresolved sources/references, and ambiguous property-level fields.
  - `loadBase()` seeds already-discovered model/resource schemas and their class aliases without self-collisions; component name collisions across sources warn and keep the first schema.

- **[`ResponseTemplateRegistry`](../src/Discovery/ResponseTemplateRegistry.php)**:
  - Collects class-level `#[ApiResponse]` templates from scanned directories and controller classes; rejects missing/duplicate template names with warnings.
  - Resolves template inheritance via `ref` with cycle detection and merges variadic field arrays (`array_replace`), inheriting `description` when not explicitly passed on the method attribute.
  - Converts field values to OpenAPI property schemas (scalars, null, type keywords, `'any'`, class/definition refs, array items, and `merge` sources via `SchemaRegistry`).
  - Exposes templates as fallback macro configs (`macroConfigs()`) so response macro calls are inferred without method attributes when no `response_macros` entry exists.

- **[`ModelDiscovery`](../src/Discovery/ModelDiscovery.php)**:
  - Memoizes discovered schemas in `$discovered` per class name; skips non-`Model` and abstract classes; instantiates via `newInstanceWithoutConstructor()`.
  - Reads table columns via `Schema::getColumnListing($model->getTable())` inside `rescue()`, falling back to `inferColumnsFromFillable()` (`$fillable`, prepended `'id'`, and `'created_at'`/`'updated_at'` if `usesTimestamps()`).
  - Excludes `$hidden` columns and enforces `$visible` allowlists when non-empty.
  - Maps column types with `ModelAttributeTypes` (shared with `@mixin` inference): model `$casts` and `@property` tags first, then column-name heuristics (`_id`/`id`, `created_at`/`updated_at`/`deleted_at`/`_at`, `_date`/`date_`/`date`, `is_`/`has_`, `price`/`amount`/`total`, `count`/`_count`, `email`, `uuid`). Without a database connection, declared casts and `@property` attributes stand in for the column list.

- **[`MiddlewareDiscovery`](../src/Discovery/MiddlewareDiscovery.php)**:
  - Reads `middleware_map` (constructor-injected or `config('api-spec.middleware_map', [])`).
  - Matches exact middleware names first, then parameterized prefixes before `:` (e.g., `auth:sanctum` matches `auth:api-token`).
  - Derives OpenAPI scheme names (`auth:X` -> `X`, `auth.basic` -> `basic`, otherwise dots/underscores replaced with hyphens).
  - For definitions with `type === 'oauth2'`, `buildScheme()` reads an optional non-empty string `tokenUrl` from the definition (falling back to `url('/oauth/token')`), strips `tokenUrl` from the top-level scheme object, and populates `flows.clientCredentials` (`tokenUrl`, `scopes: new stdClass()`).

- **[`EventDiscovery`](../src/Discovery/EventDiscovery.php)**:
  - Combines auto-discovery (when enabled) with explicit `#[AsyncApiChannel]` attribute discovery across the scanned directories; explicit channels merge into and override matching auto-discovered channels (`mergeChannel()`).
  - Auto-discovery classifies:
    - **Events**: Classes implementing `ShouldBroadcast`, classes in directories containing `'event'` (unless observer), or `*Event` classes. Inspects constructor parameter types (`int`, `float`, `bool`, `array`, default `string`) for payload properties; broadcast events get `broadcast.<channelId>` addresses.
    - **Observers**: `*Observer` classes with Eloquent lifecycle methods (`created`, `updated`, `deleted`, `restored`, `forceDeleted`) or classes in `'observer'` directories with those methods. Resolves target model class from discovered classes, method first-parameter type-hints, or `App\Models\<Model>`, emitting `<tableName>.<event>` channels referencing `#/components/schemas/<Model>`.
  - Explicit `#[AsyncApiChannel]` attributes on classes or methods sanitize addresses to camelCase channel IDs, validate actions (`'send'` or `'receive'`, warning and defaulting invalid values to `'send'`), and build message payloads from `messageSchema` or an empty object schema.

---

## AST Parsing (`ResponseMacroParser`)

[`ResponseMacroParser`](../src/AST/ResponseMacroParser.php) parses the controller file, resolves names with `NameResolver`, and for each configured macro call in a `return` (including ternary branches) unwraps method chains on the result, follows `$this->`/`self::`/`static::` helper calls into the controller's own methods (depth limit 5, visited set against cycles), and returns the macro name, the literal status (fixed or from the status argument) and a data descriptor (`none`, `unknown`, `scalar`, `resource`, `collection`, `model`, `list`, `object`). Eloquent model static queries (`findOrFail`, `first`, `create`, `all`, `get`, `paginate`, ...) on the data argument produce a `model` descriptor with a collection flag. `DiscoveryEngine` turns descriptors into schemas.

## AST Parsing (`PhpDocShapeParser`)

[`PhpDocShapeParser`](../src/AST/PhpDocShapeParser.php) reads the `@return array{...}` tag of `toArray()`, `@property` tags and `@mixin` tags with `phpstan/phpdoc-parser` and maps the type nodes to JSON Schema: primitives and refined string/int types (`non-empty-string`, `positive-int`, `int<min, max>`, ...), literal types and literal unions (`'a'|'b'`, `1|2`), literal arrays/shapes and list shapes, `list`/`array`/`iterable`/`Traversable`/collection generics, `non-empty-*` constraints (`minLength`/`minItems`/`minProperties`), enums (backed values or unit case names), class constants and enum cases, `DateTimeInterface` implementations (`date-time`), `JsonResource` references (`self`/`static` resolve to the current resource), and `ResourceCollection` as an unspecified object. `ResourceParser` resolves docblock class names through the file's namespace and `use` imports (plain and grouped) and merges the shape into the parsed schema (shape wins per key, an entry that repeats the inferred `type` keeps inferred keywords such as a `format`, non-optional keys become `required`). [`ModelAttributeTypes`](../src/AST/ModelAttributeTypes.php) resolves an Eloquent model's attribute schemas from `$casts` (including `encrypted:<cast>`, enums and cast classes) and `@property` tags; `ResourceParser` uses it for `@mixin <Model>` resources and `ModelDiscovery` uses it for model schemas.

## AST Parsing (`ResourceParser`)

[`ResourceParser`](../src/AST/ResourceParser.php) uses `nikic/php-parser` (`ParserFactory::createForNewestSupportedVersion()`) to inspect the `toArray()` method of a `JsonResource` without executing it:

- Reflects the class, locates its source file, parses the AST, and runs `PhpParser\NodeVisitor\NameResolver` before the class visitor so `use` imports and aliased class names resolve to their underlying class names before `getLast()` extracts schema names.
- Visits only the `Class_` matching `$reflection->getShortName()` and its `toArray` method.
- Extracts return schemas from direct `return [...]` array expressions or `return array_merge([...], ...)` literal array arguments.
- Infers OpenAPI property schemas from expressions:
  - `$this->whenLoaded(...)` / `$this->when(...)`: uses key-name heuristics when the value argument is omitted, infers the value expression otherwise, and marks nullable when the default argument is `null`.
  - `$this->whenCounted(...)` / `$this->count(...)`: `integer`.
  - `Resource::collection(...)`, `->collection()`, `Resource::make(...)`, `Resource::resolve(...)`, `new Resource(...)`: `$ref` to `#/components/schemas/<Class>` (or `array` of `$ref` for collections, falling back to `type: 'object'` when non-static).
  - Ternary (`?:`), null-coalesce (`?? null`), and `null` constants: wraps inferred types with `nullable` (`['<type>', 'null']` or `anyOf` with `['type' => 'null']` for `$ref`).
  - Resource class `@property` tags, typed properties and `@mixin <Model>` attributes (casts win over tags): types `$this->attr`, `$this->resource->attr` and shape keys missing from the code before key-name heuristics.
  - Scalar literals (`String_`, `InterpolatedString`, `Int_`, `Float_`, `true`/`false`), `(int)`/`(string)`/`(bool)`/`(float)`/`(array)`/`(object)` casts, unary `-`/`+`/`!`, binary operators (arithmetic, concatenation, bitwise, shifts, comparisons, logical), class constants and enum cases, DateTime/Carbon constructors and `now()`/`today()`/`tomorrow()`/`yesterday()` (`date-time`), and Carbon/Collection method tables (`count`, `sum`, `avg`/`average`, `isEmpty`, `keys`, `values`, `pluck`, `all`, `filter`, `map`, `flatten`, `toJson`, `format`, `toIso8601String`, `toDateString`, `getTimestamp`, `diffForHumans`).
  - Array literals: string-keyed arrays become objects with property schemas, homogeneous lists get item schemas (untyped/mixed items and empty arrays leave `stdClass` items); fallback key-name heuristics (`_id`/`id`, `_count`/`count_`/`count`, `_at`/`date`, `is_`/`has_`, `price`/`amount`/`total`, default unspecified schema).

---

## Schema Builders & Formatters

### Schema Builders

- **[`OpenApiSpec`](../src/Schema/OpenApi/OpenApiSpec.php)**: Combines `config('api-spec.openapi')`, `app.name`, `app.url`, and `DiscoveryEngine::discoverOpenApi()`. Resolves `null` server URLs to `app.url`, uses `new stdClass()` when `paths` is empty, and includes `components`, `tags`, and `security` only when non-empty.
- **[`AsyncApiSpec`](../src/Schema/AsyncApi/AsyncApiSpec.php)**: Combines `config('api-spec.asyncapi')`, `app.name`, and `DiscoveryEngine::discoverAsyncApi()`, emitting `asyncapi`, `info`, and optional `id`, `defaultContentType`, `servers`, `channels`, and `operations`.
- **[`PostmanCollection`](../src/Schema/Postman/PostmanCollection.php)**: Consumes `DiscoveryEngine::discoverOpenApi()`, groups requests into folders by first operation tag (`'default'` fallback), converts `{param}` / `{param?}` segments to `:param` variables, maps query parameters, maps operation `security` requirements against `components.securitySchemes` into `request['auth']` (`http` `bearer` -> `bearer` with `{{bearer_token}}`, `http` `basic` -> `basic` with `{{username}}`/`{{password}}`, `apiKey` -> `apikey` with `key`/`{{api_key}}`/`in`, `oauth2` -> `bearer` with `{{oauth_token}}`), generates JSON request body examples with local schema references (`generateExample()`), and resolves the `base_url` collection variable from `app.url`.

### Formatters & Contract

- **[`SpecFormatterInterface`](../src/Contracts/SpecFormatterInterface.php)**: Defines `format(array $spec): string`, `getContentType(): string`, and `getFileExtension(): string`.
- **[`JsonFormatter`](../src/Formatters/JsonFormatter.php)**: Encodes with `JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR` (`.json`, `application/json`).
- **[`YamlFormatter`](../src/Formatters/YamlFormatter.php)**: Dumps via `Symfony\Component\Yaml\Yaml::dump()` with `Yaml::DUMP_OBJECT_AS_MAP`, `Yaml::DUMP_EMPTY_ARRAY_AS_SEQUENCE`, and `Yaml::DUMP_NUMERIC_KEY_AS_STRING`. Numeric map keys are quoted while sequences remain sequences (`.yaml`, `application/x-yaml`).

---

## `DiscoveryReport`, Attributes & Console Commands

### `DiscoveryReport`

[`DiscoveryReport`](../src/Report/DiscoveryReport.php) accumulates `'success'`, `'warning'`, and `'error'` entries (`category`, `message`), exposes filtered list getters (`getSuccesses()`, `getWarnings()`, `getErrors()`), checks issues via `hasIssues()`, and formats console output via `render()`.

### Attributes (`src/Attributes/`)

- [`Operation`](../src/Attributes/Operation.php) (`TARGET_METHOD`): Overrides `id`, `tags`, `deprecated`, and operation security requirements.
- [`PathParameter`](../src/Attributes/PathParameter.php) (`TARGET_METHOD | IS_REPEATABLE`): Describes a URI placeholder; `schemaOverrides()` returns the explicitly set schema keywords merged over the inferred schema.
- [`QueryParameter`](../src/Attributes/QueryParameter.php) (`TARGET_METHOD | IS_REPEATABLE`): Declares OpenAPI query parameters and builds parameter/schema arrays via `toParameter()` and `toSchema()`.
- [`HeaderParameter`](../src/Attributes/HeaderParameter.php) (`TARGET_METHOD | IS_REPEATABLE`): Declares OpenAPI request headers using the query parameter schema fields. Postman serializes header examples in simple style.
- [`RequestBody`](../src/Attributes/RequestBody.php) (`TARGET_METHOD | IS_REPEATABLE`): Declares media types and schemas for an explicit request body, including composed schemas and schema references.
- [`Response`](../src/Attributes/Response.php) (`TARGET_METHOD | IS_REPEATABLE`): Declares explicit status responses with `description`, `resource`, `schema`, `schemaOverride`, and status-specific `headers`.
- [`DefineSchema`](../src/Attributes/DefineSchema.php) (`TARGET_CLASS | TARGET_METHOD | IS_REPEATABLE`): Declares reusable component schemas with `name`, `description`, `merge`, `omit`, `pick`, and `allOf`.
- [`SchemaField`](../src/Attributes/SchemaField.php) (`TARGET_CLASS | TARGET_METHOD | TARGET_PROPERTY | IS_REPEATABLE`): Declares schema fields with optional type/format/description/required/nullable/example, references (`ref`, `items`), enums, and validation constraints.
- [`ApiResponse`](../src/Attributes/ApiResponse.php) (`TARGET_CLASS | TARGET_METHOD | IS_REPEATABLE`): Declares named response templates on classes and wrapper responses on methods (`ref` required), with `description` and variadic named body fields.
- [`ExcludeRoute`](../src/Attributes/ExcludeRoute.php) (`TARGET_METHOD | TARGET_CLASS`): Excludes a controller class or action method from discovery.
- [`AsyncApiChannel`](../src/Attributes/AsyncApiChannel.php) (`TARGET_CLASS | TARGET_METHOD | IS_REPEATABLE`): Declares an explicit AsyncAPI channel (`address`, `action`, `description`, `messageSchema`).

### Console Commands (`src/Console/`)

- [`GenerateCommand`](../src/Console/GenerateCommand.php) (`spec:generate --format=json --output= --type=openapi`)
- [`GenerateOpenApiCommand`](../src/Console/GenerateOpenApiCommand.php) (`spec:openapi --format=json --output=`)
- [`GenerateAsyncApiCommand`](../src/Console/GenerateAsyncApiCommand.php) (`spec:asyncapi --format=json --output=`)
- [`GeneratePostmanCommand`](../src/Console/GeneratePostmanCommand.php) (`spec:postman --output=`, JSON only)

Each command resolves `DiscoveryEngine` via method injection, creates missing parent directories when `--output` is supplied, and renders `DiscoveryReport` when `hasIssues()` is `true` (to stderr via `ConsoleOutputInterface::getErrorOutput()` when outputting spec content to stdout, or to standard output when `--output` is specified).

---

## Known Architectural Boundaries & Limitations

- **`ResourceParser` AST Scope**: Only `toArray()` methods returning a literal array or `array_merge(...)` of literal arrays yield property schemas; dynamic variables, loops, or parent calls return `null` (falling back to `$wrap` or `stdClass`). Class matching inside a file uses `$reflection->getShortName()`.
- **`ClassFileScanner` Constraints**: Requires classes to be autoloadable (`class_exists()`) and extracts only the first non-ignored `T_CLASS` declaration in a file (not interfaces, traits, or enums).
- **Closure Routes**: `RouteDiscovery` skips closure routes and non-class actions, emitting a warning.
- **`FormRequestDiscovery` Instantiation**: Invokes `rules()` via container resolution or `newInstanceWithoutConstructor()`; `rules()` implementations depending on uninitialized state or live request inputs may throw and fall back to a warning.
- **`ModelDiscovery` Scope**: Reads database schema columns (with `$fillable` + `id` + timestamps fallback) and casts; it does not traverse Eloquent relationship methods.
- **Component Schema Keying**: `DiscoveryEngine` keys discovered schemas by class short name. Name collisions produce a warning and the first discovered definition is retained. `ResourceCollection` subclasses are always inlined per endpoint.
- **`PostmanCollection` Body Examples**: Local schema references are resolved recursively. Cyclic optional properties are omitted, nullable references can become null, and required cycles that cannot produce a finite example cause a warning and omit the body example.
