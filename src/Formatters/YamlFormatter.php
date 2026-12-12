<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Formatters;

use Symfony\Component\Yaml\Yaml;
use Turker\LaravelApiSpecs\Contracts\SpecFormatterInterface;

class YamlFormatter implements SpecFormatterInterface
{
    /**
     * @param array<string, mixed> $spec
     */
    public function format(array $spec): string
    {
        return Yaml::dump(
            $spec,
            20,
            2,
            Yaml::DUMP_OBJECT_AS_MAP | Yaml::DUMP_EMPTY_ARRAY_AS_SEQUENCE | Yaml::DUMP_NUMERIC_KEY_AS_STRING,
        );
    }

    public function getContentType(): string
    {
        return 'application/x-yaml';
    }

    public function getFileExtension(): string
    {
        return '.yaml';
    }
}
