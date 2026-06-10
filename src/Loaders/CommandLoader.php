<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Loaders;

use Ewk\LaravelModules\Contracts\LoaderInterface;
use Ewk\LaravelModules\Loaders\VO\LoadReport;
use Ewk\LaravelModules\Loaders\VO\SkipReason;
use Ewk\LaravelModules\Manifest\VO\Module;
use Ewk\LaravelModules\Support\ContainerLifecycleHooks;
use Ewk\LaravelModules\Support\ModuleLayout;
use Illuminate\Contracts\Console\Kernel as ConsoleKernelContract;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Console\Kernel as FoundationConsoleKernel;

final readonly class CommandLoader implements LoaderInterface
{
    public function __construct(
        private Application $app,
        private ContainerLifecycleHooks $hooks,
        private Filesystem $filesystem,
        private ModuleLayout $layout,
    ) {}

    public function load(Module $module): LoadReport
    {
        if (! $this->app->runningInConsole()) {
            return LoadReport::skipped(SkipReason::NotRunningInConsole);
        }

        $commandsDir = $this->layout->commandsDir($module);

        if (! $this->filesystem->isDirectory($commandsDir)) {
            return LoadReport::skipped(SkipReason::NoDirectory);
        }

        $app = $this->app;

        $this->hooks->callAfterResolving(
            ConsoleKernelContract::class,
            static function (object $kernel) use ($app, $commandsDir): void {
                if (! $kernel instanceof FoundationConsoleKernel) {
                    return;
                }

                $app->booted(static fn() => $kernel->addCommandPaths([$commandsDir]));
            },
        );

        return LoadReport::applied(['commands' => [$this->layout->relativeToModule($module, $commandsDir)]]);
    }

    public function priority(): int
    {
        return 40;
    }
}
