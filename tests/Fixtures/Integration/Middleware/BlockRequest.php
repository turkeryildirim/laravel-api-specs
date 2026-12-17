<?php

declare(strict_types=1);

namespace Turker\LaravelApiSpecs\Tests\Fixtures\Integration\Middleware;

use Closure;
use Illuminate\Http\Request;

class BlockRequest
{
    /**
     * @param Closure(Request): mixed $next
     */
    public function handle(Request $request, Closure $next): mixed
    {
        return $next($request);
    }
}
