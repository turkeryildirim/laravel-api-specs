<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Observers;

use Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\TargetModels\Category;

class CategoryObserver
{
    public function created(Category $category): void
    {
    }

    public function updated(Category $category): void
    {
    }

    public function deleted(Category $category): void
    {
    }

    public function restored(Category $category): void
    {
    }

    public function forceDeleted(Category $category): void
    {
    }
}
