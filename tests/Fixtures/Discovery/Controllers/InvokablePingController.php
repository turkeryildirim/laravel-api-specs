<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Controllers;

class InvokablePingController
{
    /**
     * Health ping endpoint.
     *
     * @return array<string, string>
     */
    public function __invoke(): array
    {
        return ['status' => 'ok'];
    }
}
