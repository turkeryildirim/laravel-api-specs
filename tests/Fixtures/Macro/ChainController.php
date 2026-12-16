<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Macro;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Turker\LaravelApiSpecs\Tests\Fixtures\Engine\ItemResource;

class ChainController extends BaseHelperController
{
    public function oneChain(): JsonResponse
    {
        return response()->success(['a' => 1])->header('Cache-Control', 'no-store');
    }

    public function longChain(): JsonResponse
    {
        return response()->success(new ItemResource(1))->setEncodingOptions(0)->withHeaders([]);
    }

    public function chainedTernary(bool $flag): JsonResponse
    {
        return $flag
            ? response()->success(['a' => 1])->header('X-A', '1')
            : response()->error(null, 'error.x', 409)->header('X-B', '1');
    }

    public function delegated(): JsonResponse|Response
    {
        return $this->serve();
    }

    private function serve(): JsonResponse|Response
    {
        return self::respond(true);
    }

    private static function respond(bool $flag): JsonResponse|Response
    {
        if ($flag) {
            return response('', 304)->withHeaders([]);
        }

        return response()->success(['deep' => 'x'])->withHeaders([]);
    }

    public function delegatedInherited(): JsonResponse
    {
        return static::inherited()->header('X', 'y');
    }

    public function cyclic(): JsonResponse
    {
        return $this->ping();
    }

    private function ping(): JsonResponse
    {
        return $this->pong();
    }

    private function pong(): JsonResponse
    {
        if (random_int(0, 1) === 1) {
            return $this->ping();
        }

        return response()->error(null, 'error.cycle', 500);
    }

    public function notMacro(): JsonResponse
    {
        return $this->plain();
    }

    private function plain(): JsonResponse
    {
        return response()->json(['a' => 1]);
    }

    public function missingHelper(): JsonResponse
    {
        return $this->doesNotExist();
    }
}
