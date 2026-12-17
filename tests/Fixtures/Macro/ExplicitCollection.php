<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Macro;

use Illuminate\Http\Resources\Json\ResourceCollection;
use Turker\LaravelApiSpecs\Tests\Fixtures\Engine\ItemResource;

class ExplicitCollection extends ResourceCollection
{
    public $collects = ItemResource::class;
}
