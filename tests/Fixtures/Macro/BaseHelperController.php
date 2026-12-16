<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Macro;

use Illuminate\Http\JsonResponse;

abstract class BaseHelperController
{
    protected function inherited(): JsonResponse
    {
        return response()->success(['inherited' => true]);
    }
}
