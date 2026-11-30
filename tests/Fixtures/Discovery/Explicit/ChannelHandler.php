<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Explicit;

use Turker\LaravelApiSpecs\Attributes\AsyncApiChannel;

#[AsyncApiChannel(
    address: 'orders.created',
    action: 'send',
    description: 'Order created notifications',
    messageSchema: 'OrderPayload',
)]
#[AsyncApiChannel(address: 'orders.cancelled', action: 'receive')]
class ChannelHandler
{
    #[AsyncApiChannel(
        address: 'payments.settled',
        action: 'receive',
        description: 'Payment settled event',
    )]
    public function handleSettlement(): void
    {
    }

    #[AsyncApiChannel(address: 'invalid.action', action: 'publish')]
    public function handleInvalidAction(): void
    {
    }

    #[AsyncApiChannel(address: '...', action: 'send')]
    public function fallbackChannelIdMethod(): void
    {
    }
}
