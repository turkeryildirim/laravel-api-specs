<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Models;

enum ProductStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
}
