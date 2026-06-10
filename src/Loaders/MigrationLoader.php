<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Loaders;

use Ewk\LaravelModules\Contracts\LoaderInterface;
use Ewk\LaravelModules\Loaders\VO\LoadReport;
use Ewk\LaravelModules\Loaders\VO\SkipReason;
use Ewk\LaravelModules\Manifest\VO\Module;
use Ewk\LaravelModules\Support\ContainerLifecycleHooks;
use Ewk\LaravelModules\Support\ModuleLayout;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Filesystem\Filesystem;

final readonly class MigrationLoader implements LoaderInterface
{
    public function __construct(
        private ContainerLifecycleHooks $hooks,
        private Filesystem $filesystem,
        private ModuleLayout $layout,
    ) {}

    public function load(Module $module): LoadReport
    {
        $migrationsDir = $this->layout->migrationsDir($module);

        if (! $this->filesystem->isDirectory($migrationsDir)) {
            return LoadReport::skipped(SkipReason::NoDirectory);
        }

        $this->hooks->callAfterResolving(
            'migrator',
            static function (Migrator $migrator) use ($migrationsDir): void {
                $migrator->path($migrationsDir);
            },
        );

        return LoadReport::applied(['migrations' => [$this->layout->relativeToModule($module, $migrationsDir)]]);
    }

    public function priority(): int
    {
        return 30;
    }
}
