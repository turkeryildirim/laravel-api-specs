<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Engine\Observers;

use Turker\LaravelApiSpecs\Tests\Fixtures\Engine\Models\EngineProduct;

class EngineProductObserver
{
    public function created(EngineProduct $product): void
    {
    }
}
