<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Engine;

use Turker\LaravelApiSpecs\Attributes\Operation;
use Turker\LaravelApiSpecs\Attributes\QueryParameter;
use Turker\LaravelApiSpecs\Attributes\Response;

class ItemController
{
    /**
     * List items
     *
     * Paginated list of items.
     */
    #[QueryParameter(name: 'page', type: 'integer', description: 'Page number', minimum: 1)]
    #[QueryParameter(name: 'search', type: 'string', required: false)]
    public function index(): ItemCollection
    {
        return new ItemCollection([]);
    }

    /**
     * Show item
     *
     * @deprecated
     */
    #[Operation(id: 'items.detail', tags: ['Catalog'], deprecated: true)]
    public function show(int $id): ItemResource
    {
        return new ItemResource([]);
    }

    public function store(StoreItemRequest $request): ItemResource
    {
        return new ItemResource([]);
    }

    public function update(StoreItemRequest $request, int $id): ItemResource
    {
        return new ItemResource([]);
    }

    public function destroy(int $id): void
    {
    }

    #[Response(status: 200, description: 'Soft deleted', schema: 'DeleteResult')]
    public function destroyWithResponse(int $id): void
    {
    }

    #[Response(status: 201, description: 'Created via attribute', resource: ItemResource::class)]
    #[Response(status: 422, description: '')]
    public function explicitResource(): void
    {
    }

    #[Response(
        status: 200,
        description: 'Custom override',
        schemaOverride: ['type' => 'object', 'properties' => ['ok' => ['type' => 'boolean']]],
    )]
    public function explicitOverride(): void
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function plainPost(): array
    {
        return [];
    }

    public function wrappedResource(): WrappedEmptyResource
    {
        return new WrappedEmptyResource([]);
    }

    public function unparseableResource(): UnparseableNoWrapResource
    {
        return new UnparseableNoWrapResource([]);
    }

    public function unparseableCollection(): UnparseableCollection
    {
        return new UnparseableCollection([]);
    }

    public function storeNoRules(NoRulesFormRequest $request): ItemResource
    {
        return new ItemResource([]);
    }

    #[Response(status: 200, description: 'Missing resource', resource: 'App\\Http\\Resources\\MissingResource')]
    public function missingResponseResource(): void
    {
    }
}
