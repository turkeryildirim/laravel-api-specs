<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Discovery;

use FilesystemIterator;
use PhpToken;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

class ClassFileScanner
{
    /**
     * @return list<string>
     */
    public function phpFiles(string $directory): array
    {
        if (!is_dir($directory)) {
            return [];
        }

        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo || !$file->isFile()) {
                continue;
            }

            if ($file->getExtension() !== 'php') {
                continue;
            }

            $files[] = $file->getPathname();
        }

        sort($files);

        return $files;
    }

    /**
     * @return class-string|null
     */
    public function classFromFile(string $filePath): ?string
    {
        if (!is_file($filePath)) {
            return null;
        }

        $content = file_get_contents($filePath);
        if ($content === false) {
            return null;
        }

        $tokens = array_values(
            array_filter(
                PhpToken::tokenize($content),
                static fn (PhpToken $token): bool => !$token->isIgnorable(),
            )
        );

        $namespace = '';
        $className = null;
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];

            if ($token->is(T_NAMESPACE)) {
                $next = $tokens[$i + 1] ?? null;
                $namespace = ($next !== null && $next->is([T_NAME_QUALIFIED, T_STRING]))
                    ? $next->text
                    : '';

                continue;
            }

            if (!$token->is(T_CLASS)) {
                continue;
            }

            $prev = $tokens[$i - 1] ?? null;
            $prevPrev = $tokens[$i - 2] ?? null;

            // Skip ::class, ->class, ?->class, and anonymous `new [readonly] class` expressions.
            if ($prev !== null && $prev->is([T_DOUBLE_COLON, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_NEW])) {
                continue;
            }

            if ($prev !== null && $prev->is(T_READONLY) && $prevPrev !== null && $prevPrev->is(T_NEW)) {
                continue;
            }

            $next = $tokens[$i + 1] ?? null;
            if ($next !== null && $next->is(T_STRING)) {
                $className = $next->text;
                break;
            }
        }

        if ($className === null) {
            return null;
        }

        $fqcn = $namespace !== '' ? $namespace . '\\' . $className : $className;

        return class_exists($fqcn) ? $fqcn : null;
    }
}
