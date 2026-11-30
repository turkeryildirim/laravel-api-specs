<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Unit\Formatters;

use JsonException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Turker\LaravelApiSpecs\Contracts\SpecFormatterInterface;
use Turker\LaravelApiSpecs\Formatters\JsonFormatter;

#[CoversClass(JsonFormatter::class)]
final class JsonFormatterTest extends TestCase
{
    #[Test]
    public function testImplementsSpecFormatterInterface(): void
    {
        $formatter = new JsonFormatter();

        $this->assertInstanceOf(SpecFormatterInterface::class, $formatter);
    }

    #[Test]
    public function testFormatsSpecWithPrettyPrintUnescapedSlashesAndUnicode(): void
    {
        $formatter = new JsonFormatter();
        $spec = [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'Türkçe API — Café',
                'url' => 'https://api.example.com/v1/users',
            ],
            'tags' => [],
        ];

        $formatted = $formatter->format($spec);

        $expected = <<<'JSON'
{
    "openapi": "3.1.0",
    "info": {
        "title": "Türkçe API — Café",
        "url": "https://api.example.com/v1/users"
    },
    "tags": []
}
JSON;

        $this->assertSame($expected, $formatted);
    }

    #[Test]
    public function testFormatsEmptySpecAsEmptyJsonArray(): void
    {
        $formatter = new JsonFormatter();

        $formatted = $formatter->format([]);

        $this->assertSame('[]', $formatted);
    }

    #[Test]
    public function testThrowsJsonExceptionOnInvalidUtf8Input(): void
    {
        $formatter = new JsonFormatter();

        $this->expectException(JsonException::class);

        $formatter->format(['invalid' => "\xB1\x31"]);
    }

    #[Test]
    public function testThrowsJsonExceptionOnNonFiniteFloatInput(): void
    {
        $formatter = new JsonFormatter();

        $this->expectException(JsonException::class);

        $formatter->format(['invalid' => INF]);
    }

    #[Test]
    public function testReturnsApplicationJsonContentType(): void
    {
        $formatter = new JsonFormatter();

        $this->assertSame('application/json', $formatter->getContentType());
    }

    #[Test]
    public function testReturnsJsonFileExtension(): void
    {
        $formatter = new JsonFormatter();

        $this->assertSame('.json', $formatter->getFileExtension());
    }
}
