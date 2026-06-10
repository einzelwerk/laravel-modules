<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Loaders;

use Ewk\LaravelModules\Contracts\LoaderInterface;
use Ewk\LaravelModules\Loaders\VO\LoadReport;
use Ewk\LaravelModules\Loaders\VO\SkipReason;
use Ewk\LaravelModules\Manifest\VO\Module;
use Ewk\LaravelModules\Support\ContainerLifecycleHooks;
use Ewk\LaravelModules\Support\ModuleLayout;
use Illuminate\Filesystem\Filesystem;
use Illuminate\View\Compilers\BladeCompiler;

final readonly class BladeComponentLoader implements LoaderInterface
{
    public function __construct(
        private ContainerLifecycleHooks $hooks,
        private Filesystem $filesystem,
        private ModuleLayout $layout,
    ) {}

    public function load(Module $module): LoadReport
    {
        $bladeComponentsDir = $this->layout->bladeComponentsDir($module);

        if (! $this->filesystem->isDirectory($bladeComponentsDir)) {
            return LoadReport::skipped(SkipReason::NoDirectory);
        }

        $componentNamespace = $this->layout->bladeComponentNamespace($module);

        $this->hooks->callAfterResolving(
            BladeCompiler::class,
            static function (BladeCompiler $blade) use ($module, $componentNamespace): void {
                $blade->componentNamespace($componentNamespace, $module->name);
            },
        );

        return LoadReport::applied(['components' => [$this->layout->relativeToModule($module, $bladeComponentsDir)]]);
    }

    public function priority(): int
    {
        return 34;
    }
}
