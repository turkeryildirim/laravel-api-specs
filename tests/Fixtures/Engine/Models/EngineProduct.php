<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Engine\Models;

use Illuminate\Database\Eloquent\Model;

class EngineProduct extends Model
{
    /** @var list<string> */
    protected $fillable = ['title', 'price'];
}
