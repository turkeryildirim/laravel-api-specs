<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Explicit;

use Turker\LaravelApiSpecs\Attributes\AsyncApiChannel;

#[AsyncApiChannel(
    address: 'explicitMergeEvent',
    action: 'send',
    description: 'Merged channel description',
    messageSchema: 'MergedSchema',
)]
class ExplicitMergeEvent
{
    public function __construct(
        public string $eventId,
    ) {
    }
}
