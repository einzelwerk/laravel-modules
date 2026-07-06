<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Console\Commands\Modules;

use Ewk\LaravelModules\Application\UseCases\DisableModuleUseCase;
use Ewk\LaravelModules\Console\Concerns\WarnsAboutStaleRouteCache;
use Ewk\LaravelModules\Contracts\ModuleExceptionInterface;
use Illuminate\Console\Command;
use Illuminate\Foundation\Application;

final class ModulesDisableCommand extends Command
{
    use WarnsAboutStaleRouteCache;

    protected $signature = 'modules:disable {name : The module name to disable}';

    protected $description = 'Disable a module';

    public function handle(DisableModuleUseCase $useCase, Application $app): int
    {
        /** @var string $name */
        $name = $this->argument('name');

        try {
            $module = $useCase->execute($name);
            $this->components->info("Module [{$module->name}] disabled.");
            $this->warnWhenRouteCacheIsStale($app);

            return self::SUCCESS;
        } catch (ModuleExceptionInterface $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
