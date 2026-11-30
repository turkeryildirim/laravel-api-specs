<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Integration\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerOrder extends Model
{
    /** @var string */
    protected $table = 'customer_orders';

    /** @var list<string> */
    protected $fillable = [
        'email',
        'status',
        'total_amount',
        'is_priority',
        'internal_notes',
    ];

    /** @var list<string> */
    protected $hidden = [
        'internal_notes',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'total_amount' => 'decimal:2',
        'is_priority' => 'boolean',
    ];
}
