<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Unit\Schema\Postman;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use stdClass;
use Turker\LaravelApiSpecs\Discovery\DiscoveryEngine;
use Turker\LaravelApiSpecs\Schema\Postman\PostmanCollection;
use Turker\LaravelApiSpecs\Tests\TestCase;

#[CoversClass(PostmanCollection::class)]
final class PostmanCollectionTest extends TestCase
{
    #[Test]
    public function itSelectsCompleteSecurityAlternativesAndAddsQueryKeys(): void
    {
        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('discoverOpenApi')->willReturn([
            'paths' => ['/items' => ['get' => [
                'security' => [['bearer' => [], 'missing' => []], ['bearer' => [], 'queryKey' => []]],
            ]]],
            'components' => ['securitySchemes' => [
                'bearer' => ['type' => 'http', 'scheme' => 'bearer'],
                'queryKey' => ['type' => 'apiKey', 'in' => 'query', 'name' => 'key'],
            ]],
        ]);

        $collection = (new PostmanCollection($engine))->build();
        $request = $collection['item'][0]['item'][0]['request'];
        $this->assertSame('bearer', $request['auth']['type']);
        $this->assertSame([['key' => 'key', 'value' => '{{api_key_queryKey}}']], $request['url']['query']);
    }

    #[Test]
    public function itReportsUnsupportedCombinedSecurityWithoutPartialAuth(): void
    {
        $report = new \Turker\LaravelApiSpecs\Report\DiscoveryReport();
        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('getReport')->willReturn($report);
        $engine->method('discoverOpenApi')->willReturn([
            'paths' => ['/items' => ['get' => ['security' => [['bearer' => [], 'basic' => []]]]]],
            'components' => ['securitySchemes' => [
                'bearer' => ['type' => 'http', 'scheme' => 'bearer'],
                'basic' => ['type' => 'http', 'scheme' => 'basic'],
            ]],
        ]);

        $collection = (new PostmanCollection($engine))->build();
        $this->assertArrayNotHasKey('auth', $collection['item'][0]['item'][0]['request']);
        $this->assertCount(1, $report->getWarnings());
    }

    #[Test]
    public function itRejectsPrimaryApiKeyThatConflictsWithARequestHeader(): void
    {
        $report = new \Turker\LaravelApiSpecs\Report\DiscoveryReport();
        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('getReport')->willReturn($report);
        $engine->method('discoverOpenApi')->willReturn([
            'paths' => ['/items' => ['get' => [
                'security' => [['apiKey' => []]],
                'parameters' => [['in' => 'header', 'name' => 'X-Key', 'required' => true]],
            ]]],
            'components' => ['securitySchemes' => [
                'apiKey' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'x-key'],
            ]],
        ]);

        $collection = (new PostmanCollection($engine))->build();
        $this->assertArrayNotHasKey('auth', $collection['item'][0]['item'][0]['request']);
        $this->assertCount(1, $report->getWarnings());
    }

    #[Test]
    public function itAllowsQueryAndAuthorizationApiKeysInEitherOrder(): void
    {
        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('discoverOpenApi')->willReturn([
            'paths' => [
                '/first' => ['get' => ['security' => [['token' => [], 'tenant' => []]]]],
                '/second' => ['get' => ['security' => [['tenant' => [], 'token' => []]]]],
            ],
            'components' => ['securitySchemes' => [
                'token' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'Authorization'],
                'tenant' => ['type' => 'apiKey', 'in' => 'query', 'name' => 'tenant'],
            ]],
        ]);

        $collection = (new PostmanCollection($engine))->build();
        $items = $collection['item'][0]['item'];
        $this->assertSame('apikey', $items[0]['request']['auth']['type']);
        $this->assertSame('tenant', $items[0]['request']['url']['query'][0]['key']);
        $this->assertSame('apikey', $items[1]['request']['auth']['type']);
        $this->assertSame('Authorization', $items[1]['request']['header'][2]['key']);
    }

    #[Test]
    public function itFormatsRequestHeaderExamples(): void
    {
        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('discoverOpenApi')->willReturn([
            'paths' => ['/items' => ['get' => ['parameters' => [
                ['in' => 'header', 'name' => 'X-Flag', 'required' => true, 'schema' => ['example' => false]],
                ['in' => 'header', 'name' => 'X-Values', 'schema' => ['example' => ['red', 'blue']]],
                ['in' => 'header', 'name' => 'X-Object', 'schema' => ['example' => ['a' => 1, 'b' => true]]],
                ['in' => 'header', 'name' => 'Authorization', 'schema' => ['example' => 'ignored']],
            ]]]],
            'components' => [],
        ]);

        $collection = (new PostmanCollection($engine))->build();
        $headers = $collection['item'][0]['item'][0]['request']['header'];
        $this->assertCount(5, $headers);
        $this->assertSame('false', $headers[2]['value']);
        $this->assertFalse($headers[2]['disabled']);
        $this->assertSame('red,blue', $headers[3]['value']);
        $this->assertTrue($headers[3]['disabled']);
        $this->assertSame('a,1,b,true', $headers[4]['value']);
    }

    #[Test]
    public function itBuildsPostmanV21CollectionWithAppNameAndBaseUrl(): void
    {
        config([
            'app.name' => 'Shop',
            'app.url' => 'https://shop.example.com',
        ]);

        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('discoverOpenApi')->willReturn([
            'paths' => [],
            'components' => [],
        ]);

        $collection = (new PostmanCollection($engine))->build();

        $this->assertSame(
            [
                'name' => 'Shop API',
                'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
            ],
            $collection['info'],
        );
        $this->assertSame([], $collection['item']);
        $this->assertSame(
            [['key' => 'base_url', 'value' => 'https://shop.example.com']],
            $collection['variable'],
        );
    }

    #[Test]
    public function itPreservesCustomInfoNameAndSchemaAndFallsBackForMissingName(): void
    {
        config([
            'app.url' => '',
            'api-spec.postman' => [
                'info' => [
                    'name' => 'Custom Postman Suite',
                    'schema' => 'https://example.com/custom-schema.json',
                ],
                'variable' => [
                    ['key' => 'base_url', 'value' => null],
                    'invalid-var',
                ],
            ],
        ]);

        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('discoverOpenApi')->willReturn([
            'paths' => [],
            'components' => [],
        ]);

        $collection = (new PostmanCollection($engine))->build();

        $this->assertSame('Custom Postman Suite', $collection['info']['name']);
        $this->assertSame('https://example.com/custom-schema.json', $collection['info']['schema']);
        $this->assertSame([['key' => 'base_url', 'value' => 'http://localhost']], $collection['variable']);
    }

    #[Test]
    public function itFallsBackWhenPostmanConfigAndNameAreMissing(): void
    {
        config([
            'app.url' => 'https://fallback.example.com',
            'api-spec.postman' => [
                'info' => ['name' => null, 'schema' => ''],
                'variable' => null,
            ],
        ]);

        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('discoverOpenApi')->willReturn([
            'paths' => [],
            'components' => [],
        ]);

        $collection = (new PostmanCollection($engine))->build();

        $this->assertSame('API Collection', $collection['info']['name']);
        $this->assertSame(
            'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
            $collection['info']['schema'],
        );
        $this->assertSame([['key' => 'base_url', 'value' => 'https://fallback.example.com']], $collection['variable']);
    }

    #[Test]
    public function itGroupsRoutesByFirstTagAndUsesDefaultWhenUntagged(): void
    {
        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('discoverOpenApi')->willReturn([
            'paths' => [
                '/api/orders' => [
                    'get' => [
                        'operationId' => 'orders.index',
                        'tags' => ['Orders', 'Sales'],
                        'summary' => 'List orders',
                    ],
                ],
                '/api/health' => [
                    'get' => [
                        'operationId' => 'health.check',
                    ],
                ],
                '/api/misc' => [
                    'get' => [
                        'tags' => [123],
                    ],
                ],
            ],
            'components' => [],
        ]);

        $collection = (new PostmanCollection($engine))->build();

        $this->assertCount(2, $collection['item']);
        $this->assertSame('Orders', $collection['item'][0]['name']);
        $this->assertCount(1, $collection['item'][0]['item']);
        $this->assertSame('List orders', $collection['item'][0]['item'][0]['name']);

        $this->assertSame('default', $collection['item'][1]['name']);
        $this->assertCount(2, $collection['item'][1]['item']);
        $this->assertSame('health.check', $collection['item'][1]['item'][0]['name']);
        $this->assertSame('/api/misc', $collection['item'][1]['item'][1]['name']);
        $this->assertArrayNotHasKey('body', $collection['item'][1]['item'][0]['request']);
    }

    #[Test]
    public function itConvertsPathParametersAndPreservesZeroIndexedQueryAndVariableLists(): void
    {
        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('discoverOpenApi')->willReturn([
            'paths' => [
                '/api/users/{user}/posts/{post?}' => [
                    'get' => [
                        'summary' => 'Get user post',
                        'tags' => ['Posts'],
                        'parameters' => [
                            ['name' => 'user', 'in' => 'path', 'required' => true, 'description' => 'User ID'],
                            ['name' => 'post', 'in' => 'path', 'required' => false],
                            ['name' => '', 'in' => 'path', 'required' => true],
                            [
                                'name' => 'include',
                                'in' => 'query',
                                'required' => true,
                                'description' => 'Relations',
                            ],
                            [
                                'name' => 'page',
                                'in' => 'query',
                                'required' => false,
                            ],
                        ],
                    ],
                ],
            ],
            'components' => [],
        ]);

        $collection = (new PostmanCollection($engine))->build();
        $url = $collection['item'][0]['item'][0]['request']['url'];

        $this->assertSame('{{base_url}}/api/users/:user/posts/:post', $url['raw']);
        $this->assertSame(['{{base_url}}'], $url['host']);
        $this->assertSame(['api', 'users', ':user', 'posts', ':post'], $url['path']);
        $this->assertSame(
            [
                ['key' => 'user', 'value' => '', 'description' => 'User ID'],
                ['key' => 'post', 'value' => ''],
                ['key' => '', 'value' => ''],
            ],
            $url['variable'],
        );
        $this->assertSame(
            [
                [
                    'key' => 'include',
                    'value' => '',
                    'description' => 'Relations',
                    'disabled' => false,
                ],
                [
                    'key' => 'page',
                    'value' => '',
                    'description' => '',
                    'disabled' => true,
                ],
            ],
            $url['query'],
        );
    }

    /**
     * @param array<string, mixed> $schema
     */
    #[Test]
    #[DataProvider('requestBodySchemaProvider')]
    public function itGeneratesJsonRequestBodyExamples(array $schema, string $expectedJson): void
    {
        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('discoverOpenApi')->willReturn([
            'paths' => [
                '/api/items' => [
                    'post' => [
                        'summary' => 'Create item',
                        'tags' => ['Items'],
                        'requestBody' => [
                            'required' => true,
                            'content' => [
                                'application/json' => [
                                    'schema' => $schema,
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'components' => [],
        ]);

        $collection = (new PostmanCollection($engine))->build();
        $body = $collection['item'][0]['item'][0]['request']['body'];

        $this->assertSame('raw', $body['mode']);
        $this->assertSame(['raw' => ['language' => 'json']], $body['options']);
        $this->assertSame($expectedJson, $body['raw']);
    }

    #[Test]
    public function itGeneratesRecursiveComponentExamplesWithoutInfiniteRecursion(): void
    {
        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('discoverOpenApi')->willReturn([
            'paths' => ['/nodes' => ['post' => [
                'requestBody' => ['content' => ['application/json' => [
                    'schema' => ['$ref' => '#/components/schemas/Node'],
                ]]],
            ]]],
            'components' => ['schemas' => ['Node' => [
                'type' => 'object',
                'properties' => [
                    'value' => ['type' => ['integer', 'null']],
                    'parent' => ['anyOf' => [['$ref' => '#/components/schemas/Node'], ['type' => 'null']]],
                    'optional' => ['$ref' => '#/components/schemas/Node'],
                    'children' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Node']],
                    'flat' => ['$ref' => '#/components/schemas/Node/properties/value'],
                    'free' => ['$ref' => '#/components/schemas/Free'],
                    'empty' => ['$ref' => '#/components/schemas/Empty'],
                ],
            ], 'Free' => true, 'Empty' => new stdClass()]],
        ]);

        $collection = (new PostmanCollection($engine))->build();
        $raw = $collection['item'][0]['item'][0]['request']['body']['raw'];
        $this->assertSame([
            'value' => 0, 'parent' => null, 'children' => [], 'flat' => 0, 'free' => [], 'empty' => [],
        ], json_decode($raw, true));
    }

    #[Test]
    public function itReportsRequiredRecursiveSchemasWithoutAnExample(): void
    {
        $report = new \Turker\LaravelApiSpecs\Report\DiscoveryReport();
        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('getReport')->willReturn($report);
        $engine->method('discoverOpenApi')->willReturn([
            'paths' => ['/nodes' => ['post' => [
                'requestBody' => ['content' => ['application/json' => [
                    'schema' => ['$ref' => '#/components/schemas/Node'],
                ]]],
            ]]],
            'components' => ['schemas' => ['Node' => [
                'type' => 'object',
                'required' => ['parent'],
                'properties' => ['parent' => ['$ref' => '#/components/schemas/Node']],
            ]]],
        ]);

        $collection = (new PostmanCollection($engine))->build();
        $this->assertArrayNotHasKey('body', $collection['item'][0]['item'][0]['request']);
        $this->assertCount(1, $report->getWarnings());
    }

    #[Test]
    public function itReportsReferenceConstraintsItCannotApply(): void
    {
        $report = new \Turker\LaravelApiSpecs\Report\DiscoveryReport();
        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('getReport')->willReturn($report);
        $engine->method('discoverOpenApi')->willReturn([
            'paths' => ['/items' => ['post' => [
                'requestBody' => ['content' => ['application/json' => ['schema' => [
                    '$ref' => '#/components/schemas/Item',
                    'required' => ['name'],
                    'properties' => ['name' => ['type' => 'string']],
                ]]]],
            ]]],
            'components' => ['schemas' => ['Item' => ['type' => 'object']]],
        ]);

        $collection = (new PostmanCollection($engine))->build();
        $this->assertArrayNotHasKey('body', $collection['item'][0]['item'][0]['request']);
        $this->assertStringContainsString('with constraints', $report->getWarnings()[0]['message']);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function requestBodySchemaProvider(): array
    {
        return [
            'object with scalar, email, example, array, object, and unknown types' => [
                [
                    'type' => 'object',
                    'properties' => [
                        'email' => ['type' => 'string', 'format' => 'email'],
                        'name' => ['type' => 'string'],
                        'nickname' => ['type' => 'string', 'example' => 'alice'],
                        'age' => ['type' => 'integer'],
                        'limit' => ['type' => 'integer', 'example' => 25],
                        'price' => ['type' => 'number'],
                        'discount' => ['type' => 'number', 'example' => 9.5],
                        'active' => ['type' => 'boolean'],
                        'verified' => ['type' => 'boolean', 'example' => false],
                        'tags' => ['type' => 'array'],
                        'meta' => ['type' => 'object'],
                        'custom' => ['type' => 'null'],
                        'nullable_integer' => ['type' => ['integer', 'null']],
                        'null_example' => ['type' => ['string', 'null'], 'example' => null],
                        'invalid' => 'not-an-array',
                    ],
                ],
                <<<'JSON'
                {
                    "email": "user@example.com",
                    "name": "string",
                    "nickname": "alice",
                    "age": 0,
                    "limit": 25,
                    "price": 0,
                    "discount": 9.5,
                    "active": true,
                    "verified": false,
                    "tags": [],
                    "meta": {},
                    "custom": null,
                    "nullable_integer": 0,
                    "null_example": null
                }
                JSON,
            ],
            'empty object properties fallback' => [
                ['type' => 'object', 'properties' => []],
                '{}',
            ],
            'array root schema' => [
                ['type' => 'array', 'items' => ['type' => 'string']],
                '[]',
            ],
            'oneOf selects a unique matching branch' => [
                ['oneOf' => [
                    ['type' => 'object', 'properties' => ['kind' => ['const' => 'book']], 'required' => ['kind']],
                    ['type' => 'object', 'properties' => ['kind' => ['const' => 'video']], 'required' => ['kind']],
                ]],
                <<<'JSON'
                {
                    "kind": "book"
                }
                JSON,
            ],
            'allOf combines object properties' => [
                ['allOf' => [
                    ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']], 'required' => ['id']],
                    ['type' => 'object', 'properties' => ['name' => ['type' => 'string']], 'required' => ['name']],
                ]],
                <<<'JSON'
                {
                    "id": 0,
                    "name": "string"
                }
                JSON,
            ],
        ];
    }

    #[Test]
    public function itUsesTheMediaTypeExampleBeforeTheSchemaExample(): void
    {
        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('discoverOpenApi')->willReturn([
            'paths' => ['/items' => ['post' => [
                'requestBody' => ['content' => ['application/json' => [
                    'example' => null,
                    'schema' => ['type' => 'string', 'example' => 'schema example'],
                ]]],
            ]]],
            'components' => [],
        ]);

        $collection = (new PostmanCollection($engine))->build();
        $this->assertSame('null', $collection['item'][0]['item'][0]['request']['body']['raw']);
    }

    #[Test]
    public function itUsesTheFirstInlineNamedMediaExample(): void
    {
        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('discoverOpenApi')->willReturn([
            'paths' => ['/items' => ['post' => [
                'requestBody' => ['content' => ['application/json' => [
                    'examples' => ['first' => ['value' => ['id' => 42]]],
                    'schema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]],
                ]]],
            ]]],
            'components' => [],
        ]);

        $collection = (new PostmanCollection($engine))->build();
        $raw = $collection['item'][0]['item'][0]['request']['body']['raw'];
        $this->assertSame(['id' => 42], json_decode($raw, true));
    }

    #[Test]
    public function itReportsAmbiguousOneOfAndConflictingAllOfExamples(): void
    {
        $report = new \Turker\LaravelApiSpecs\Report\DiscoveryReport();
        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('getReport')->willReturn($report);
        $engine->method('discoverOpenApi')->willReturn([
            'paths' => [
                '/ambiguous' => ['post' => ['requestBody' => ['content' => ['application/json' => [
                    'schema' => ['oneOf' => [['type' => 'string'], ['type' => 'string']]],
                ]]]]],
                '/conflicting' => ['post' => ['requestBody' => ['content' => ['application/json' => [
                    'schema' => ['allOf' => [
                        ['type' => 'object', 'properties' => ['kind' => ['const' => 'a']]],
                        ['type' => 'object', 'properties' => ['kind' => ['const' => 'b']]],
                    ]],
                ]]]]],
                '/multiple-compositions' => ['post' => ['requestBody' => ['content' => ['application/json' => [
                    'schema' => [
                        'anyOf' => [['type' => 'string'], ['type' => 'integer']],
                        'oneOf' => [['type' => 'integer'], ['type' => 'boolean']],
                    ],
                ]]]]],
            ],
            'components' => [],
        ]);

        $collection = (new PostmanCollection($engine))->build();
        $this->assertArrayNotHasKey('body', $collection['item'][0]['item'][0]['request']);
        $this->assertArrayNotHasKey('body', $collection['item'][0]['item'][1]['request']);
        $this->assertArrayNotHasKey('body', $collection['item'][0]['item'][2]['request']);
        $this->assertCount(3, $report->getWarnings());
    }

    /**
     * @param list<mixed> $security
     * @param array<string, array<string, mixed>> $securitySchemes
     * @param array<string, mixed> $expectedAuth
     */
    #[Test]
    #[DataProvider('securityAuthProvider')]
    public function itMapsOperationSecurityToPostmanRequestAuth(
        array $security,
        array $securitySchemes,
        array $expectedAuth,
    ): void {
        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('discoverOpenApi')->willReturn([
            'paths' => [
                '/api/protected' => [
                    'get' => [
                        'summary' => 'Protected endpoint',
                        'tags' => ['Auth'],
                        'security' => $security,
                    ],
                ],
            ],
            'components' => [
                'securitySchemes' => $securitySchemes,
            ],
        ]);

        $collection = (new PostmanCollection($engine))->build();
        $request = $collection['item'][0]['item'][0]['request'];

        $this->assertSame($expectedAuth, $request['auth']);
    }

    /**
     * @return array<string, array{
     *     0: list<mixed>,
     *     1: array<string, array<string, mixed>>,
     *     2: array<string, mixed>
     * }>
     */
    public static function securityAuthProvider(): array
    {
        return [
            'http bearer scheme' => [
                [['sanctum' => []]],
                ['sanctum' => ['type' => 'http', 'scheme' => 'bearer']],
                [
                    'type' => 'bearer',
                    'bearer' => [
                        ['key' => 'token', 'value' => '{{bearer_token}}', 'type' => 'string'],
                    ],
                ],
            ],
            'http basic scheme' => [
                [['basicAuth' => []]],
                ['basicAuth' => ['type' => 'http', 'scheme' => 'basic']],
                [
                    'type' => 'basic',
                    'basic' => [
                        ['key' => 'username', 'value' => '{{username}}', 'type' => 'string'],
                        ['key' => 'password', 'value' => '{{password}}', 'type' => 'string'],
                    ],
                ],
            ],
            'apiKey scheme in query' => [
                [['apiKeyQuery' => []]],
                ['apiKeyQuery' => ['type' => 'apiKey', 'name' => 'api_key', 'in' => 'query']],
                [
                    'type' => 'apikey',
                    'apikey' => [
                        ['key' => 'key', 'value' => 'api_key', 'type' => 'string'],
                        ['key' => 'value', 'value' => '{{api_key}}', 'type' => 'string'],
                        ['key' => 'in', 'value' => 'query', 'type' => 'string'],
                    ],
                ],
            ],
            'apiKey scheme with default header location' => [
                [['apiKeyHeader' => []]],
                ['apiKeyHeader' => ['type' => 'apiKey', 'name' => 'X-API-Key']],
                [
                    'type' => 'apikey',
                    'apikey' => [
                        ['key' => 'key', 'value' => 'X-API-Key', 'type' => 'string'],
                        ['key' => 'value', 'value' => '{{api_key}}', 'type' => 'string'],
                        ['key' => 'in', 'value' => 'header', 'type' => 'string'],
                    ],
                ],
            ],
            'oauth2 scheme' => [
                [['oauth' => ['read']]],
                ['oauth' => ['type' => 'oauth2', 'flows' => []]],
                [
                    'type' => 'bearer',
                    'bearer' => [
                        ['key' => 'token', 'value' => '{{oauth_token}}', 'type' => 'string'],
                    ],
                ],
            ],
            'falls through invalid requirement to subsequent valid scheme' => [
                ['invalid-entry', ['unknown' => []], ['sanctum' => []]],
                ['sanctum' => ['type' => 'http', 'scheme' => 'Bearer']],
                [
                    'type' => 'bearer',
                    'bearer' => [
                        ['key' => 'token', 'value' => '{{bearer_token}}', 'type' => 'string'],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param array<string, array<string, mixed>> $securitySchemes
     */
    #[Test]
    #[DataProvider('unmappedSecurityProvider')]
    public function itOmitsRequestAuthForEmptyUnknownOrUnsupportedSecurity(
        mixed $security,
        array $securitySchemes,
    ): void {
        $engine = $this->createStub(DiscoveryEngine::class);
        $engine->method('discoverOpenApi')->willReturn([
            'paths' => [
                '/api/public' => [
                    'get' => [
                        'summary' => 'Endpoint without resolved auth',
                        'tags' => ['Auth'],
                        'security' => $security,
                    ],
                ],
            ],
            'components' => [
                'securitySchemes' => $securitySchemes,
            ],
        ]);

        $collection = (new PostmanCollection($engine))->build();
        $request = $collection['item'][0]['item'][0]['request'];

        $this->assertArrayNotHasKey('auth', $request);
    }

    /**
     * @return array<string, array{0: mixed, 1: array<string, array<string, mixed>>}>
     */
    public static function unmappedSecurityProvider(): array
    {
        return [
            'empty security array' => [
                [],
                ['sanctum' => ['type' => 'http', 'scheme' => 'bearer']],
            ],
            'missing security schemes in components' => [
                [['sanctum' => []]],
                [],
            ],
            'unknown scheme name not in components' => [
                [['missing_scheme' => []]],
                ['sanctum' => ['type' => 'http', 'scheme' => 'bearer']],
            ],
            'unsupported scheme type' => [
                [['mtls' => []]],
                ['mtls' => ['type' => 'mutualTLS']],
            ],
            'unsupported http sub-scheme' => [
                [['digest' => []]],
                ['digest' => ['type' => 'http', 'scheme' => 'digest']],
            ],
            'non-array security requirement' => [
                ['not-an-array'],
                ['sanctum' => ['type' => 'http', 'scheme' => 'bearer']],
            ],
        ];
    }
}
