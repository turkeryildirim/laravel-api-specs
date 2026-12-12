<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Integration\Controllers;

use Turker\LaravelApiSpecs\Attributes\Operation;

final class SecurityController
{
    #[Operation(security: [['bearer' => [], 'apiKey' => []], ['oauth' => ['read']]])]
    public function combined(): void
    {
    }

    #[Operation(security: [])]
    public function public(): void
    {
    }

    #[Operation(security: [[]])]
    public function anonymous(): void
    {
    }

    #[Operation]
    public function inherited(): void
    {
    }

    #[Operation(security: [['missing' => []]])]
    public function unknown(): void
    {
    }

    #[Operation(security: [['0' => []]])]
    public function numeric(): void
    {
    }
}
