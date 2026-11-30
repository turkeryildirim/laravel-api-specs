<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\FormRequest;

enum PureRoleEnum
{
    case Admin;
    case Editor;
    case Viewer;
}
