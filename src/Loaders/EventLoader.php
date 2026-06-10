<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Loaders;

use Ewk\LaravelModules\Contracts\LoaderInterface;
use Ewk\LaravelModules\Loaders\VO\LoadReport;
use Ewk\LaravelModules\Loaders\VO\SkipReason;
use Ewk\LaravelModules\Manifest\VO\Module;
use Ewk\LaravelModules\Support\ModuleLayout;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Support\Providers\EventServiceProvider;

final readonly class EventLoader implements LoaderInterface
{
    public function __construct(
        private Filesystem $filesystem,
        private ModuleLayout $layout,
    ) {}

    public function load(Module $module): LoadReport
    {
        $listenersDir = $this->layout->listenersDir($module);

        if (! $this->filesystem->isDirectory($listenersDir)) {
            return LoadReport::skipped(SkipReason::NoDirectory);
        }

        EventServiceProvider::addEventDiscoveryPaths($listenersDir);

        return LoadReport::applied(['listeners' => [$this->layout->relativeToModule($module, $listenersDir)]]);
    }

    public function priority(): int
    {
        return 35;
    }
}
