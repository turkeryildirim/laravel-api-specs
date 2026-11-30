<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Integration\Observers;

use Turker\LaravelApiSpecs\Tests\Fixtures\Integration\Models\CustomerOrder;

class CustomerOrderObserver
{
    public function created(CustomerOrder $order): void
    {
    }

    public function updated(CustomerOrder $order): void
    {
    }
}
