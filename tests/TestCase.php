<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests;

use Orchestra\Testbench\TestCase as BaseTestCase;
use Turker\LaravelApiSpecs\LaravelApiSpecsServiceProvider;

abstract class TestCase extends BaseTestCase
{
    /**
     * @param \Illuminate\Foundation\Application $app
     *
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            LaravelApiSpecsServiceProvider::class,
        ];
    }
}
