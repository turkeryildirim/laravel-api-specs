<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Controllers;

use Illuminate\Http\JsonResponse;
use Turker\LaravelApiSpecs\Attributes\ExcludeRoute;
use Turker\LaravelApiSpecs\Attributes\Operation;
use Turker\LaravelApiSpecs\Attributes\QueryParameter;
use Turker\LaravelApiSpecs\Attributes\Response;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Requests\StoreItemRequest;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Resources\ItemCollection;
use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Resources\ItemResource;

class ItemController
{
    /**
     * List all items.
     *
     * Returns a paginated collection of items.
     * Supports filtering and sorting.
     */
    public function index(): ItemCollection
    {
        return new ItemCollection([]);
    }

    /**
     * Create a new item.
     */
    public function store(StoreItemRequest $request): ItemResource
    {
        return new ItemResource([]);
    }

    /**
     * Show a single item.
     */
    public function show(int $id): ItemResource|JsonResponse
    {
        return new ItemResource(['id' => $id]);
    }

    /**
     * Update an item.
     */
    public function update(StoreItemRequest $request, string $id): ItemResource
    {
        return new ItemResource(['id' => $id]);
    }

    /**
     * Delete an item.
     */
    public function destroy(int $id): JsonResponse
    {
        return new JsonResponse(null, 204);
    }

    /**
     * Legacy custom action.
     *
     * Detailed first line.
     * Detailed second line.
     *
     * @deprecated Use v2 endpoint instead.
     * @param float $rate
     * @return array<string, mixed>|string
     */
    public function customAction(
        float $rate,
        bool $active,
        string $slug,
        mixed $untyped,
        ?int $optionalId = null,
    ): array|string {
        return [];
    }

    #[Operation(id: 'items.customOperation', tags: ['CustomItems', 'Catalog'], deprecated: true)]
    #[QueryParameter(name: 'search', type: 'string')]
    #[Response(status: 200, description: 'Success')]
    public function attributedMethod(): ItemCollection|array
    {
        return [];
    }

    /**
     * Docblock only method.
     */
    public function docOnlyMethod(): void
    {
    }

    #[QueryParameter(name: 'filter')]
    public function queryParamOnlyMethod(): void
    {
    }

    #[Response(status: 204)]
    public function responseOnlyMethod(): void
    {
    }

    #[ExcludeRoute]
    public function excludedMethod(): void
    {
    }

    /** */
    public function emptyDocMethod()
    {
    }

    public function plainUndocumentedMethod()
    {
    }
}
