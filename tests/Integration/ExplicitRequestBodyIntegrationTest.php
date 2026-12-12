<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Integration;

use Illuminate\Contracts\Routing\Registrar;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Yaml\Yaml;
use Turker\LaravelApiSpecs\Tests\Fixtures\Integration\Controllers\ExplicitBodyController;
use Turker\LaravelApiSpecs\Tests\TestCase;

final class ExplicitRequestBodyIntegrationTest extends TestCase
{
    #[Test]
    public function itSerializesEmptyMediaAndSchemaMapsAsObjects(): void
    {
        config()->set('api-spec.auto_discovery', false);
        $router = $this->app->make(Registrar::class);
        $router->post('/api/empty-body', [ExplicitBodyController::class, 'emptyMaps']);
        $this->withoutMockingConsoleOutput();

        $this->artisan('spec:openapi', ['--format' => 'json']);
        $json = json_decode(Artisan::output(), false, 512, JSON_THROW_ON_ERROR);
        $content = $json->paths->{'/api/empty-body'}->post->requestBody->content;
        $this->assertInstanceOf(\stdClass::class, $content->{'application/json'}->schema);
        $this->assertInstanceOf(\stdClass::class, $content->{'application/xml'});

        $this->artisan('spec:openapi', ['--format' => 'yaml']);
        $yaml = Artisan::output();
        $this->assertMatchesRegularExpression('/schema: \{\s*\}/', $yaml);
        $this->assertMatchesRegularExpression('/application\/xml: \{\s*\}/', $yaml);
    }

    #[Test]
    #[DataProvider('outputModes')]
    public function itGeneratesExplicitBodyInBothDiscoveryModes(bool $autoDiscovery, string $format): void
    {
        config()->set('api-spec.auto_discovery', $autoDiscovery);
        config()->set('api-spec.scan', ['models' => [], 'resources' => [], 'events' => [], 'observers' => []]);
        config()->set('api-spec.openapi.components.schemas.CreateItem', [
            'type' => 'object',
            'properties' => ['title' => ['type' => 'string']],
        ]);

        /** @var Router $router */
        $router = $this->app->make(Registrar::class);
        $router->post('/api/explicit-body', [ExplicitBodyController::class, 'store']);
        $this->withoutMockingConsoleOutput();

        $exitCode = $this->artisan('spec:openapi', ['--format' => $format]);
        $raw = Artisan::output();
        $spec = $format === 'json' ? json_decode($raw, true, 512, JSON_THROW_ON_ERROR) : Yaml::parse($raw);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $body = $spec['paths']['/api/explicit-body']['post']['requestBody'];
        $this->assertTrue($body['required']);
        $this->assertSame('Explicit item body', $body['description']);
        $this->assertSame(['application/json', 'application/xml'], array_keys($body['content']));
        $this->assertSame(['type' => 'string'], $body['content']['application/xml']['schema']);
        $schema = $body['content']['application/json']['schema'];
        $this->assertSame(['$ref' => '#/components/schemas/CreateItem'], $schema['oneOf'][0]);
        $this->assertSame(['$ref' => '#/components/schemas/CreateItem'], $schema['oneOf'][1]['allOf'][0]);
        $this->assertSame(
            ['type' => 'integer'],
            $schema['oneOf'][1]['allOf'][1]['properties']['quantity'],
        );
        $this->assertArrayNotHasKey('properties', $schema);
        $this->assertSame('object', $spec['components']['schemas']['CreateItem']['type']);
    }

    /**
     * @return array<string, array{bool, string}>
     */
    public static function outputModes(): array
    {
        return [
            'automatic JSON' => [true, 'json'],
            'automatic YAML' => [true, 'yaml'],
            'explicit JSON' => [false, 'json'],
            'explicit YAML' => [false, 'yaml'],
        ];
    }
}
