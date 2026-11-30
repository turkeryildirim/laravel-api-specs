<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Unit\Discovery;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use stdClass;
use Turker\LaravelApiSpecs\Discovery\ClassFileScanner;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Scanner\AbstractClass;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Scanner\ClassAfterIgnoredTokens;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Scanner\FinalClass;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Scanner\ReadonlyClass;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Scanner\RegularClass;

#[CoversClass(ClassFileScanner::class)]
final class ClassFileScannerTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = sys_get_temp_dir() . '/laravel-api-specs-scanner-' . bin2hex(random_bytes(8));
        mkdir($this->tempDir, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);

        parent::tearDown();
    }

    #[Test]
    public function phpFilesReturnsSortedPhpFilesRecursivelyIgnoringNonPhpFiles(): void
    {
        mkdir($this->tempDir . '/sub/deep', 0777, true);
        $rootFile = $this->tempDir . '/z_root.php';
        $subFile = $this->tempDir . '/sub/a_first.php';
        $deepFile = $this->tempDir . '/sub/deep/m_middle.php';
        file_put_contents($rootFile, "<?php\n");
        file_put_contents($subFile, "<?php\n");
        file_put_contents($deepFile, "<?php\n");
        file_put_contents($this->tempDir . '/readme.txt', 'ignored');
        file_put_contents($this->tempDir . '/sub/config.json', '{}');

        $scanner = new ClassFileScanner();

        $files = $scanner->phpFiles($this->tempDir);

        $expected = [$subFile, $deepFile, $rootFile];
        sort($expected);

        $this->assertSame($expected, $files);
    }

    #[Test]
    public function phpFilesReturnsEmptyArrayForEmptyDirectory(): void
    {
        $scanner = new ClassFileScanner();

        $files = $scanner->phpFiles($this->tempDir);

        $this->assertSame([], $files);
    }

    #[Test]
    public function phpFilesReturnsEmptyArrayForNonExistentDirectory(): void
    {
        $scanner = new ClassFileScanner();

        $files = $scanner->phpFiles($this->tempDir . '/does-not-exist');

        $this->assertSame([], $files);
    }

    /**
     * @param class-string $expectedFqcn
     */
    #[Test]
    #[DataProvider('fixtureClassProvider')]
    public function classFromFileExtractsAutoloadedClassFqcn(string $filename, string $expectedFqcn): void
    {
        $filePath = dirname(__DIR__, 2) . '/Fixtures/Discovery/Scanner/' . $filename;
        $scanner = new ClassFileScanner();

        $resolved = $scanner->classFromFile($filePath);

        $this->assertSame($expectedFqcn, $resolved);
    }

    /**
     * @return array<string, array{0: string, 1: class-string}>
     */
    public static function fixtureClassProvider(): array
    {
        return [
            'regular class' => ['RegularClass.php', RegularClass::class],
            'final class' => ['FinalClass.php', FinalClass::class],
            'readonly class' => ['ReadonlyClass.php', ReadonlyClass::class],
            'abstract class' => ['AbstractClass.php', AbstractClass::class],
            'class after ignored class tokens' => [
                'ClassAfterIgnoredTokens.php',
                ClassAfterIgnoredTokens::class,
            ],
        ];
    }

    #[Test]
    public function classFromFileExtractsClassWithoutNamespace(): void
    {
        $filePath = $this->tempDir . '/GlobalClass.php';
        file_put_contents($filePath, "<?php\nclass stdClass {}\n");
        $scanner = new ClassFileScanner();

        $resolved = $scanner->classFromFile($filePath);

        $this->assertSame(stdClass::class, $resolved);
    }

    #[Test]
    public function classFromFileHandlesBracedGlobalNamespaceBlock(): void
    {
        $filePath = $this->tempDir . '/BracedNamespace.php';
        file_put_contents($filePath, "<?php\nnamespace {\n    class stdClass {}\n}\n");
        $scanner = new ClassFileScanner();

        $resolved = $scanner->classFromFile($filePath);

        $this->assertSame(stdClass::class, $resolved);
    }

    #[Test]
    public function classFromFileReturnsNullForNonExistentFile(): void
    {
        $scanner = new ClassFileScanner();

        $resolved = $scanner->classFromFile($this->tempDir . '/missing.php');

        $this->assertNull($resolved);
    }

    #[Test]
    #[DataProvider('invalidFileContentProvider')]
    public function classFromFileReturnsNullForFilesWithoutLoadableClass(string $content): void
    {
        $filePath = $this->tempDir . '/Invalid.php';
        file_put_contents($filePath, $content);
        $scanner = new ClassFileScanner();

        $resolved = $scanner->classFromFile($filePath);

        $this->assertNull($resolved);
    }

    #[Test]
    public function classFromFileSkipsAnonymousReadonlyClassBeforeNamedClass(): void
    {
        $filePath = $this->tempDir . '/AfterReadonlyAnonymous.php';
        $php = "<?php\n\nnamespace Turker\\LaravelApiSpecs\\Tests\\Fixtures\\Discovery\\Scanner;\n\n"
            . "\$anon = new readonly class {};\n\nclass RegularClass {}\n";
        file_put_contents($filePath, $php);

        $scanner = new ClassFileScanner();
        $resolved = $scanner->classFromFile($filePath);

        $this->assertSame(RegularClass::class, $resolved);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidFileContentProvider(): array
    {
        return [
            'empty file' => [''],
            'only opening tag' => ["<?php\n"],
            'non-existent class' => ["<?php\nnamespace Ghost\\Ns;\nclass NonExistentClass {}\n"],
            'only ignored class expressions' => [
                "<?php\nFoo::class;\n\$a->class;\n\$b?->class;\nnew class {};\nnew readonly class {};\n",
            ],
            'syntax error' => ["<?php\nnamespace ;\nclass {\n"],
            'dangling class keyword at eof' => ['<?php class'],
        ];
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $item) {
            if (!$item instanceof SplFileInfo) {
                continue;
            }

            if ($item->isDir()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }

        rmdir($directory);
    }
}
