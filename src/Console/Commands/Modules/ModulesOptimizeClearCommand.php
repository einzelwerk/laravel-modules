<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Console\Commands\Modules;

use Ewk\LaravelModules\Application\UseCases\ClearModulesOptimizeCacheUseCase;
use Illuminate\Console\Command;

final class ModulesOptimizeClearCommand extends Command
{
    protected $signature = 'modules:optimize-clear';
    protected $description = 'Remove the cached module registry';

    /**
     * Cache-clear failures are deliberately NOT caught: a thrown exception
     * fails the surrounding `php artisan optimize:clear` run instead of being
     * reduced to a red cross with exit code 0.
     */
    public function handle(ClearModulesOptimizeCacheUseCase $useCase): int
    {
        $this->components->info('Clearing cached module registry...');

        $result = $useCase->execute();

        if (! $result->cleared) {
            $this->components->info('No cache to clear.');

            return self::SUCCESS;
        }

        $this->components->info('Module registry cache cleared.');

        return self::SUCCESS;
    }
}
