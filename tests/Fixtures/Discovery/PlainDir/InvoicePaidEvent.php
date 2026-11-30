<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\PlainDir;

class InvoicePaidEvent
{
    public function __construct(
        public string $invoiceId,
    ) {
    }
}
