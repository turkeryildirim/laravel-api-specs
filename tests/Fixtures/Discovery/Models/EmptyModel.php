<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Models;

use Illuminate\Database\Eloquent\Model;

class EmptyModel extends Model
{
    protected $table = 'fixture_empty_models';

    /** @var list<string> */
    protected $fillable = [];
}
