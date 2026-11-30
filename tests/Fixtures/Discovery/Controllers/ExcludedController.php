<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Controllers;

use Turker\LaravelApiSpecs\Attributes\ExcludeRoute;

#[ExcludeRoute]
class ExcludedController
{
    public function index(): void
    {
    }
}
