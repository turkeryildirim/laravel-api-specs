<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Controllers;

class NonInvokableClass
{
    public function handle(): void
    {
    }
}
