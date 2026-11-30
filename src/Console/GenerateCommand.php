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
use Turker\LaravelApiSpecs\Schema\OpenApi\OpenApiSpec;
use Turker\LaravelApiSpecs\Schema\Postman\PostmanCollection;

/**
 * Generates an OpenAPI, AsyncAPI, or Postman specification from the Laravel project.
 */
class GenerateCommand extends Command
{
    /** @var string */
    protected $signature = 'spec:generate
                            {--format=json : Output format (json or yaml)}
                            {--output= : Output file path}
                            {--type=openapi : Spec type (openapi, asyncapi, postman)}';

    /** @var string */
    protected $description = 'Generate API specification from Laravel project';

    public function handle(DiscoveryEngine $engine): int
    {
        $typeOption = $this->option('type');
        if (!is_string($typeOption) || !in_array($typeOption, ['openapi', 'asyncapi', 'postman'], true)) {
            $label = is_string($typeOption) ? $typeOption : get_debug_type($typeOption);
            $this->error("Unknown spec type: {$label}. Supported types: openapi, asyncapi, postman.");

            return self::FAILURE;
        }

        $formatOption = $this->option('format');
        $formatter = is_string($formatOption) ? $this->resolveFormatter($formatOption) : null;
        if ($formatter === null) {
            $label = is_string($formatOption) ? $formatOption : get_debug_type($formatOption);
            $this->error("Unsupported format: {$label}. Supported formats: json, yaml.");

            return self::FAILURE;
        }

        $spec = $this->buildSpec($engine, $typeOption);
        $content = $formatter->format($spec);

        $outputOption = $this->option('output');
        $outputPath = is_string($outputOption) && $outputOption !== '' ? $outputOption : null;

        if ($outputPath !== null) {
            if (!$this->writeToFile($outputPath, $content)) {
                return self::FAILURE;
            }

            $this->info("Specification written to {$outputPath}");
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

    /**
     * Build the specification array for the validated spec type.
     *
     * @param 'openapi'|'asyncapi'|'postman' $type
     * @return array<string, mixed>
     */
    private function buildSpec(DiscoveryEngine $engine, string $type): array
    {
        return match ($type) {
            'openapi' => (new OpenApiSpec($engine))->build(),
            'asyncapi' => (new AsyncApiSpec($engine))->build(),
            'postman' => (new PostmanCollection($engine))->build(),
        };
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
            $this->error("Failed to write specification to {$path}");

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
