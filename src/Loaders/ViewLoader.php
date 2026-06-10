<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Loaders;

use Ewk\LaravelModules\Contracts\LoaderInterface;
use Ewk\LaravelModules\Loaders\VO\LoadReport;
use Ewk\LaravelModules\Loaders\VO\SkipReason;
use Ewk\LaravelModules\Manifest\VO\Module;
use Ewk\LaravelModules\Support\ContainerLifecycleHooks;
use Ewk\LaravelModules\Support\ModuleLayout;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Filesystem\Filesystem;

final readonly class ViewLoader implements LoaderInterface
{
    public function __construct(
        private ContainerLifecycleHooks $hooks,
        private Filesystem $filesystem,
        private ModuleLayout $layout,
    ) {}

    public function load(Module $module): LoadReport
    {
        $viewsDir = $this->layout->viewsDir($module);

        if (! $this->filesystem->isDirectory($viewsDir)) {
            return LoadReport::skipped(SkipReason::NoDirectory);
        }

        $this->hooks->callAfterResolving(
            'view',
            static function (ViewFactory $view) use ($module, $viewsDir): void {
                $view->addNamespace($module->name, $viewsDir);
            },
        );

        return LoadReport::applied(['views' => [$this->layout->relativeToModule($module, $viewsDir)]]);
    }

    public function priority(): int
    {
        return 33;
    }
}
