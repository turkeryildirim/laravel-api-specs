<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Contracts;

interface SpecFormatterInterface
{
    /**
     * @param array<string, mixed> $spec
     */
    public function format(array $spec): string;

    public function getContentType(): string;

    public function getFileExtension(): string;
}
