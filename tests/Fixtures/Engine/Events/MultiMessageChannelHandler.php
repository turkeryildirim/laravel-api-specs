<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Engine\Events;

use Turker\LaravelApiSpecs\Attributes\AsyncApiChannel;

class MultiMessageChannelHandler
{
    #[AsyncApiChannel(
        address: 'alerts.feed',
        action: 'send',
        description: 'Alert created',
        messageSchema: 'AlertCreated',
    )]
    public function first(): void
    {
    }

    #[AsyncApiChannel(
        address: 'alerts.feed',
        action: 'receive',
        description: 'Alert acknowledged',
        messageSchema: 'AlertAck',
    )]
    public function second(): void
    {
    }
}
