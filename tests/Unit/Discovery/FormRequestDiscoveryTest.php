<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Unit\Discovery;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use RuntimeException;
use stdClass;
use Turker\LaravelApiSpecs\Discovery\FormRequestDiscovery;
use Turker\LaravelApiSpecs\Report\DiscoveryReport;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\FormRequest\ConstructorThrowsFormRequest;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\FormRequest\EmptyRulesFormRequest;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\FormRequest\NestedDotRulesFormRequest;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\FormRequest\NonArrayRulesFormRequest;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\FormRequest\NullableRulesFormRequest;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\FormRequest\RegexRulesFormRequest;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\FormRequest\NoRulesClass;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\FormRequest\RuleEnumFormRequest;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\FormRequest\RuleInFormRequest;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\FormRequest\ThrowingRulesFormRequest;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\FormRequest\ValidFormRequest;
use Turker\LaravelApiSpecs\Tests\TestCase;

#[CoversClass(FormRequestDiscovery::class)]
final class FormRequestDiscoveryTest extends TestCase
{
    #[Test]
    public function itConvertsRegexDelimitersAndReportsUnsupportedPatterns(): void
    {
        $report = new DiscoveryReport();
        $schema = (new FormRequestDiscovery($report))->discover(RegexRulesFormRequest::class);

        $this->assertSame([
            'slash' => ['type' => 'string', 'pattern' => '^[a-z]+$'],
            'hash' => ['type' => 'string', 'pattern' => '^a#b$'],
            'paired' => ['type' => 'string', 'pattern' => '^(foo|bar)$'],
            'escaped_paired' => ['type' => 'string', 'pattern' => '^a\}b$'],
            'slash_in_class' => ['type' => 'string', 'pattern' => '^[a-z/]+$'],
            'literal_backslash' => ['type' => 'string', 'pattern' => '^\\\\A$'],
            'flags' => ['type' => 'string'],
            'pcre' => ['type' => 'string'],
            'possessive' => ['type' => 'string'],
            'horizontal_space' => ['type' => 'string'],
            'posix_class' => ['type' => 'string'],
            'pipe_string' => ['type' => 'string'],
            'invalid' => ['type' => 'string'],
        ], $schema['properties']);
        $this->assertCount(7, $report->getWarnings());
        $this->assertStringContainsString('unsupported PCRE', $report->getWarnings()[0]['message']);
        $this->assertStringContainsString('unsupported PCRE', $report->getWarnings()[1]['message']);
        $this->assertStringContainsString('unsupported PCRE', $report->getWarnings()[2]['message']);
        $this->assertStringContainsString('unsupported PCRE', $report->getWarnings()[3]['message']);
        $this->assertStringContainsString('unsupported PCRE', $report->getWarnings()[4]['message']);
        $this->assertStringContainsString('Invalid regex', $report->getWarnings()[5]['message']);
        $this->assertStringContainsString('Invalid regex', $report->getWarnings()[6]['message']);
    }

    #[Test]
    public function itRepresentsNullableRulesAndRequiredValues(): void
    {
        $schema = (new FormRequestDiscovery(new DiscoveryReport()))->discover(NullableRulesFormRequest::class);

        $this->assertSame([
            'type' => 'object',
            'properties' => [
                'choice' => ['type' => ['string', 'null'], 'enum' => ['first', 'second', null]],
                'priority' => ['type' => ['integer', 'null'], 'enum' => [1, 2, 3, null]],
                'profile' => [
                    'type' => ['object', 'null'],
                    'properties' => ['age' => ['type' => ['integer', 'null']]],
                ],
                'tags' => [
                    'type' => ['array', 'null'],
                    'items' => ['type' => ['string', 'null']],
                    'minItems' => 1,
                ],
                'required_value' => ['type' => 'string'],
                'optional_required' => ['type' => 'string'],
            ],
            'required' => ['required_value'],
        ], $schema);

        foreach ([[], ['required_value' => null]] as $data) {
            $this->assertTrue(validator($data, ['required_value' => 'required|nullable|string'])->fails());
        }
        $this->assertTrue(validator(['required_value' => 'value'], [
            'required_value' => 'required|nullable|string',
        ])->passes());
        $rules = ['optional_required' => 'sometimes|required|nullable|string'];
        $this->assertTrue(validator([], $rules)->passes());
        $this->assertTrue(validator(['optional_required' => null], $rules)->fails());
    }

    #[Test]
    public function discoverParsesPipeAndArrayRulesWithTwoPassTypeResolution(): void
    {
        $report = new DiscoveryReport();
        $discovery = new FormRequestDiscovery($report);

        $schema = $discovery->discover(ValidFormRequest::class);

        $this->assertIsArray($schema);
        $this->assertSame('object', $schema['type']);
        $this->assertSame(
            ['name', 'age', 'active', 'email', 'password', 'nickname', 'scalar_fallback'],
            $schema['required'],
        );

        $properties = $schema['properties'];
        $this->assertSame('array', $properties['tags']['type']);
        $this->assertSame(1, $properties['tags']['minItems']);
        $this->assertSame(10, $properties['tags']['maxItems']);
        $this->assertInstanceOf(stdClass::class, $properties['tags']['items']);

        unset($properties['tags']);

        $this->assertSame([
            'name' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 50],
            'age' => ['type' => 'integer', 'minimum' => 5, 'maximum' => 120],
            'score' => ['type' => 'number', 'minimum' => 1.5, 'maximum' => 9.5],
            'discount' => ['type' => 'number', 'minimum' => 0.5, 'maximum' => 99.5],
            'active' => ['type' => 'boolean'],
            'avatar' => ['type' => 'string', 'format' => 'binary'],
            'banner' => ['type' => 'string', 'format' => 'binary'],
            'published_at' => ['type' => 'string', 'format' => 'date'],
            'email' => ['type' => 'string', 'format' => 'email'],
            'website' => ['type' => 'string', 'format' => 'uri'],
            'external_id' => ['type' => 'string', 'format' => 'uuid'],
            'ip_address' => ['type' => 'string', 'format' => 'ipv4'],
            'payload' => ['type' => 'object'],
            'status' => ['type' => 'string', 'enum' => ['draft', 'published', 'archived']],
            'slug' => ['type' => 'string', 'pattern' => '^[a-z0-9-]+$'],
            'pin' => ['type' => 'string', 'pattern' => '^\d{6}$'],
            'password' => ['type' => 'string', 'x-confirmed' => true],
            'nickname' => ['type' => 'string'],
            'custom_obj' => ['type' => 'string'],
            'scalar_fallback' => ['type' => 'string'],
            'non_array_rule' => ['type' => 'string'],
            'array_item_ignored' => ['type' => 'string'],
        ], $properties);

        $this->assertCount(1, $report->getSuccesses());
        $this->assertSame([], $report->getWarnings());
    }

    #[Test]
    public function discoverCachesSchemaAcrossRepeatedCalls(): void
    {
        $report = new DiscoveryReport();
        $discovery = new FormRequestDiscovery($report);

        $first = $discovery->discover(ValidFormRequest::class);
        $second = $discovery->discover(ValidFormRequest::class);

        $this->assertSame($first, $second);
        $this->assertCount(1, $report->getSuccesses());
    }

    #[Test]
    public function discoverParsesRuleInWithScalarsBackedEnumsPureEnumsAndEmptySadPaths(): void
    {
        $report = new DiscoveryReport();
        $discovery = new FormRequestDiscovery($report);

        $schema = $discovery->discover(RuleInFormRequest::class);

        $this->assertSame([
            'type' => 'object',
            'properties' => [
                'status' => ['type' => 'string', 'enum' => ['draft', 'published']],
                'enum_status' => ['type' => 'string', 'enum' => ['draft', 'published']],
                'pure_role' => ['type' => 'string', 'enum' => ['Admin', 'Viewer']],
                'priority' => ['type' => 'integer', 'enum' => [1, 2, 3]],
                'empty_in' => ['type' => 'string'],
                'non_scalar_in' => ['type' => 'string'],
            ],
            'required' => ['status', 'enum_status'],
        ], $schema);
    }

    #[Test]
    public function discoverParsesRuleEnumWithBackedPureOnlyExceptAndInvalidSadPaths(): void
    {
        $report = new DiscoveryReport();
        $discovery = new FormRequestDiscovery($report);

        $schema = $discovery->discover(RuleEnumFormRequest::class);

        $this->assertSame([
            'type' => 'object',
            'properties' => [
                'status' => ['type' => 'string', 'enum' => ['draft', 'published', 'archived']],
                'priority' => ['type' => 'integer', 'enum' => [1, 2, 3]],
                'role' => ['type' => 'string', 'enum' => ['Admin', 'Editor', 'Viewer']],
                'status_only' => ['type' => 'string', 'enum' => ['draft', 'published']],
                'priority_except' => ['type' => 'integer', 'enum' => [2, 3]],
                'excluded_all' => ['type' => 'string'],
                'invalid_non_enum' => ['type' => 'string'],
                'missing_enum_class' => ['type' => 'string'],
            ],
            'required' => ['status', 'priority'],
        ], $schema);
    }

    #[Test]
    public function discoverParsesNestedDotNotationArrayWildcardsAndEdgeSegments(): void
    {
        $report = new DiscoveryReport();
        $discovery = new FormRequestDiscovery($report);

        $schema = $discovery->discover(NestedDotRulesFormRequest::class);

        $this->assertSame([
            'type' => 'object',
            'properties' => [
                'address' => [
                    'type' => 'object',
                    'properties' => [
                        'city' => ['type' => 'string'],
                        'zip' => ['type' => ['string', 'null'], 'minLength' => 5],
                        'country' => ['type' => 'string'],
                    ],
                    'required' => ['city', 'country'],
                ],
                'items' => [
                    'type' => 'array',
                    'items' => ['type' => 'string', 'maxLength' => 20],
                    'minItems' => 1,
                ],
                'lines' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'name' => ['type' => 'string'],
                            'note' => ['type' => 'string'],
                            'qty' => ['type' => 'integer', 'minimum' => 1],
                        ],
                        'required' => ['name', 'note'],
                    ],
                ],
                'user' => [
                    'type' => 'object',
                    'properties' => [
                        'profile' => [
                            'type' => 'object',
                            'properties' => [
                                'links' => [
                                    'type' => 'array',
                                    'items' => [
                                        'type' => 'object',
                                        'properties' => [
                                            'url' => ['type' => 'string', 'format' => 'uri'],
                                        ],
                                        'required' => ['url'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                '...' => ['type' => 'string'],
                'nested' => [
                    'type' => 'object',
                    'properties' => [
                        'field' => ['type' => 'integer'],
                    ],
                ],
            ],
            'required' => ['address', 'items'],
        ], $schema);
    }

    #[Test]
    public function discoverReturnsObjectSchemaWithoutRequiredForEmptyRules(): void
    {
        $report = new DiscoveryReport();
        $discovery = new FormRequestDiscovery($report);

        $schema = $discovery->discover(EmptyRulesFormRequest::class);

        $this->assertSame([
            'type' => 'object',
            'properties' => [],
        ], $schema);
        $this->assertCount(1, $report->getSuccesses());
    }

    #[Test]
    public function discoverFallsBackToNewInstanceWithoutConstructorOnValidationException(): void
    {
        $report = new DiscoveryReport();
        $app = $this->createStub(Application::class);
        $app->method('make')->willThrowException(
            ValidationException::withMessages(['title' => ['The title field is required.']]),
        );

        $discovery = new FormRequestDiscovery($report, $app);

        $schema = $discovery->discover(ConstructorThrowsFormRequest::class);

        $this->assertSame([
            'type' => 'object',
            'properties' => [
                'title' => ['type' => 'string'],
            ],
            'required' => ['title'],
        ], $schema);
    }

    #[Test]
    public function discoverFallsBackToNewInstanceWithoutConstructorOnGenericThrowable(): void
    {
        $report = new DiscoveryReport();
        $app = $this->createStub(Application::class);
        $app->method('make')->willThrowException(new RuntimeException('Container resolution failed'));

        $discovery = new FormRequestDiscovery($report, $app);

        $schema = $discovery->discover(ConstructorThrowsFormRequest::class);

        $this->assertSame([
            'type' => 'object',
            'properties' => [
                'title' => ['type' => 'string'],
            ],
            'required' => ['title'],
        ], $schema);
    }

    #[Test]
    public function discoverReturnsNullForNonExistentClass(): void
    {
        $report = new DiscoveryReport();
        $discovery = new FormRequestDiscovery($report);

        $schema = $discovery->discover('Turker\\LaravelApiSpecs\\Tests\\Fixtures\\Discovery\\MissingRequest');

        $this->assertNull($schema);
        $this->assertSame([], $report->getItems());
    }

    #[Test]
    public function discoverReturnsNullAndLogsWarningForClassWithoutRulesMethod(): void
    {
        $report = new DiscoveryReport();
        $discovery = new FormRequestDiscovery($report);

        $schema = $discovery->discover(NoRulesClass::class);

        $this->assertNull($schema);
        $warnings = $report->getWarnings();
        $this->assertCount(1, $warnings);
        $this->assertSame('form_request', $warnings[0]['category']);
        $this->assertStringContainsString('has no rules() method', $warnings[0]['message']);
    }

    #[Test]
    public function discoverReturnsNullAndLogsWarningWhenRulesMethodThrows(): void
    {
        $report = new DiscoveryReport();
        $discovery = new FormRequestDiscovery($report);

        $schema = $discovery->discover(ThrowingRulesFormRequest::class);

        $this->assertNull($schema);
        $warnings = $report->getWarnings();
        $this->assertCount(1, $warnings);
        $this->assertSame('form_request', $warnings[0]['category']);
        $this->assertStringContainsString('Failed to compute rules', $warnings[0]['message']);
    }

    #[Test]
    public function discoverReturnsNullWhenRulesMethodReturnsNonArray(): void
    {
        $report = new DiscoveryReport();
        $discovery = new FormRequestDiscovery($report);

        $schema = $discovery->discover(NonArrayRulesFormRequest::class);

        $this->assertNull($schema);
        $this->assertSame([], $report->getItems());
    }

    #[Test]
    public function discoverReturnsNullWhenReflectionReturnsNull(): void
    {
        $report = new DiscoveryReport();
        $discovery = new class ($report) extends FormRequestDiscovery {
            protected function reflectClassIfExists(string $className): ?ReflectionClass
            {
                return null;
            }
        };

        $schema = $discovery->discover(ValidFormRequest::class);

        $this->assertNull($schema);
    }
}
