<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Schemas;

use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    /** @var string */
    protected $table = 'order_items';

    /** @var list<string> */
    protected $fillable = [
        'sku',
        'quantity',
        'unit_price',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'quantity' => 'integer',
        'unit_price' => 'decimal:2',
    ];
}
