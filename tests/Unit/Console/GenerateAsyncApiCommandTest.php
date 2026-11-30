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
use Turker\LaravelApiSpecs\Console\GenerateAsyncApiCommand;
use Turker\LaravelApiSpecs\Discovery\DiscoveryEngine;
use Turker\LaravelApiSpecs\Discovery\EventDiscovery;
use Turker\LaravelApiSpecs\Report\DiscoveryReport;
use Turker\LaravelApiSpecs\Tests\TestCase;

#[CoversClass(GenerateAsyncApiCommand::class)]
final class GenerateAsyncApiCommandTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempDir = sys_get_temp_dir() . '/laravel-api-specs-asyncapi-' . uniqid('', true);
        mkdir($this->tempDir, 0755, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
        parent::tearDown();
    }

    #[Test]
    public function itOutputsAsyncApiJsonToStdout(): void
    {
        $this->bindEngine();
        $this->withoutMockingConsoleOutput();

        $exitCode = $this->artisan('spec:asyncapi');
        $decoded = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertSame('3.1.0', $decoded['asyncapi']);
        $this->assertArrayHasKey('userRegistered', $decoded['channels']);
    }

    #[Test]
    public function itOutputsAsyncApiYamlToStdout(): void
    {
        $this->bindEngine();
        $this->withoutMockingConsoleOutput();

        $exitCode = $this->artisan('spec:asyncapi', ['--format' => 'yaml']);
        $parsed = Yaml::parse(Artisan::output());

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertSame('3.1.0', $parsed['asyncapi']);
        $this->assertArrayHasKey('userRegistered', $parsed['channels']);
    }

    #[Test]
    public function itWritesAsyncApiFileToNestedDirectoryAndPrintsReportWhenIssuesExist(): void
    {
        $report = (new DiscoveryReport())->addWarning('asyncapi', 'Invalid AsyncApiChannel action');
        $this->bindEngine($report);
        $outputPath = $this->tempDir . '/events/v1/asyncapi.json';
        $this->withoutMockingConsoleOutput();

        $exitCode = $this->artisan('spec:asyncapi', [
            '--format' => 'json',
            '--output' => $outputPath,
        ]);

        $output = Artisan::output();
        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertStringContainsString("AsyncAPI specification written to {$outputPath}", $output);
        $this->assertStringContainsString('Discovery Report', $output);
        $this->assertStringContainsString('Invalid AsyncApiChannel action', $output);

        $this->assertFileExists($outputPath);
        $written = file_get_contents($outputPath);
        $this->assertIsString($written);
        $decoded = json_decode($written, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('3.1.0', $decoded['asyncapi']);
    }

    #[Test]
    public function itSucceedsOnStdoutWhenReportHasIssues(): void
    {
        $report = (new DiscoveryReport())->addWarning('asyncapi', 'Reflection failed');
        $this->bindEngine($report);
        $this->withoutMockingConsoleOutput();

        $exitCode = $this->artisan('spec:asyncapi');

        $this->assertSame(Command::SUCCESS, $exitCode);
    }

    #[Test]
    public function itFailsOnInvalidFormat(): void
    {
        $this->artisan('spec:asyncapi', ['--format' => 'csv'])
            ->expectsOutputToContain('Unsupported format: csv. Supported formats: json, yaml.')
            ->assertExitCode(Command::FAILURE);
    }

    #[Test]
    public function itFailsWhenOutputPathIsUnwritableDirectory(): void
    {
        $this->bindEngine();

        set_error_handler(static fn (): bool => true);
        try {
            $this->artisan('spec:asyncapi', ['--output' => $this->tempDir])
                ->expectsOutputToContain("Failed to write AsyncAPI specification to {$this->tempDir}")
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
            $this->artisan('spec:asyncapi', ['--output' => $blockingFile . '/sub/asyncapi.json'])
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

        $eventDiscovery = $this->createStub(EventDiscovery::class);
        $eventDiscovery->method('discover')->willReturn([
            'userRegistered' => [
                'address' => 'users.registered',
                'action' => 'send',
                'messages' => [
                    'userRegisteredMessage' => ['summary' => 'User registered', 'payload' => ['type' => 'object']],
                ],
            ],
        ]);

        $engine = new DiscoveryEngine(
            router: $router,
            autoDiscoveryEnabled: false,
            scanConfig: ['events' => [], 'observers' => []],
            report: $report,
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
