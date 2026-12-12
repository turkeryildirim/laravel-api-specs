<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Integration;

use Illuminate\Contracts\Routing\Registrar;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Turker\LaravelApiSpecs\Discovery\DiscoveryEngine;
use Turker\LaravelApiSpecs\Schema\OpenApi\OpenApiSpec;
use Turker\LaravelApiSpecs\Schema\Postman\PostmanCollection;
use Turker\LaravelApiSpecs\Tests\Fixtures\Integration\Controllers\PathParameterController;
use Turker\LaravelApiSpecs\Tests\TestCase;

final class PathParameterIntegrationTest extends TestCase
{
    /**
     * @return array<string, array{bool}>
     */
    public static function modeProvider(): array
    {
        return ['auto discovery' => [true], 'explicit' => [false]];
    }

    #[Test]
    #[DataProvider('modeProvider')]
    public function itDocumentsPathParametersAndDeclaresOperationTagsAtTheRoot(bool $autoDiscovery): void
    {
        config(['api-spec.openapi.tags' => []]);
        $router = $this->app->make(Registrar::class);
        $router->get('/api/widgets/{widget}', [PathParameterController::class, 'show']);
        $router->get('/api/parts/{part}', [PathParameterController::class, 'part']);
        $engine = new DiscoveryEngine($router, autoDiscoveryEnabled: $autoDiscovery);

        $spec = (new OpenApiSpec($engine))->build();

        $show = $spec['paths']['/api/widgets/{widget}']['get'];
        $this->assertSame('Show a widget', $show['summary']);
        $this->assertSame('The widget identifier', $show['parameters'][0]['description']);
        $this->assertSame(
            'Part code',
            $spec['paths']['/api/parts/{part}']['get']['parameters'][0]['description'],
        );
        $expectedTags = $autoDiscovery ? [['name' => 'Gadgets'], ['name' => 'PathParameter']] : [['name' => 'Gadgets']];
        $this->assertSame($expectedTags, $spec['tags']);

        $collection = (new PostmanCollection($engine))->build();
        $request = $collection['item'][0]['item'][0]['request'];
        $this->assertSame('The widget identifier', $request['url']['variable'][0]['description']);
    }
}
