<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $table = 'fixture_products';

    /** @var list<string> */
    protected $fillable = [
        'name',
        'secret_token',
        'quantity_int',
        'quantity_integer',
        'unix_ts',
        'weight_real',
        'rating_float',
        'ratio_double',
        'price_decimal',
        'is_active_bool',
        'is_featured_boolean',
        'tags_array',
        'meta_json',
        'settings_object',
        'items_collection',
        'release_date',
        'published_datetime',
        'custom_dt',
        'immutable_dt',
        'immutable_custom_dt',
        'status',
        'api_secret',
    ];

    /** @var list<string> */
    protected $hidden = [
        'secret_token',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'quantity_int' => 'int',
        'quantity_integer' => 'integer',
        'unix_ts' => 'timestamp',
        'weight_real' => 'real',
        'rating_float' => 'float',
        'ratio_double' => 'double',
        'price_decimal' => 'decimal:2',
        'is_active_bool' => 'bool',
        'is_featured_boolean' => 'boolean',
        'tags_array' => 'array',
        'meta_json' => 'json',
        'settings_object' => 'object',
        'items_collection' => 'collection',
        'release_date' => 'date',
        'published_datetime' => 'datetime',
        'custom_dt' => 'custom_datetime',
        'immutable_dt' => 'immutable_datetime',
        'immutable_custom_dt' => 'immutable_custom_datetime',
        'status' => ProductStatus::class,
        'api_secret' => 'encrypted',
    ];
}
