<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\MoonShine;

use Ewk\LaravelModules\Contracts\ModuleRegistryInterface;
use MoonShine\Contracts\Core\DependencyInjection\CoreContract;

final readonly class MoonShineModuleAutoloader
{
    public function __construct(
        private ModuleRegistryInterface $registry,
        private ModuleResourceDiscovery $discovery,
    ) {}

    /**
     * Register every enabled module's resource and page classes on the
     * MoonShine core with a single explicit resources()/pages() call. The
     * vendor `$core->autoload($namespace)` channel is unusable per module:
     * OptimizerCollection::getTypes() memoizes its first scan and ignores the
     * namespace argument on every later call, so only the first module would
     * ever be registered. Explicit registration is additive and module-count
     * agnostic.
     */
    public function autoload(CoreContract $core): void
    {
        $resources = [];
        $pages = [];

        foreach ($this->registry->all() as $module) {
            if (! $module->isEnabled()) {
                continue;
            }

            $discovered = $this->discovery->discover($module);
            $resources = [...$resources, ...$discovered->resources];
            $pages = [...$pages, ...$discovered->pages];
        }

        $resources = array_values(array_unique($resources));
        $pages = array_values(array_unique($pages));

        if ($resources === [] && $pages === []) {
            return;
        }

        $core->resources($resources)->pages($pages);
    }
}
