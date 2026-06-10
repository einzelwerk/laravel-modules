<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Loaders;

use Ewk\LaravelModules\Contracts\LoaderInterface;
use Ewk\LaravelModules\Loaders\VO\LoadReport;
use Ewk\LaravelModules\Loaders\VO\SkipReason;
use Ewk\LaravelModules\Manifest\VO\Module;
use Ewk\LaravelModules\Support\ContainerLifecycleHooks;
use Ewk\LaravelModules\Support\ModuleLayout;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Filesystem\Filesystem;

final readonly class BroadcastLoader implements LoaderInterface
{
    public function __construct(
        private ContainerLifecycleHooks $hooks,
        private Filesystem $filesystem,
        private ModuleLayout $layout,
    ) {}

    public function load(Module $module): LoadReport
    {
        $channelsFile = $this->layout->channelsFile($module);

        if (! $this->filesystem->exists($channelsFile)) {
            return LoadReport::skipped(SkipReason::FileNotFound);
        }

        $this->hooks->callAfterResolving(
            BroadcastManager::class,
            static function () use ($channelsFile): void {
                require $channelsFile;
            },
        );

        return LoadReport::applied(['channels' => [basename($channelsFile)]]);
    }

    public function priority(): int
    {
        return 52;
    }
}
