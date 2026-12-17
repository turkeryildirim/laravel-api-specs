<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Macro;

use Illuminate\Http\JsonResponse;
use Turker\LaravelApiSpecs\Tests\Fixtures\Engine\ItemResource;

class ExtraController
{
    public function chainedResource(): JsonResponse
    {
        return response()->success((new WalletResource(1))->additional(['a' => 1]), 'ok');
    }

    public function chainedUnknown(): JsonResponse
    {
        return response()->success($this->make()->additional([]), 'ok');
    }

    public function conventionCollection(): JsonResponse
    {
        return response()->success(new WalletCollection([], 1));
    }

    public function explicitCollection(): JsonResponse
    {
        return response()->success(new ExplicitCollection([]));
    }

    public function metaCollection(): JsonResponse
    {
        return response()->success(new MetaCollection([]));
    }

    public function orphanCollection(): JsonResponse
    {
        return response()->success(new OrphanCollection([]));
    }

    public function namedMessageOnly(): JsonResponse
    {
        return response()->success(message: 'only message');
    }

    public function namedData(): JsonResponse
    {
        return response()->success(message: 'm', data: ['a' => 1]);
    }

    public function namedError(): JsonResponse
    {
        return response()->error(data: null, key: 'error.x', status: 409);
    }

    public function namedConfiguredError(): JsonResponse
    {
        return response()->failure(reason: 'r', code: 418);
    }

    public function positionalThenNamed(): JsonResponse
    {
        return response()->success(new ItemResource(1), message: 'm');
    }

    public function chainedMake(): JsonResponse
    {
        return response()->success(WalletResource::make(1)->additional([]), 'ok');
    }

    public function chainedCollection(): JsonResponse
    {
        return response()->success(WalletResource::collection([])->additional([]), 'ok');
    }

    public function orphanMetaCollection(): JsonResponse
    {
        return response()->success(new OrphanMetaCollection([]));
    }

    public function baseNameCollection(): JsonResponse
    {
        return response()->success(new LedgerCollection([]));
    }

    public function namedNotice(): JsonResponse
    {
        return response()->notice(payload: ['b' => 2], code: 409);
    }

    private function make(): WalletResource
    {
        return new WalletResource(1);
    }
}
