<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Schemas;

use Turker\LaravelApiSpecs\Attributes\ApiResponse;
use Turker\LaravelApiSpecs\Attributes\DefineSchema;
use Turker\LaravelApiSpecs\Attributes\Response;
use Turker\LaravelApiSpecs\Attributes\SchemaField;

class SchemaController
{
    #[ApiResponse(ref: 'success', description: 'Order summary', data: 'OrderSummary')]
    public function showOrderSummary(): void
    {
    }

    #[DefineSchema(name: 'InlinePing', description: 'Inline ping payload')]
    #[SchemaField(name: 'message', type: 'string', required: true, example: 'pong')]
    #[ApiResponse(ref: 'success', description: 'Wrapped ping', data: 'InlinePing')]
    public function ping(): void
    {
    }

    #[ApiResponse(
        ref: 'error',
        description: 'Validation failed',
        status: 422,
        message: 'string',
        data: null,
    )]
    public function store(): void
    {
    }

    #[ApiResponse(ref: 'success', data: 'Address')]
    #[Response(status: 200, description: 'From Response', schema: 'Address')]
    public function precedence(): void
    {
    }

    #[ApiResponse(ref: 'success', data: [User::class])]
    public function listUsers(): void
    {
    }

    #[ApiResponse(ref: 'success', data: ['merge' => [User::class, 'AuditMeta']])]
    public function userWithStats(): void
    {
    }

    #[ApiResponse(
        ref: 'success',
        status: 201,
        message: 'Kullanıcı başarıyla oluşturuldu',
        data: User::class,
    )]
    public function createUser(): void
    {
    }

    #[ApiResponse(
        ref: 'error',
        status: 404,
        code: 'USER_NOT_FOUND',
        message: 'Kullanıcı bulunamadı',
    )]
    public function notFound(): void
    {
    }

    #[ApiResponse(ref: 'raw')]
    public function rawPayload(): void
    {
    }

    #[ApiResponse(data: User::class)]
    public function missingRef(): void
    {
    }

    public function getUser(int $id)
    {
        return response()->success(User::findOrFail($id));
    }

    public function listUsersAutomatically()
    {
        return response()->success(User::all());
    }
}
