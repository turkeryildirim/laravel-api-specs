<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Integration\Events;

use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Turker\LaravelApiSpecs\Attributes\AsyncApiChannel;

#[AsyncApiChannel(
    address: 'orders.confirmed',
    action: 'send',
    description: 'Order confirmed notification',
    messageSchema: 'CustomerOrder',
)]
class OrderConfirmedEvent implements ShouldBroadcast
{
    public function __construct(
        public readonly int $orderId,
        public readonly string $status,
    ) {
    }

    /**
     * @return list<string>
     */
    public function broadcastOn(): array
    {
        return ['orders'];
    }
}
