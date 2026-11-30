<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Unit\Console;

use Illuminate\Contracts\Routing\Registrar;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Yaml\Yaml;
use Turker\LaravelApiSpecs\Console\GenerateCommand;
use Turker\LaravelApiSpecs\Discovery\DiscoveryEngine;
use Turker\LaravelApiSpecs\Discovery\EventDiscovery;
use Turker\LaravelApiSpecs\Discovery\RouteDiscovery;
use Turker\LaravelApiSpecs\Report\DiscoveryReport;
use Turker\LaravelApiSpecs\Tests\TestCase;

#[CoversClass(GenerateCommand::class)]
final class GenerateCommandTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempDir = sys_get_temp_dir() . '/laravel-api-specs-gen-' . uniqid('', true);
        mkdir($this->tempDir, 0755, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
        parent::tearDown();
    }

    #[Test]
    public function itOutputsOpenApiJsonToStdoutByDefault(): void
    {
        $this->bindEngineWithSampleData();
        $this->withoutMockingConsoleOutput();

        $exitCode = $this->artisan('spec:generate');
        $decoded = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertSame('3.1.0', $decoded['openapi']);
        $this->assertArrayHasKey('/api/ping', $decoded['paths']);
    }

    #[Test]
    #[DataProvider('typeAndFormatStdoutProvider')]
    public function itOutputsSupportedSpecTypesAndFormatsToStdout(
        string $type,
        string $format,
        string $expectedTopKey,
        string $expectedVersion,
    ): void {
        $this->bindEngineWithSampleData();
        $this->withoutMockingConsoleOutput();

        $exitCode = $this->artisan('spec:generate', [
            '--type' => $type,
            '--format' => $format,
        ]);

        $raw = Artisan::output();
        $parsed = $format === 'yaml'
            ? Yaml::parse($raw)
            : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertSame($expectedVersion, $parsed[$expectedTopKey]);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
     */
    public static function typeAndFormatStdoutProvider(): array
    {
        return [
            'openapi yaml' => ['openapi', 'yaml', 'openapi', '3.1.0'],
            'asyncapi json' => ['asyncapi', 'json', 'asyncapi', '3.1.0'],
            'asyncapi yaml' => ['asyncapi', 'yaml', 'asyncapi', '3.1.0'],
        ];
    }

    #[Test]
    public function itOutputsPostmanCollectionToStdout(): void
    {
        $this->bindEngineWithSampleData();
        $this->withoutMockingConsoleOutput();

        $exitCode = $this->artisan('spec:generate', ['--type' => 'postman']);
        $decoded = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertSame(
            'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
            $decoded['info']['schema'],
        );
    }

    #[Test]
    public function itWritesSpecToNestedOutputPathAndRendersReportWhenIssuesExist(): void
    {
        $report = (new DiscoveryReport())->addWarning('request_body', 'Missing FormRequest on POST /api/ping');
        $this->bindEngineWithSampleData($report);
        $outputPath = $this->tempDir . '/nested/dir/openapi.json';
        $this->withoutMockingConsoleOutput();

        $exitCode = $this->artisan('spec:generate', [
            '--type' => 'openapi',
            '--format' => 'json',
            '--output' => $outputPath,
        ]);

        $output = Artisan::output();
        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertStringContainsString("Specification written to {$outputPath}", $output);
        $this->assertStringContainsString('Discovery Report', $output);
        $this->assertStringContainsString('Missing FormRequest on POST /api/ping', $output);

        $this->assertFileExists($outputPath);
        $written = file_get_contents($outputPath);
        $this->assertIsString($written);
        $decoded = json_decode($written, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('3.1.0', $decoded['openapi']);
    }

    #[Test]
    public function itOutputsStdoutCleanlyWhenReportHasIssues(): void
    {
        $report = (new DiscoveryReport())->addWarning('response', 'No JsonResource return type');
        $this->bindEngineWithSampleData($report);
        $this->withoutMockingConsoleOutput();

        $exitCode = $this->artisan('spec:generate', ['--type' => 'openapi']);

        $this->assertSame(Command::SUCCESS, $exitCode);
    }

    #[Test]
    public function itFailsOnInvalidType(): void
    {
        $this->artisan('spec:generate', ['--type' => 'graphql'])
            ->expectsOutputToContain('Unknown spec type: graphql. Supported types: openapi, asyncapi, postman.')
            ->assertExitCode(Command::FAILURE);
    }

    #[Test]
    public function itFailsOnInvalidFormat(): void
    {
        $this->artisan('spec:generate', ['--format' => 'xml'])
            ->expectsOutputToContain('Unsupported format: xml. Supported formats: json, yaml.')
            ->assertExitCode(Command::FAILURE);
    }

    #[Test]
    public function itFailsWhenOutputPathIsADirectory(): void
    {
        $this->bindEngineWithSampleData();

        set_error_handler(static fn (): bool => true);
        try {
            $this->artisan('spec:generate', ['--output' => $this->tempDir])
                ->expectsOutputToContain("Failed to write specification to {$this->tempDir}")
                ->assertExitCode(Command::FAILURE);
        } finally {
            restore_error_handler();
        }
    }

    #[Test]
    public function itFailsWhenOutputParentDirectoryCannotBeCreated(): void
    {
        $this->bindEngineWithSampleData();
        $blockingFile = $this->tempDir . '/blocker';
        file_put_contents($blockingFile, 'locked');
        $outputPath = $blockingFile . '/nested/spec.json';

        set_error_handler(static fn (): bool => true);
        try {
            $this->artisan('spec:generate', ['--output' => $outputPath])
                ->expectsOutputToContain('Failed to create output directory:')
                ->assertExitCode(Command::FAILURE);
        } finally {
            restore_error_handler();
        }
    }

    private function bindEngineWithSampleData(?DiscoveryReport $report = null): void
    {
        $report ??= new DiscoveryReport();
        $router = $this->createStub(Registrar::class);

        $routeDiscovery = $this->createStub(RouteDiscovery::class);
        $routeDiscovery->method('discover')->willReturn([
            [
                'uri' => '/api/ping',
                'methods' => ['GET'],
                'controller' => 'MissingCtrl',
                'method' => 'ping',
                'operation_id' => 'ping.check',
                'tags' => ['System'],
                'parameters' => [],
                'middleware' => [],
                'crud_semantics' => ['success_status' => 200, 'is_collection' => false],
            ],
        ]);

        $eventDiscovery = $this->createStub(EventDiscovery::class);
        $eventDiscovery->method('discover')->willReturn([
            'pingEvent' => [
                'address' => 'system.ping',
                'action' => 'send',
                'messages' => [
                    'pingEventMessage' => ['summary' => 'Ping event', 'payload' => ['type' => 'object']],
                ],
            ],
        ]);

        $engine = new DiscoveryEngine(
            router: $router,
            autoDiscoveryEnabled: false,
            scanConfig: ['models' => [], 'resources' => [], 'events' => [], 'observers' => []],
            report: $report,
            routeDiscovery: $routeDiscovery,
            eventDiscovery: $eventDiscovery,
        );

        $this->app->instance(DiscoveryEngine::class, $engine);
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        /** @var SplFileInfo $item */
        foreach ($iterator as $item) {
            if ($item->isDir()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }

        rmdir($dir);
    }
}
