<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Models;

use Illuminate\Database\Eloquent\Model;

abstract class AbstractBaseModel extends Model
{
    /** @var list<string> */
    protected $fillable = ['name'];
}
