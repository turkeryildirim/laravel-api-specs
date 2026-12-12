<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Integration\Controllers;

use Turker\LaravelApiSpecs\Attributes\HeaderParameter;
use Turker\LaravelApiSpecs\Attributes\Response;

final class HeaderController
{
    #[HeaderParameter(name: 'X-Request-Id', description: 'Request identifier', required: true, example: 'abc')]
    #[HeaderParameter(name: 'X-Retry', type: 'integer', minimum: 1, example: 2)]
    #[HeaderParameter(name: 'x-retry', example: 3)]
    #[HeaderParameter(name: 'Authorization')]
    #[Response(status: 201, headers: [
        'X-RateLimit' => ['description' => 'Quota', 'schema' => ['type' => 'integer']],
        'x-ratelimit' => ['schema' => ['type' => 'string']],
        'Content-Type' => ['schema' => ['type' => 'string']],
    ])]
    #[Response(status: 204, headers: ['X-Result' => ['schema' => ['type' => 'string']]])]
    #[Response(status: 203, headers: ['0' => ['schema' => ['type' => 'string']]])]
    public function store(): void
    {
    }

    #[HeaderParameter(name: 'X-Only')]
    public function headerOnly(): void
    {
    }
}
