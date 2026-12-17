<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Schemas;

use Turker\LaravelApiSpecs\Attributes\ApiResponse;

#[ApiResponse(
    name: 'success',
    status: 200,
    message: null,
    data: 'any',
)]
#[ApiResponse(
    name: 'error',
    description: 'Error',
    status: 'integer',
    code: 'string',
    message: 'string',
    data: null,
)]
#[ApiResponse(
    name: 'raw',
    data: 'any',
    meta: 'any',
)]
class ResponseTemplates
{
}
