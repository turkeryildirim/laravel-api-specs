<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Engine\Events;

use Turker\LaravelApiSpecs\Attributes\AsyncApiChannel;

#[AsyncApiChannel(
    address: 'notificationEvent',
    action: 'send',
    description: 'Notification dispatched',
    messageSchema: 'Notification',
)]
class NotificationEvent
{
    public function __construct(
        public readonly string $recipient,
    ) {
    }
}
