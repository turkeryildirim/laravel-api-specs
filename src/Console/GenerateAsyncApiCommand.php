<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Console;

use Illuminate\Console\Command;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Turker\LaravelApiSpecs\Contracts\SpecFormatterInterface;
use Turker\LaravelApiSpecs\Discovery\DiscoveryEngine;
use Turker\LaravelApiSpecs\Formatters\JsonFormatter;
use Turker\LaravelApiSpecs\Formatters\YamlFormatter;
use Turker\LaravelApiSpecs\Schema\AsyncApi\AsyncApiSpec;

/**
 * Generates an AsyncAPI 3.1 specification from the Laravel project.
 */
class GenerateAsyncApiCommand extends Command
{
    /** @var string */
    protected $signature = 'spec:asyncapi
                            {--format=json : Output format (json or yaml)}
                            {--output= : Output file path}';

    /** @var string */
    protected $description = 'Generate AsyncAPI 3.1 specification';

    public function handle(DiscoveryEngine $engine): int
    {
        $formatOption = $this->option('format');
        $formatter = is_string($formatOption) ? $this->resolveFormatter($formatOption) : null;
        if ($formatter === null) {
            $label = is_string($formatOption) ? $formatOption : get_debug_type($formatOption);
            $this->error("Unsupported format: {$label}. Supported formats: json, yaml.");

            return self::FAILURE;
        }

        $spec = (new AsyncApiSpec($engine))->build();
        $content = $formatter->format($spec);

        $outputOption = $this->option('output');
        $outputPath = is_string($outputOption) && $outputOption !== '' ? $outputOption : null;

        if ($outputPath !== null) {
            if (!$this->writeToFile($outputPath, $content)) {
                return self::FAILURE;
            }

            $this->info("AsyncAPI specification written to {$outputPath}");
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

    private function resolveFormatter(string $format): ?SpecFormatterInterface
    {
        return match ($format) {
            'json' => new JsonFormatter(),
            'yaml' => new YamlFormatter(),
            default => null,
        };
    }

    private function writeToFile(string $path, string $content): bool
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            $this->error("Failed to create output directory: {$dir}");

            return false;
        }

        if (file_put_contents($path, $content) === false) {
            $this->error("Failed to write AsyncAPI specification to {$path}");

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
