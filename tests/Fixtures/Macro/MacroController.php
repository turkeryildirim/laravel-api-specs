<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Macro;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Response;
use Turker\LaravelApiSpecs\Attributes\Response as ResponseAttribute;
use Turker\LaravelApiSpecs\Tests\Fixtures\Engine\ItemResource;

class MacroController
{
    public function show(int $id): JsonResponse
    {
        if ($id === 0) {
            return response()->error(null, 'error.item.not_found', 404);
        }

        return response()->success(new ItemResource($id), __('success.item.shown'));
    }

    public function index(): JsonResponse
    {
        return response()->success(ItemResource::collection([]));
    }

    public function store(): JsonResponse
    {
        return response()->success(['items' => [], 'total' => 1, 'name' => 'x', 'flag' => true, 'dyn' => $this->x()]);
    }

    public function destroy(): JsonResponse
    {
        return response()->success();
    }

    public function update(): JsonResponse
    {
        return Response::success(['ok' => true]);
    }

    public function failOnly(): JsonResponse
    {
        return response()->error(null, 'error.item.invalid', 422);
    }

    public function dynamicStatus(int $status): JsonResponse
    {
        return response()->error(null, 'error.item.invalid', $status);
    }

    public function twice(bool $flag): JsonResponse
    {
        return $flag ? response()->success(['a' => 1]) : response()->success(['a' => 'text']);
    }

    #[ResponseAttribute(status: 202, description: 'Accepted')]
    public function explicit(): JsonResponse
    {
        return response()->success(['a' => 1]);
    }

    private function x(): int
    {
        return 1;
    }
}
