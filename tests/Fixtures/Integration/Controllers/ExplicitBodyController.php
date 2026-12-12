<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Integration\Controllers;

use Turker\LaravelApiSpecs\Attributes\RequestBody;
use Turker\LaravelApiSpecs\Tests\Fixtures\Engine\StoreItemRequest;

final class ExplicitBodyController
{
    #[RequestBody(
        content: [
            'application/json' => ['schema' => ['oneOf' => [
                ['$ref' => '#/components/schemas/CreateItem'],
                ['allOf' => [
                    ['$ref' => '#/components/schemas/CreateItem'],
                    ['type' => 'object', 'properties' => ['quantity' => ['type' => 'integer']]],
                ]],
            ]]],
            'application/xml' => ['schema' => ['type' => 'string']],
        ],
        required: true,
        description: 'Explicit item body',
    )]
    public function store(StoreItemRequest $request): void
    {
    }

    #[RequestBody(content: [
        'application/json' => ['schema' => []],
        'application/xml' => [],
    ])]
    public function emptyMaps(): void
    {
    }
}
