<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\AST;

use Illuminate\Database\Eloquent\Casts\AsCollection;
use Illuminate\Database\Eloquent\Model;
use Turker\LaravelApiSpecs\Tests\Fixtures\Integration\Enums\OrderStatus;

/**
 * @property string $display_name
 * @property-read int|null $visit_count
 * @property Priority $priority
 */
class AttributeTypesModel extends Model
{
    public const STATUS_CONST = 'active';

    /** @var bool */
    public $timestamps = false;

    /** @var array<string, string> */
    protected $casts = [
        'status' => OrderStatus::class,
        'meta' => 'array',
        'secret' => 'encrypted:array',
        'options' => AsCollection::class,
        'total' => 'decimal:2',
        'ratio' => 'encrypted:float',
        'token' => 'hashed',
        'flag' => 'custom',
        'score' => 'int',
    ];

    /** @var list<string> */
    protected $hidden = ['token'];
}
