<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Unit\Formatters;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;
use Turker\LaravelApiSpecs\Contracts\SpecFormatterInterface;
use Turker\LaravelApiSpecs\Formatters\YamlFormatter;

#[CoversClass(YamlFormatter::class)]
final class YamlFormatterTest extends TestCase
{
    #[Test]
    public function testImplementsSpecFormatterInterface(): void
    {
        $formatter = new YamlFormatter();

        $this->assertInstanceOf(SpecFormatterInterface::class, $formatter);
    }

    #[Test]
    public function testFormatsNestedSpecAsYamlWithTwoSpaceIndentation(): void
    {
        $formatter = new YamlFormatter();
        $spec = [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'Orders API',
                'version' => '1.0.0',
            ],
            'servers' => [
                ['url' => 'https://api.example.com'],
            ],
        ];

        $formatted = $formatter->format($spec);

        $expected = <<<'YAML'
openapi: 3.1.0
info:
  title: 'Orders API'
  version: 1.0.0
servers:
  -
    url: 'https://api.example.com'

YAML;

        $this->assertSame($expected, $formatted);
    }

    #[Test]
    public function testDumpsEmptyArraysAsYamlSequences(): void
    {
        $formatter = new YamlFormatter();

        $this->assertSame('[]', $formatter->format([]));
        $this->assertSame("tags: []\nservers: []\n", $formatter->format(['tags' => [], 'servers' => []]));
    }

    #[Test]
    public function testDumpsStdClassObjectsAsYamlMaps(): void
    {
        $formatter = new YamlFormatter();
        $properties = new stdClass();
        $properties->id = ['type' => 'integer'];
        $emptyObject = new stdClass();

        $formatted = $formatter->format([
            'components' => [
                'schemas' => [
                    'User' => (object) [
                        'type' => 'object',
                        'properties' => $properties,
                    ],
                    'Empty' => $emptyObject,
                ],
            ],
        ]);

        $expected = <<<'YAML'
components:
  schemas:
    User:
      type: object
      properties:
        id:
          type: integer
    Empty: {}

YAML;

        $normalized = str_replace('{  }', '{}', $formatted);
        $this->assertSame($expected, $normalized);
    }

    #[Test]
    public function testReturnsYamlContentType(): void
    {
        $formatter = new YamlFormatter();

        $this->assertSame('application/x-yaml', $formatter->getContentType());
    }

    #[Test]
    public function testReturnsYamlFileExtension(): void
    {
        $formatter = new YamlFormatter();

        $this->assertSame('.yaml', $formatter->getFileExtension());
    }
}
