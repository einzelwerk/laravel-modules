<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Console\Commands\Modules;

use Ewk\LaravelModules\Application\UseCases\ClearModulesOptimizeCacheUseCase;
use Ewk\LaravelModules\Contracts\ModuleExceptionInterface;
use Illuminate\Console\Command;

final class ModulesOptimizeClearCommand extends Command
{
    protected $signature = 'modules:optimize-clear';
    protected $description = 'Remove the cached module registry';

    public function handle(ClearModulesOptimizeCacheUseCase $useCase): int
    {
        $this->components->info('Clearing cached module registry...');

        try {
            $result = $useCase->execute();

            if (! $result->cleared) {
                $this->components->info('No cache to clear.');

                return self::SUCCESS;
            }

            $this->components->info('Module registry cache cleared.');

            return self::SUCCESS;
        } catch (ModuleExceptionInterface $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
