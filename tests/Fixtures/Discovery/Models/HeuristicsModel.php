<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Models;

use Illuminate\Database\Eloquent\Model;

class HeuristicsModel extends Model
{
    public $timestamps = false;

    protected $table = 'fixture_heuristics';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'published_at',
        'deleted_at',
        'birth_date',
        'date_joined',
        'date',
        'is_verified',
        'has_access',
        'unit_price',
        'discount_amount',
        'grand_total',
        'count',
        'view_count',
        'email',
        'uuid',
        'external_uuid',
        'plain_label',
    ];
}
