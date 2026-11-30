<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Unit\Console;

use Illuminate\Contracts\Routing\Registrar;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Yaml\Yaml;
use Turker\LaravelApiSpecs\Console\GenerateOpenApiCommand;
use Turker\LaravelApiSpecs\Discovery\DiscoveryEngine;
use Turker\LaravelApiSpecs\Discovery\RouteDiscovery;
use Turker\LaravelApiSpecs\Report\DiscoveryReport;
use Turker\LaravelApiSpecs\Tests\TestCase;

#[CoversClass(GenerateOpenApiCommand::class)]
final class GenerateOpenApiCommandTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempDir = sys_get_temp_dir() . '/laravel-api-specs-openapi-' . uniqid('', true);
        mkdir($this->tempDir, 0755, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
        parent::tearDown();
    }

    #[Test]
    public function itOutputsOpenApiJsonToStdout(): void
    {
        $this->bindEngine();
        $this->withoutMockingConsoleOutput();

        $exitCode = $this->artisan('spec:openapi');
        $decoded = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertSame('3.1.0', $decoded['openapi']);
        $this->assertArrayHasKey('/api/health', $decoded['paths']);
    }

    #[Test]
    public function itOutputsOpenApiYamlToStdout(): void
    {
        $this->bindEngine();
        $this->withoutMockingConsoleOutput();

        $exitCode = $this->artisan('spec:openapi', ['--format' => 'yaml']);
        $parsed = Yaml::parse(Artisan::output());

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertSame('3.1.0', $parsed['openapi']);
        $this->assertArrayHasKey('/api/health', $parsed['paths']);
    }

    #[Test]
    public function itWritesOpenApiFileToNestedDirectoryAndPrintsReportWhenIssuesExist(): void
    {
        $report = (new DiscoveryReport())->addWarning('response', 'No JsonResource return type');
        $this->bindEngine($report);
        $outputPath = $this->tempDir . '/docs/v1/openapi.yaml';
        $this->withoutMockingConsoleOutput();

        $exitCode = $this->artisan('spec:openapi', [
            '--format' => 'yaml',
            '--output' => $outputPath,
        ]);

        $output = Artisan::output();
        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertStringContainsString("OpenAPI specification written to {$outputPath}", $output);
        $this->assertStringContainsString('Discovery Report', $output);
        $this->assertStringContainsString('No JsonResource return type', $output);

        $this->assertFileExists($outputPath);
        $written = file_get_contents($outputPath);
        $this->assertIsString($written);
        $parsed = Yaml::parse($written);
        $this->assertSame('3.1.0', $parsed['openapi']);
    }

    #[Test]
    public function itSucceedsOnStdoutWhenReportHasIssues(): void
    {
        $report = (new DiscoveryReport())->addWarning('routes', 'Skipping closure route');
        $this->bindEngine($report);
        $this->withoutMockingConsoleOutput();

        $exitCode = $this->artisan('spec:openapi');

        $this->assertSame(Command::SUCCESS, $exitCode);
    }

    #[Test]
    public function itFailsOnInvalidFormat(): void
    {
        $this->artisan('spec:openapi', ['--format' => 'toml'])
            ->expectsOutputToContain('Unsupported format: toml. Supported formats: json, yaml.')
            ->assertExitCode(Command::FAILURE);
    }

    #[Test]
    public function itFailsWhenOutputPathIsUnwritableDirectory(): void
    {
        $this->bindEngine();

        set_error_handler(static fn (): bool => true);
        try {
            $this->artisan('spec:openapi', ['--output' => $this->tempDir])
                ->expectsOutputToContain("Failed to write OpenAPI specification to {$this->tempDir}")
                ->assertExitCode(Command::FAILURE);
        } finally {
            restore_error_handler();
        }
    }

    #[Test]
    public function itFailsWhenOutputDirectoryCreationFails(): void
    {
        $this->bindEngine();
        $blockingFile = $this->tempDir . '/blocker';
        file_put_contents($blockingFile, 'locked');

        set_error_handler(static fn (): bool => true);
        try {
            $this->artisan('spec:openapi', ['--output' => $blockingFile . '/sub/openapi.json'])
                ->expectsOutputToContain('Failed to create output directory:')
                ->assertExitCode(Command::FAILURE);
        } finally {
            restore_error_handler();
        }
    }

    private function bindEngine(?DiscoveryReport $report = null): void
    {
        $report ??= new DiscoveryReport();
        $router = $this->createStub(Registrar::class);

        $routeDiscovery = $this->createStub(RouteDiscovery::class);
        $routeDiscovery->method('discover')->willReturn([
            [
                'uri' => '/api/health',
                'methods' => ['GET'],
                'controller' => 'MissingCtrl',
                'method' => 'health',
                'operation_id' => 'health.check',
                'tags' => ['System'],
                'parameters' => [],
                'middleware' => [],
                'crud_semantics' => ['success_status' => 200, 'is_collection' => false],
            ],
        ]);

        $engine = new DiscoveryEngine(
            router: $router,
            autoDiscoveryEnabled: false,
            scanConfig: ['models' => [], 'resources' => []],
            report: $report,
            routeDiscovery: $routeDiscovery,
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
