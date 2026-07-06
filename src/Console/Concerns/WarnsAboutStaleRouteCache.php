<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Console\Concerns;

use Illuminate\Foundation\Application;

/**
 * Lifecycle mutations change which module routes exist, but a compiled route
 * cache keeps serving the pre-mutation set ({@see \Ewk\LaravelModules\Loaders\RouteLoader}
 * skips loading entirely when routes are cached, so stale caches surface as
 * 404s on every module route). The package never invalidates the host's route
 * cache on its own — it only tells the operator to rebuild it.
 */
trait WarnsAboutStaleRouteCache
{
    private function warnWhenRouteCacheIsStale(Application $app): void
    {
        if (! $app->routesAreCached()) {
            return;
        }

        $this->components->warn(
            'Route cache is now stale: run `php artisan route:cache` to pick up module route changes (add `php artisan octane:reload` under Octane).',
        );
    }
}
