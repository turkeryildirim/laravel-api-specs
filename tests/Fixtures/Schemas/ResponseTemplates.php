<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Schemas;

use Turker\LaravelApiSpecs\Attributes\ApiResponse;

#[ApiResponse(
    name: 'success',
    httpCode: 200,
    status: 200,
    message: null,
    data: 'any',
)]
#[ApiResponse(
    name: 'error',
    httpCode: 400,
    status: 'integer',
    code: 'string',
    message: 'string',
    data: null,
)]
#[ApiResponse(
    name: 'raw',
    httpCode: 200,
    data: 'any',
    meta: 'any',
)]
class ResponseTemplates
{
}
