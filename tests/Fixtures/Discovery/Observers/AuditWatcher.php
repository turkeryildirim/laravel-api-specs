<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Observers;

class AuditWatcher
{
    public function created(object $subject): void
    {
    }

    public function updated(object $subject): void
    {
    }
}
