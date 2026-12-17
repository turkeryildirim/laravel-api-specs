<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Unit\Discovery;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use RuntimeException;
use stdClass;
use Turker\LaravelApiSpecs\Discovery\ModelDiscovery;
use Turker\LaravelApiSpecs\Report\DiscoveryReport;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Models\AbstractBaseModel;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Models\EmptyModel;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Models\HeuristicsModel;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Models\NotAModel;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Models\Product;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Models\StrictVisibleItem;
use Turker\LaravelApiSpecs\Tests\TestCase;

#[CoversClass(ModelDiscovery::class)]
class ModelDiscoveryTest extends TestCase
{
    private ?string $tempDir = null;

    protected function tearDown(): void
    {
        if ($this->tempDir !== null && is_dir($this->tempDir)) {
            $files = glob($this->tempDir . '/*') ?: [];
            foreach ($files as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            rmdir($this->tempDir);
            $this->tempDir = null;
        }

        parent::tearDown();
    }

    #[Test]
    public function itDiscoversModelFromFillableCastsHiddenAndTimestamps(): void
    {
        $report = new DiscoveryReport();
        $discovery = new ModelDiscovery($report);

        $schema = $discovery->discover(Product::class);

        $this->assertIsArray($schema);
        $this->assertSame('object', $schema['type']);

        /** @var array<string, array<string, mixed>> $props */
        $props = $schema['properties'];
        $this->assertArrayNotHasKey('secret_token', $props);
        $this->assertSame(['type' => 'integer'], $props['id']);
        $this->assertSame(['type' => 'string'], $props['name']);
        $this->assertSame(['type' => 'integer'], $props['quantity_int']);
        $this->assertSame(['type' => 'integer'], $props['quantity_integer']);
        $this->assertSame(['type' => 'integer'], $props['unix_ts']);
        $this->assertSame(['type' => 'number', 'format' => 'real'], $props['weight_real']);
        $this->assertSame(['type' => 'number', 'format' => 'float'], $props['rating_float']);
        $this->assertSame(['type' => 'number', 'format' => 'double'], $props['ratio_double']);
        $this->assertSame(['type' => 'number'], $props['price_decimal']);
        $this->assertSame(['type' => 'boolean'], $props['is_active_bool']);
        $this->assertSame(['type' => 'boolean'], $props['is_featured_boolean']);
        $this->assertSame('array', $props['tags_array']['type']);
        $this->assertInstanceOf(stdClass::class, $props['tags_array']['items']);
        $this->assertSame(['type' => 'object'], $props['meta_json']);
        $this->assertSame(['type' => 'object'], $props['settings_object']);
        $this->assertSame(['type' => 'object'], $props['items_collection']);
        $this->assertSame(['type' => 'string', 'format' => 'date'], $props['release_date']);
        $this->assertSame(['type' => 'string', 'format' => 'date-time'], $props['published_datetime']);
        $this->assertSame(['type' => 'string', 'format' => 'date-time'], $props['custom_dt']);
        $this->assertSame(['type' => 'string', 'format' => 'date-time'], $props['immutable_dt']);
        $this->assertSame(['type' => 'string', 'format' => 'date-time'], $props['immutable_custom_dt']);
        $this->assertSame(['type' => 'string', 'enum' => ['draft', 'published']], $props['status']);
        $this->assertSame(['type' => 'string'], $props['api_secret']);
        $this->assertSame(['type' => 'string', 'format' => 'date-time'], $props['created_at']);
        $this->assertSame(['type' => 'string', 'format' => 'date-time'], $props['updated_at']);
        $this->assertCount(1, $report->getSuccesses());
    }

    #[Test]
    public function itCachesDiscoveredModelSchemaAcrossRepeatedCalls(): void
    {
        $report = new DiscoveryReport();
        $discovery = new ModelDiscovery($report);

        $first = $discovery->discover(StrictVisibleItem::class);
        $second = $discovery->discover(StrictVisibleItem::class);

        $this->assertSame($first, $second);
        $this->assertCount(1, $report->getSuccesses());
    }

    #[Test]
    public function itRespectsVisibleHiddenAndDisabledTimestampsWithoutDuplicatingId(): void
    {
        $report = new DiscoveryReport();
        $discovery = new ModelDiscovery($report);

        $schema = $discovery->discover(StrictVisibleItem::class);

        $this->assertSame([
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer'],
                'title' => ['type' => 'string'],
            ],
        ], $schema);
    }

    /**
     * @param array<string, mixed> $expectedType
     */
    #[Test]
    #[DataProvider('heuristicColumnProvider')]
    public function itMapsColumnNameHeuristicsWhenCastsAreAbsent(
        string $column,
        array $expectedType,
    ): void {
        $report = new DiscoveryReport();
        $discovery = new ModelDiscovery($report);

        $schema = $discovery->discover(HeuristicsModel::class);

        $this->assertIsArray($schema);
        $this->assertSame($expectedType, $schema['properties'][$column]);
    }

    /**
     * @return array<string, array{column: string, expectedType: array<string, string>}>
     */
    public static function heuristicColumnProvider(): array
    {
        return [
            'foreign_id' => ['column' => 'user_id', 'expectedType' => ['type' => 'integer']],
            'published_at' => [
                'column' => 'published_at',
                'expectedType' => ['type' => 'string', 'format' => 'date-time'],
            ],
            'deleted_at' => [
                'column' => 'deleted_at',
                'expectedType' => ['type' => 'string', 'format' => 'date-time'],
            ],
            'suffix_date' => ['column' => 'birth_date', 'expectedType' => ['type' => 'string', 'format' => 'date']],
            'prefix_date' => ['column' => 'date_joined', 'expectedType' => ['type' => 'string', 'format' => 'date']],
            'exact_date' => ['column' => 'date', 'expectedType' => ['type' => 'string', 'format' => 'date']],
            'is_prefix' => ['column' => 'is_verified', 'expectedType' => ['type' => 'boolean']],
            'has_prefix' => ['column' => 'has_access', 'expectedType' => ['type' => 'boolean']],
            'price' => ['column' => 'unit_price', 'expectedType' => ['type' => 'number', 'format' => 'double']],
            'amount' => ['column' => 'discount_amount', 'expectedType' => ['type' => 'number', 'format' => 'double']],
            'total' => ['column' => 'grand_total', 'expectedType' => ['type' => 'number', 'format' => 'double']],
            'exact_count' => ['column' => 'count', 'expectedType' => ['type' => 'integer']],
            'suffix_count' => ['column' => 'view_count', 'expectedType' => ['type' => 'integer']],
            'email' => ['column' => 'email', 'expectedType' => ['type' => 'string', 'format' => 'email']],
            'exact_uuid' => ['column' => 'uuid', 'expectedType' => ['type' => 'string', 'format' => 'uuid']],
            'suffix_uuid' => ['column' => 'external_uuid', 'expectedType' => ['type' => 'string', 'format' => 'uuid']],
            'fallback_string' => ['column' => 'plain_label', 'expectedType' => ['type' => 'string']],
        ];
    }

    #[Test]
    public function itDiscoversColumnsFromSqliteInMemoryDatabaseSchema(): void
    {
        Schema::create('fixture_empty_models', static function (Blueprint $table): void {
            $table->id();
            $table->string('email');
            $table->decimal('price', 8, 2);
            $table->boolean('is_active');
            $table->timestamps();
        });

        try {
            $report = new DiscoveryReport();
            $discovery = new ModelDiscovery($report);

            $schema = $discovery->discover(EmptyModel::class);

            $this->assertSame([
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'email' => ['type' => 'string', 'format' => 'email'],
                    'price' => ['type' => 'number', 'format' => 'double'],
                    'is_active' => ['type' => 'boolean'],
                    'created_at' => ['type' => 'string', 'format' => 'date-time'],
                    'updated_at' => ['type' => 'string', 'format' => 'date-time'],
                ],
            ], $schema);
        } finally {
            Schema::dropIfExists('fixture_empty_models');
        }
    }

    #[Test]
    public function itFallsBackToFillableWhenSchemaListingThrows(): void
    {
        Schema::shouldReceive('getColumnListing')
            ->once()
            ->with('fixture_strict_visible_items')
            ->andThrow(new RuntimeException('Connection failed'));

        $report = new DiscoveryReport();
        $discovery = new ModelDiscovery($report);

        $schema = $discovery->discover(StrictVisibleItem::class);

        $this->assertSame([
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer'],
                'title' => ['type' => 'string'],
            ],
        ], $schema);
    }

    #[Test]
    public function itDiscoversAllConcreteModelsInDirectoryAndSkipsInvalidClasses(): void
    {
        $report = new DiscoveryReport();
        $discovery = new ModelDiscovery($report);

        $models = $discovery->discoverAll([__DIR__ . '/../../Fixtures/Discovery/Models']);

        $this->assertSame(
            ['EmptyModel', 'HeuristicsModel', 'Product', 'StrictVisibleItem'],
            array_keys($models),
        );
    }

    #[Test]
    public function itReturnsEmptyArrayWhenDirectoryDoesNotExist(): void
    {
        $report = new DiscoveryReport();
        $discovery = new ModelDiscovery($report);

        $models = $discovery->discoverAll([__DIR__ . '/non-existent-models-dir']);

        $this->assertSame([], $models);
    }

    #[Test]
    public function itReportsModelsWithTheSameShortName(): void
    {
        $report = new DiscoveryReport();
        $discovery = new ModelDiscovery($report);

        $models = $discovery->discoverAll([__DIR__ . '/../../Fixtures/Discovery/ModelCollisions']);

        $this->assertArrayHasKey('Product', $models);
        $this->assertCount(1, $report->getWarnings());
        $this->assertStringContainsString('multiple models', $report->getWarnings()[0]['message']);
    }

    #[Test]
    #[DataProvider('invalidModelClassProvider')]
    public function itReturnsNullForNonExistentNonModelOrAbstractClass(string $modelClass): void
    {
        $report = new DiscoveryReport();
        $discovery = new ModelDiscovery($report);

        $this->assertNull($discovery->discover($modelClass));
        $this->assertSame([], $report->getSuccesses());
    }

    /**
     * @return array<string, array{modelClass: string}>
     */
    public static function invalidModelClassProvider(): array
    {
        return [
            'non_existent_class' => ['modelClass' => 'Turker\\Missing\\GhostModel'],
            'not_eloquent_model' => ['modelClass' => NotAModel::class],
            'abstract_model' => ['modelClass' => AbstractBaseModel::class],
        ];
    }

    #[Test]
    public function itFallsBackToCastsWhenNoColumnsAreDiscoverable(): void
    {
        $report = new DiscoveryReport();
        $discovery = new ModelDiscovery($report);

        $schema = $discovery->discover(EmptyModel::class);

        $this->assertSame([
            'type' => 'object',
            'properties' => ['id' => ['type' => 'integer']],
        ], $schema);
        $this->assertSame([
            [
                'type' => 'success',
                'category' => 'model',
                'message' => 'EmptyModel schema generated (1 properties)',
            ],
        ], $report->getSuccesses());
    }

    #[Test]
    public function itSkipsUnloadedClassFilesDuringDirectoryScan(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/api-spec-model-test-' . bin2hex(random_bytes(4));
        mkdir($this->tempDir, 0777, true);
        file_put_contents(
            $this->tempDir . '/UnloadedModel.php',
            "<?php\nnamespace Unloaded\\Models;\n"
            . "class UnloadedModel extends \\Illuminate\\Database\\Eloquent\\Model {}\n",
        );

        $report = new DiscoveryReport();
        $discovery = new ModelDiscovery($report);

        $models = $discovery->discoverAll([$this->tempDir]);

        $this->assertSame([], $models);
    }

    #[Test]
    public function itLogsWarningAndReturnsNullWhenReflectionFailsOrThrows(): void
    {
        $report = new DiscoveryReport();
        $discovery = new class ($report) extends ModelDiscovery {
            protected function reflectClassIfExists(string $className): ?ReflectionClass
            {
                throw new RuntimeException('Simulated reflection error');
            }
        };

        $result = $discovery->discover(Product::class);

        $this->assertNull($result);
        $this->assertSame([
            [
                'type' => 'warning',
                'category' => 'model',
                'message' => 'Could not analyze ' . Product::class . ': Simulated reflection error',
            ],
        ], $report->getWarnings());
    }
}
