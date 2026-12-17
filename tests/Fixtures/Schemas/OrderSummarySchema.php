<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Schemas;

use Turker\LaravelApiSpecs\Attributes\DefineSchema;
use Turker\LaravelApiSpecs\Attributes\SchemaField;

#[DefineSchema(name: 'OrderSummary')]
class OrderSummarySchema
{
    #[SchemaField(example: 1054)]
    public int $orderId;

    #[SchemaField(ref: User::class)]
    public object $customer;

    #[SchemaField(ref: 'Address')]
    public object $shippingAddress;

    #[SchemaField(type: 'array', items: OrderItem::class)]
    public array $items;
}
