<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Integration\Controllers;

use Turker\LaravelApiSpecs\Attributes\ExcludeRoute;
use Turker\LaravelApiSpecs\Attributes\Operation;
use Turker\LaravelApiSpecs\Attributes\QueryParameter;
use Turker\LaravelApiSpecs\Attributes\Response;
use Turker\LaravelApiSpecs\Tests\Fixtures\Integration\Requests\StoreOrderRequest;
use Turker\LaravelApiSpecs\Tests\Fixtures\Integration\Resources\OrderCollection;
use Turker\LaravelApiSpecs\Tests\Fixtures\Integration\Resources\OrderResource;

class OrderController
{
    /**
     * List customer orders
     *
     * Retrieve a paginated list of customer orders.
     */
    #[QueryParameter(
        name: 'status',
        type: 'string',
        description: 'Filter by order status',
        required: false,
        enum: ['pending', 'confirmed', 'shipped'],
    )]
    #[QueryParameter(
        name: 'per_page',
        type: 'integer',
        description: 'Items per page',
        minimum: 1,
        maximum: 100,
    )]
    public function index(): OrderCollection
    {
        return new OrderCollection([]);
    }

    /**
     * Create order
     */
    #[Operation(id: 'orders.create', tags: ['Orders'])]
    #[Response(status: 201, description: 'Order created', resource: OrderResource::class)]
    #[Response(status: 422, description: 'Validation error')]
    public function store(StoreOrderRequest $request): OrderResource
    {
        return new OrderResource([]);
    }

    /**
     * Show order
     */
    #[Operation(id: 'orders.detail', tags: ['Orders'])]
    public function show(int $id): OrderResource
    {
        return new OrderResource([]);
    }

    /**
     * Delete order
     */
    public function destroy(int $id): void
    {
    }

    /**
     * Internal diagnostics
     *
     * @return array<string, bool>
     */
    #[ExcludeRoute]
    public function internalDiagnostics(): array
    {
        return ['ok' => true];
    }
}
