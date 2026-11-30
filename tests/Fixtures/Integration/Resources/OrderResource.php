<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Integration\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Turker\LaravelApiSpecs\Tests\Fixtures\Integration\Resources\ShippingAddressResource as AddressDtoResource;

class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'status' => $this->status,
            'total_amount' => $this->total_amount,
            'is_priority' => $this->is_priority,
            'shipping_address' => AddressDtoResource::make($this->shippingAddress),
            'created_at' => $this->created_at,
        ];
    }
}
