<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Formatters;

use Turker\LaravelApiSpecs\Contracts\SpecFormatterInterface;

class JsonFormatter implements SpecFormatterInterface
{
    /**
     * @param array<string, mixed> $spec
     */
    public function format(array $spec): string
    {
        return json_encode(
            $spec,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );
    }

    public function getContentType(): string
    {
        return 'application/json';
    }

    public function getFileExtension(): string
    {
        return '.json';
    }
}
