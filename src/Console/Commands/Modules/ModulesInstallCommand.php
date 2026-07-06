<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Console\Commands\Modules;

use Ewk\LaravelModules\Application\UseCases\InstallModuleUseCase;
use Ewk\LaravelModules\Console\Concerns\WarnsAboutStaleRouteCache;
use Ewk\LaravelModules\Contracts\ModuleExceptionInterface;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Foundation\Application;

final class ModulesInstallCommand extends Command
{
    use ConfirmableTrait;
    use WarnsAboutStaleRouteCache;

    protected $signature = 'modules:install
        {source : Path to .zip archive}
        {--force : Force the operation to run in production}
        {--directory= : Target module root directory}
        {--disabled : Install in disabled state}';

    protected $description = 'Install a module from an archive';

    public function handle(InstallModuleUseCase $useCase, Application $app): int
    {
        if (! $this->confirmToProceed()) {
            return self::FAILURE;
        }

        /** @var string $source */
        $source = $this->argument('source');

        try {
            /** @var string|null $directory */
            $directory = $this->option('directory');

            $result = $useCase->execute(
                sourcePath: $source,
                directory: $directory,
                enabled: ! (bool) $this->option('disabled'),
            );

            $this->components->info("Module [{$result->name}] installed.");
            $this->components->twoColumnDetail('Path', $result->path);
            $this->components->twoColumnDetail('Source', $result->sourceKind->value);
            $this->components->twoColumnDetail('Enabled', $result->enabled ? 'Yes' : 'No');
            $this->newLine();
            $this->components->warn('Run `php artisan migrate` to apply module migrations.');
            $this->warnWhenRouteCacheIsStale($app);

            return self::SUCCESS;
        } catch (ModuleExceptionInterface $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
