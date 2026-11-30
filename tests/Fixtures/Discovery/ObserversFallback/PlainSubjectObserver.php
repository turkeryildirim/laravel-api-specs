<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\ObserversFallback;

class PlainSubjectObserver
{
    public function created(PlainSubject $subject): void
    {
    }
}
