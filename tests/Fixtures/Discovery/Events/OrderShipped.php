<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Events;

use Illuminate\Contracts\Broadcasting\ShouldBroadcast;

class OrderShipped implements ShouldBroadcast
{
    public function __construct(
        public int $orderId,
        public float $weight,
        public bool $express,
        public array $items,
        public string $carrier,
        public ?int $warehouseId = null,
        public int|string $reference = 'ref',
        mixed $note = null,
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
