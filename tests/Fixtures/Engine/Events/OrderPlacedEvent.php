<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Engine\Events;

use Turker\LaravelApiSpecs\Attributes\AsyncApiChannel;

#[AsyncApiChannel(
    address: 'orders.placed',
    action: 'send',
    description: 'Order placed event',
    messageSchema: 'Order',
)]
class OrderPlacedEvent
{
    public function __construct(
        public readonly int $orderId,
        public readonly string $status,
    ) {
    }
}
