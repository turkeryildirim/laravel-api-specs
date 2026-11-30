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
use Turker\LaravelApiSpecs\Console\GeneratePostmanCommand;
use Turker\LaravelApiSpecs\Discovery\DiscoveryEngine;
use Turker\LaravelApiSpecs\Discovery\RouteDiscovery;
use Turker\LaravelApiSpecs\Report\DiscoveryReport;
use Turker\LaravelApiSpecs\Tests\TestCase;

#[CoversClass(GeneratePostmanCommand::class)]
final class GeneratePostmanCommandTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempDir = sys_get_temp_dir() . '/laravel-api-specs-postman-' . uniqid('', true);
        mkdir($this->tempDir, 0755, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
        parent::tearDown();
    }

    #[Test]
    public function itOutputsPostmanCollectionJsonToStdout(): void
    {
        $this->bindEngine();
        $this->withoutMockingConsoleOutput();

        $exitCode = $this->artisan('spec:postman');
        $decoded = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertSame(
            'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
            $decoded['info']['schema'],
        );
        $this->assertSame('Users', $decoded['item'][0]['name']);
    }

    #[Test]
    public function itWritesPostmanCollectionToNestedDirectoryAndPrintsReportWhenIssuesExist(): void
    {
        $report = (new DiscoveryReport())->addWarning('request_body', 'Missing FormRequest');
        $this->bindEngine($report);
        $outputPath = $this->tempDir . '/postman/v2/collection.json';
        $this->withoutMockingConsoleOutput();

        $exitCode = $this->artisan('spec:postman', ['--output' => $outputPath]);

        $output = Artisan::output();
        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertStringContainsString("Postman collection written to {$outputPath}", $output);
        $this->assertStringContainsString('Discovery Report', $output);
        $this->assertStringContainsString('Missing FormRequest', $output);

        $this->assertFileExists($outputPath);
        $written = file_get_contents($outputPath);
        $this->assertIsString($written);
        $decoded = json_decode($written, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(
            'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
            $decoded['info']['schema'],
        );
    }

    #[Test]
    public function itSucceedsOnStdoutWhenReportHasIssues(): void
    {
        $report = (new DiscoveryReport())->addWarning('response', 'Missing JsonResource');
        $this->bindEngine($report);
        $this->withoutMockingConsoleOutput();

        $exitCode = $this->artisan('spec:postman');

        $this->assertSame(Command::SUCCESS, $exitCode);
    }

    #[Test]
    public function itFailsWhenOutputPathIsUnwritableDirectory(): void
    {
        $this->bindEngine();

        set_error_handler(static fn (): bool => true);
        try {
            $this->artisan('spec:postman', ['--output' => $this->tempDir])
                ->expectsOutputToContain("Failed to write Postman collection to {$this->tempDir}")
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
            $this->artisan('spec:postman', ['--output' => $blockingFile . '/sub/postman.json'])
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
                'uri' => '/api/users',
                'methods' => ['GET'],
                'controller' => 'MissingCtrl',
                'method' => 'index',
                'operation_id' => 'users.index',
                'tags' => ['Users'],
                'parameters' => [],
                'middleware' => [],
                'crud_semantics' => ['success_status' => 200, 'is_collection' => true],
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
