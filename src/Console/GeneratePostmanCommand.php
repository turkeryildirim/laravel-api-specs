<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Console;

use Illuminate\Console\Command;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Turker\LaravelApiSpecs\Contracts\SpecFormatterInterface;
use Turker\LaravelApiSpecs\Discovery\DiscoveryEngine;
use Turker\LaravelApiSpecs\Formatters\JsonFormatter;
use Turker\LaravelApiSpecs\Schema\Postman\PostmanCollection;

/**
 * Generates a Postman Collection v2.1 specification from the Laravel project.
 */
class GeneratePostmanCommand extends Command
{
    /** @var string */
    protected $signature = 'spec:postman
                            {--output= : Output file path}';

    /** @var string */
    protected $description = 'Generate Postman Collection v2.1';

    public function handle(DiscoveryEngine $engine): int
    {
        $spec = (new PostmanCollection($engine))->build();
        $content = $this->resolveFormatter()->format($spec);

        $outputOption = $this->option('output');
        $outputPath = is_string($outputOption) && $outputOption !== '' ? $outputOption : null;

        if ($outputPath !== null) {
            if (!$this->writeToFile($outputPath, $content)) {
                return self::FAILURE;
            }

            $this->info("Postman collection written to {$outputPath}");
        } else {
            $this->line($content);
        }

        $report = $engine->getReport();
        if ($report->hasIssues()) {
            if ($outputPath !== null) {
                $this->output->write($report->render());
            } else {
                $this->writeErrorOutput($report->render());
            }
        }

        return self::SUCCESS;
    }

    private function resolveFormatter(): SpecFormatterInterface
    {
        return new JsonFormatter();
    }

    private function writeToFile(string $path, string $content): bool
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            $this->error("Failed to create output directory: {$dir}");

            return false;
        }

        if (file_put_contents($path, $content) === false) {
            $this->error("Failed to write Postman collection to {$path}");

            return false;
        }

        return true;
    }

    private function writeErrorOutput(string $content): void
    {
        $rawOutput = $this->getOutput()->getOutput();
        if ($rawOutput instanceof ConsoleOutputInterface) {
            $rawOutput->getErrorOutput()->write($content);
        }
    }
}
