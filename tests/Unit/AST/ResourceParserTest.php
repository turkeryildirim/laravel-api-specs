<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Unit\AST;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;
use stdClass;
use Turker\LaravelApiSpecs\AST\ResourceParser;
use Turker\LaravelApiSpecs\Tests\Fixtures\AST\AbstractToArrayResource;
use Turker\LaravelApiSpecs\Tests\Fixtures\AST\AliasedImportResource;
use Turker\LaravelApiSpecs\Tests\Fixtures\AST\ArrayMergeResource;
use Turker\LaravelApiSpecs\Tests\Fixtures\AST\ArrayMergeVariadicResource;
use Turker\LaravelApiSpecs\Tests\Fixtures\AST\DynamicFuncReturnResource;
use Turker\LaravelApiSpecs\Tests\Fixtures\AST\EmptyBodyToArrayResource;
use Turker\LaravelApiSpecs\Tests\Fixtures\AST\FullFeatureResource;
use Turker\LaravelApiSpecs\Tests\Fixtures\AST\NonArrayReturnResource;
use Turker\LaravelApiSpecs\Tests\Fixtures\AST\NoToArrayResource;
use Turker\LaravelApiSpecs\Tests\Fixtures\AST\OtherFuncReturnResource;

#[CoversClass(ResourceParser::class)]
final class ResourceParserTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = sys_get_temp_dir() . '/laravel-api-specs-parser-' . bin2hex(random_bytes(8));
        mkdir($this->tempDir, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);

        parent::tearDown();
    }

    #[Test]
    public function parseExtractsScalarsExpressionsRefsNullablesAndInferredKeys(): void
    {
        $parser = new ResourceParser();

        $schema = $parser->parse(FullFeatureResource::class);

        $this->assertIsArray($schema);
        $this->assertSame('object', $schema['type']);

        $properties = $schema['properties'];
        $this->assertIsArray($properties);

        $this->assertSame(['type', 'items'], array_keys($properties['meta']));
        $this->assertSame('array', $properties['meta']['type']);
        $this->assertInstanceOf(stdClass::class, $properties['meta']['items']);

        unset($properties['meta']);

        $expected = [
            'str_val' => ['type' => 'string'],
            'int_val' => ['type' => 'integer'],
            'float_val' => ['type' => 'number'],
            'bool_true' => ['type' => 'boolean'],
            'bool_false' => ['type' => 'boolean'],
            'null_val' => ['type' => ['string', 'null']],
            'const_val' => ['type' => 'string'],
            'cast_id' => ['type' => 'integer'],
            'cast_label' => ['type' => 'string'],
            'cast_flag' => ['type' => 'string'],
            'cast_rate' => ['type' => 'string'],
            'cast_items' => ['type' => 'string'],
            'when_loaded_one' => ['type' => 'string'],
            'when_loaded_two' => ['$ref' => '#/components/schemas/ItemResource'],
            'when_loaded_three_null' => ['type' => ['string', 'null']],
            'when_loaded_three_non_null' => ['type' => 'string'],
            'when_two' => ['type' => 'integer'],
            'when_three_null' => ['type' => ['integer', 'null']],
            'when_counted' => ['type' => 'integer'],
            'method_count' => ['type' => 'integer'],
            'custom_date' => ['type' => 'string', 'format' => 'date-time'],
            'dyn_is_ok' => ['type' => 'string'],
            'other_obj' => ['type' => 'string'],
            'items_collection' => [
                'type' => 'array',
                'items' => ['$ref' => '#/components/schemas/ItemResource'],
            ],
            'item_make' => ['$ref' => '#/components/schemas/ItemResource'],
            'item_resolve' => ['$ref' => '#/components/schemas/ItemResource'],
            'fqn_ref' => ['$ref' => '#/components/schemas/FqnItemResource'],
            'fqn_collection' => [
                'type' => 'array',
                'items' => ['$ref' => '#/components/schemas/FqnItemResource'],
            ],
            'dyn_static' => ['type' => 'string'],
            'dyn_static_method' => ['type' => 'string'],
            'chained_resolve' => ['$ref' => '#/components/schemas/ItemResource'],
            'chained_collection' => [
                'type' => 'array',
                'items' => ['$ref' => '#/components/schemas/ItemResource'],
            ],
            'non_static_make' => ['type' => 'object'],
            'non_static_collection' => [
                'type' => 'array',
                'items' => ['type' => 'object'],
            ],
            'new_short' => ['$ref' => '#/components/schemas/ItemResource'],
            'new_fqn' => ['$ref' => '#/components/schemas/FqnItemResource'],
            'ternary_else_null' => ['type' => ['string', 'null']],
            'ternary_if_null' => ['type' => ['integer', 'null']],
            'ternary_both_non_null' => ['type' => 'integer'],
            'elvis_null' => ['type' => ['string', 'null']],
            'elvis_non_null' => ['type' => 'string'],
            'coalesce_null' => ['type' => ['string', 'null']],
            'coalesce_non_null' => ['type' => 'integer'],
            'nullable_ref_ternary' => [
                'anyOf' => [
                    ['$ref' => '#/components/schemas/ItemResource'],
                    ['type' => 'null'],
                ],
            ],
            'nullable_ref_coalesce' => [
                'anyOf' => [
                    ['$ref' => '#/components/schemas/ItemResource'],
                    ['type' => 'null'],
                ],
            ],
            'already_nullable_nested' => ['type' => ['string', 'null']],
            'id' => ['type' => 'integer'],
            'user_id' => ['type' => 'integer'],
            'is_active' => ['type' => 'boolean'],
            'has_access' => ['type' => 'boolean'],
            'posts_count' => ['type' => 'integer'],
            'count_orders' => ['type' => 'integer'],
            'count' => ['type' => 'integer'],
            'total_amount' => ['type' => 'number', 'format' => 'double'],
            'unit_price' => ['type' => 'number', 'format' => 'double'],
            'created_at' => ['type' => 'string', 'format' => 'date-time'],
            'birth_date' => ['type' => 'string', 'format' => 'date-time'],
            'display_name' => ['type' => 'string'],
        ];

        $this->assertSame($expected, $properties);
    }

    #[Test]
    public function parseResolvesAliasedResourceImportsToOriginalSchemaName(): void
    {
        $parser = new ResourceParser();

        $schema = $parser->parse(AliasedImportResource::class);

        $this->assertSame([
            'type' => 'object',
            'properties' => [
                'aliased_new' => ['$ref' => '#/components/schemas/ItemResource'],
                'aliased_collection' => [
                    'type' => 'array',
                    'items' => ['$ref' => '#/components/schemas/ItemResource'],
                ],
                'aliased_make' => ['$ref' => '#/components/schemas/ItemResource'],
                'aliased_resolve' => ['$ref' => '#/components/schemas/ItemResource'],
                'aliased_chained_resolve' => ['$ref' => '#/components/schemas/ItemResource'],
                'aliased_nullable_new' => [
                    'anyOf' => [
                        ['$ref' => '#/components/schemas/ItemResource'],
                        ['type' => 'null'],
                    ],
                ],
            ],
        ], $schema);
    }

    #[Test]
    public function parseMergesLiteralArraysFromArrayMergeReturn(): void
    {
        $parser = new ResourceParser();

        $schema = $parser->parse(ArrayMergeResource::class);

        $this->assertSame([
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer'],
                'title' => ['type' => 'string'],
            ],
        ], $schema);
    }

    #[Test]
    public function parseSkipsVariadicPlaceholderInArrayMerge(): void
    {
        $parser = new ResourceParser();

        $schema = $parser->parse(ArrayMergeVariadicResource::class);

        $this->assertSame([
            'type' => 'object',
            'properties' => [],
        ], $schema);
    }

    #[Test]
    public function parseTargetsOnlyMatchingClassWhenFileContainsMultipleClasses(): void
    {
        $suffix = bin2hex(random_bytes(6));
        $ignoredShort = 'IgnoredFirstResource' . $suffix;
        $targetShort = 'TargetSecondResource' . $suffix;
        $namespace = 'Turker\\LaravelApiSpecs\\Tests\\TempAst';
        $filePath = $this->tempDir . '/MultiClass_' . $suffix . '.php';

        $code = <<<PHP
<?php
declare(strict_types=1);
namespace {$namespace};
class {$ignoredShort}
{
    public function toArray(mixed \$request): array
    {
        return ['wrong' => 'ignored'];
    }
}
class {$targetShort}
{
    public function toArray(mixed \$request): array
    {
        return ['right' => 42];
    }
}
PHP;
        file_put_contents($filePath, $code);
        require_once $filePath;

        $parser = new ResourceParser();

        $schema = $parser->parse($namespace . '\\' . $targetShort);

        $this->assertSame([
            'type' => 'object',
            'properties' => [
                'right' => ['type' => 'integer'],
            ],
        ], $schema);
    }

    #[Test]
    #[DataProvider('nonParseableResourceProvider')]
    public function parseReturnsNullForNonParseableResources(string $resourceClass): void
    {
        $parser = new ResourceParser();

        $schema = $parser->parse($resourceClass);

        $this->assertNull($schema);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function nonParseableResourceProvider(): array
    {
        return [
            'non-existent class' => ['Turker\\LaravelApiSpecs\\Tests\\Fixtures\\AST\\MissingResource'],
            'class without toArray' => [NoToArrayResource::class],
            'abstract toArray method' => [AbstractToArrayResource::class],
            'empty body without return' => [EmptyBodyToArrayResource::class],
            'non-array return expression' => [NonArrayReturnResource::class],
            'non-array_merge function return' => [OtherFuncReturnResource::class],
            'dynamic function call return' => [DynamicFuncReturnResource::class],
        ];
    }

    #[Test]
    public function parseReturnsNullWhenReflectionReturnsNull(): void
    {
        $parser = new class extends ResourceParser {
            protected function reflectClassIfExists(string $className): ?ReflectionClass
            {
                return null;
            }
        };

        $schema = $parser->parse(FullFeatureResource::class);

        $this->assertNull($schema);
    }

    #[Test]
    public function parseReturnsNullWhenReflectedSourceFileDoesNotExist(): void
    {
        $className = 'EvalResource' . bin2hex(random_bytes(6));
        eval("class {$className} { public function toArray(): array { return ['id' => 1]; } }");

        $parser = new ResourceParser();

        $schema = $parser->parse($className);

        $this->assertNull($schema);
    }

    #[Test]
    public function parseReturnsNullWhenSourceFileHasSyntaxError(): void
    {
        $className = 'SyntaxBrokenResource' . bin2hex(random_bytes(6));
        $filePath = $this->tempDir . '/' . $className . '.php';
        file_put_contents($filePath, "<?php\nclass {$className} { public function toArray(): array { return []; } }\n");
        require_once $filePath;

        file_put_contents($filePath, "<?php\nclass {$className} {");
        $parser = new ResourceParser();

        $schema = $parser->parse($className);

        $this->assertNull($schema);
    }

    #[Test]
    public function parseReturnsNullWhenSourceFileBecomesEmpty(): void
    {
        $className = 'EmptiedResource' . bin2hex(random_bytes(6));
        $filePath = $this->tempDir . '/' . $className . '.php';
        file_put_contents($filePath, "<?php\nclass {$className} { public function toArray(): array { return []; } }\n");
        require_once $filePath;

        file_put_contents($filePath, '');
        $parser = new ResourceParser();

        $schema = $parser->parse($className);

        $this->assertNull($schema);
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $item) {
            if (!$item instanceof SplFileInfo) {
                continue;
            }

            if ($item->isDir()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }

        rmdir($directory);
    }
}
