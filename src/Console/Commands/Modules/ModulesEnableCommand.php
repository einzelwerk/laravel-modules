<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Console\Commands\Modules;

use Ewk\LaravelModules\Application\UseCases\EnableModuleUseCase;
use Ewk\LaravelModules\Console\Concerns\WarnsAboutStaleRouteCache;
use Ewk\LaravelModules\Contracts\ModuleExceptionInterface;
use Illuminate\Console\Command;
use Illuminate\Foundation\Application;

final class ModulesEnableCommand extends Command
{
    use WarnsAboutStaleRouteCache;

    protected $signature = 'modules:enable {name : The module name to enable}';

    protected $description = 'Enable a module';

    public function handle(EnableModuleUseCase $useCase, Application $app): int
    {
        /** @var string $name */
        $name = $this->argument('name');

        try {
            $module = $useCase->execute($name);
            $this->components->info("Module [{$module->name}] enabled.");
            $this->warnWhenRouteCacheIsStale($app);

            return self::SUCCESS;
        } catch (ModuleExceptionInterface $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
