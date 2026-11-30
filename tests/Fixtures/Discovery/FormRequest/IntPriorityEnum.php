<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\FormRequest;

enum IntPriorityEnum: int
{
    case Low = 1;
    case Medium = 2;
    case High = 3;
}
