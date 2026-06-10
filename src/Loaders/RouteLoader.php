<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Loaders;

use Ewk\LaravelModules\Contracts\LoaderInterface;
use Ewk\LaravelModules\Loaders\VO\LoadReport;
use Ewk\LaravelModules\Loaders\VO\SkipReason;
use Ewk\LaravelModules\Manifest\VO\Module;
use Ewk\LaravelModules\Support\ModuleLayout;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Routing\Router;

final readonly class RouteLoader implements LoaderInterface
{
    public function __construct(
        private Application $app,
        private Router $router,
        private Repository $config,
        private Filesystem $filesystem,
        private ModuleLayout $layout,
    ) {}

    public function load(Module $module): LoadReport
    {
        if ($this->app->routesAreCached()) {
            return LoadReport::skipped(SkipReason::RoutesCached);
        }

        $routesDir = $this->layout->routesDir($module);

        if (! $this->filesystem->isDirectory($routesDir)) {
            return LoadReport::skipped(SkipReason::NoDirectory);
        }

        $loaded = [];

        foreach ($this->routeFiles($module) as $route) {
            $this->router->group($route['attributes'], $route['path']);
            $loaded[] = basename($route['path']);
        }

        if ($loaded === []) {
            return LoadReport::skipped(SkipReason::EmptyDirectory);
        }

        return LoadReport::applied(['routes' => $loaded]);
    }

    public function priority(): int
    {
        return 50;
    }

    /**
     * @return array<int, array{path: string, attributes: array<string, mixed>}>
     */
    private function routeFiles(Module $module): array
    {
        $routes = [];
        $types = $this->routeTypes();

        foreach (array_keys($types) as $type) {
            // When the optional Inertia integration is absent, its route file is
            // silently omitted rather than skipping the whole loader — the other
            // route types still load and the module reports `applied`.
            if ($type === 'inertia' && ! $this->inertiaAvailable()) {
                continue;
            }

            $routeFile = $this->layout->routeFile($module, $type);
            if ($this->filesystem->exists($routeFile)) {
                $routes[] = [
                    'path' => $routeFile,
                    'attributes' => $this->attributesFor($type),
                ];
            }
        }

        return $routes;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function routeTypes(): array
    {
        $types = $this->config->get('modules.routing.types', []);

        if (! \is_array($types)) {
            return [];
        }

        /** @var array<string, array<string, mixed>> */
        return array_filter($types, is_array(...));
    }

    /**
     * @return array<string, mixed>
     */
    private function attributesFor(string $type): array
    {
        $attributes = $this->config->get("modules.routing.types.{$type}", []);

        if (! \is_array($attributes)) {
            return [];
        }

        $result = [];

        foreach ($attributes as $key => $value) {
            if (\is_string($key) && $value !== null) {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    private function inertiaAvailable(): bool
    {
        // Soft dependency: Inertia is optional, so the class names stay string
        // literals. Importing them (or using ::class) would couple this loader to
        // an absent package and trip the "loaders do not depend on optional UI
        // integrations" architecture test. Hence the StringClassNameToClassConstant
        // skip for this file in rector.php.
        return class_exists('Inertia\\Inertia') || class_exists('Inertia\\ServiceProvider');
    }
}
