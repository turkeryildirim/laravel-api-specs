<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Unit\Formatters;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Yaml\Yaml;
use Turker\LaravelApiSpecs\Contracts\SpecFormatterInterface;
use Turker\LaravelApiSpecs\Formatters\JsonFormatter;
use Turker\LaravelApiSpecs\Formatters\YamlFormatter;

#[CoversClass(YamlFormatter::class)]
final class YamlFormatterTest extends TestCase
{
    #[Test]
    public function testQuotesNumericMappingKeysAndPreservesSequences(): void
    {
        $spec = [
            'openapi' => '3.1.0',
            'paths' => ['/items' => ['get' => ['responses' => [
                200 => ['description' => 'OK'],
                404 => ['description' => 'Missing'],
                '2XX' => ['description' => 'Success'],
                'default' => ['description' => 'Error'],
            ]]]],
            'values' => [200, 404],
            'emptyList' => [],
            'emptyMap' => new stdClass(),
        ];

        $yaml = (new YamlFormatter())->format($spec);
        $this->assertStringContainsString("'200':", $yaml);
        $this->assertStringContainsString("'404':", $yaml);
        $this->assertStringContainsString('- 200', $yaml);
        $this->assertStringContainsString('emptyList: []', $yaml);
        $this->assertMatchesRegularExpression('/emptyMap: \{\s*\}/', $yaml);
        $parsed = Yaml::parse($yaml, Yaml::PARSE_OBJECT_FOR_MAP);
        $this->assertSame('OK', $parsed->paths->{'/items'}->get->responses->{'200'}->description);
        $this->assertSame([200, 404], $parsed->values);
        $this->assertInstanceOf(stdClass::class, $parsed->emptyMap);
    }

    #[Test]
    public function testQuotesAsyncApiNumericKeysAndPreservesJsonOutput(): void
    {
        $spec = [
            'asyncapi' => '3.1.0',
            'channels' => (object) ['0' => ['address' => 'orders']],
            'messages' => ['true' => ['payload' => ['$ref' => '#/components/schemas/01']]],
        ];
        $formatter = new YamlFormatter();
        $before = (new JsonFormatter())->format($spec);

        $yaml = $formatter->format($spec);

        $this->assertStringContainsString("'0':", $yaml);
        $this->assertStringContainsString("'true':", $yaml);
        $this->assertStringContainsString("'#/components/schemas/01'", $yaml);
        $this->assertSame($before, (new JsonFormatter())->format($spec));
        $parsed = Yaml::parse($yaml, Yaml::PARSE_OBJECT_FOR_MAP);
        $this->assertSame('orders', $parsed->channels->{'0'}->address);
    }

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
