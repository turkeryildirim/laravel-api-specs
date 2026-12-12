<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Discovery\Controllers;

use Turker\LaravelApiSpecs\Attributes\PathParameter;

class PathParameterController
{
    /**
     * @param int $id The item identifier
     * @param string $slug
     */
    public function docDescribed(int $id, string $slug): void
    {
    }

    /**
     * @param int $id Doc text loses to the attribute
     */
    #[PathParameter(name: 'id', description: 'Attribute text')]
    public function attributeBeatsDoc(int $id): void
    {
    }

    #[PathParameter(name: 'id', description: 'Item ID', type: 'string', format: 'uuid', example: 'abc')]
    #[PathParameter(name: 'id', description: 'Ignored duplicate')]
    #[PathParameter(name: 'missing', description: 'No such placeholder')]
    public function attributeOnly(int $id): void
    {
    }

    /**
     * Summary ends here.
     *
     * @param int $id
     */
    public function emptyDoc(int $id): void
    {
    }

    /**
     * Wait for it...
     */
    public function ellipsis(): void
    {
    }

    /**
     * No period here
     */
    public function noPeriod(): void
    {
    }

    /** Inline summary. */
    public function inlineSummary(): void
    {
    }

    #[PathParameter(name: 'id')]
    public function attributedOnly(int $id): void
    {
    }

    #[PathParameter(name: 'id', description: 'Shared')]
    #[PathParameter(name: 'id', description: 'Dup')]
    public function sharedAcrossRoutes(int $id, int $other = 0): void
    {
    }

    /** @param int $id Inline text */
    public function inlineParam(int $id): void
    {
    }

    public function crlfParam(int $id): void
    {
    }
}
