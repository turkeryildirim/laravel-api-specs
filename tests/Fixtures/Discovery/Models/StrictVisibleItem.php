<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Models;

use Illuminate\Database\Eloquent\Model;

class StrictVisibleItem extends Model
{
    public $timestamps = false;

    protected $table = 'fixture_strict_visible_items';

    /** @var list<string> */
    protected $fillable = [
        'id',
        'title',
        'internal_note',
        'secret_code',
    ];

    /** @var list<string> */
    protected $visible = [
        'id',
        'title',
        'secret_code',
    ];

    /** @var list<string> */
    protected $hidden = [
        'secret_code',
    ];
}
