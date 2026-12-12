<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Integration\Controllers;

use Turker\LaravelApiSpecs\Attributes\Operation;
use Turker\LaravelApiSpecs\Attributes\PathParameter;

class PathParameterController
{
    /**
     * Show a widget.
     *
     * @param int $widget The widget identifier
     */
    #[Operation(tags: ['Gadgets'])]
    public function show(int $widget): void
    {
    }

    #[PathParameter(name: 'part', description: 'Part code')]
    public function part(string $part): void
    {
    }
}
