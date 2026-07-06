<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\MoonShine;

use Ewk\LaravelModules\Manifest\VO\Module;
use Ewk\LaravelModules\MoonShine\VO\DiscoveredModuleClasses;
use Illuminate\Filesystem\Filesystem;
use MoonShine\Contracts\Core\PageContract;
use MoonShine\Contracts\Core\ResourceContract;
use ReflectionClass;

final readonly class ModuleResourceDiscovery
{
    /**
     * Only StudlyCase path segments may take part in a PSR-4 class probe.
     * Probing a lowercase segment (Routes/api.php, Config/blog.php,
     * Resources/views/...) with class_exists() would make Composer include the
     * matching non-class file as a side effect — route and config files must
     * never execute during discovery.
     */
    private const string CLASS_SEGMENT_PATTERN = '/^[A-Z]\w*$/';

    public function __construct(
        private Filesystem $filesystem,
    ) {}

    /**
     * Concrete ResourceContract/PageContract classes found anywhere in the
     * module tree, FQCN derived from the file path relative to the module root.
     * Both lists are sorted for deterministic registration order.
     */
    public function discover(Module $module): DiscoveredModuleClasses
    {
        if (! $this->filesystem->isDirectory($module->path)) {
            return DiscoveredModuleClasses::empty();
        }

        $resources = [];
        $pages = [];

        foreach ($this->filesystem->allFiles($module->path) as $file) {
            $fqcn = $this->fqcnFor($module, $file->getRelativePathname());
            if ($fqcn === null) {
                continue;
            }
            if (! $this->isConcreteClass($fqcn)) {
                continue;
            }

            if (is_a($fqcn, ResourceContract::class, true)) {
                $resources[] = $fqcn;
            }

            if (is_a($fqcn, PageContract::class, true)) {
                $pages[] = $fqcn;
            }
        }

        sort($resources);
        sort($pages);

        return new DiscoveredModuleClasses(resources: $resources, pages: $pages);
    }

    private function fqcnFor(Module $module, string $relativePathname): ?string
    {
        if (! str_ends_with($relativePathname, '.php')) {
            return null;
        }

        $relativeClassPath = substr($relativePathname, 0, -\strlen('.php'));
        $segments = explode('/', str_replace('\\', '/', $relativeClassPath));

        foreach ($segments as $segment) {
            if (preg_match(self::CLASS_SEGMENT_PATTERN, $segment) !== 1) {
                return null;
            }
        }

        return $module->namespace . '\\' . implode('\\', $segments);
    }

    /**
     * @phpstan-assert-if-true class-string $fqcn
     */
    private function isConcreteClass(string $fqcn): bool
    {
        if (! class_exists($fqcn)) {
            return false;
        }

        return ! (new ReflectionClass($fqcn))->isAbstract();
    }
}
