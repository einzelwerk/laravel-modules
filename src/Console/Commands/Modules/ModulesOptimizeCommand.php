<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Console\Commands\Modules;

use Ewk\LaravelModules\Application\UseCases\OptimizeModulesUseCase;
use Illuminate\Console\Command;

final class ModulesOptimizeCommand extends Command
{
    protected $signature = 'modules:optimize';
    protected $description = 'Cache module registry for production';

    /**
     * Cache failures are deliberately NOT caught here: inside `php artisan
     * optimize` a FAILURE exit code only paints a red cross while the overall
     * command still exits 0, letting a broken module cache slip into
     * production. A thrown exception fails the whole optimize run, exactly
     * like Laravel's own route:cache / config:cache tasks.
     */
    public function handle(OptimizeModulesUseCase $useCase): int
    {
        $this->components->info('Caching module registry...');

        $result = $useCase->execute();

        $this->components->twoColumnDetail('Cache path', $result->path);
        $this->components->twoColumnDetail('Modules cached', (string) $result->count);
        $this->components->twoColumnDetail('Enabled', (string) $result->enabledCount);
        $this->components->twoColumnDetail('Disabled', (string) $result->disabledCount);

        $this->warnWhenStateLooksUnmounted($result->stateRoot, $result->stateRootExists, $result->count, $result->enabledCount);

        $this->components->info('Module registry cached successfully.');

        return self::SUCCESS;
    }

    /**
     * In Docker builds the state volume is mounted only at runtime: an
     * optimize pass over a missing state root silently treats every module as
     * disabled, which later surfaces as 404s once `route:cache` bakes in the
     * moduleless route set. Surface that marker while the cache is being built.
     */
    private function warnWhenStateLooksUnmounted(string $stateRoot, bool $stateRootExists, int $count, int $enabledCount): void
    {
        if (! $stateRootExists) {
            $this->components->warn(
                "Module state root [{$stateRoot}] does not exist — every module was cached with default disabled state. "
                . 'If this is an image build, run `php artisan route:cache` / `php artisan optimize` only after the state volume is mounted.',
            );

            return;
        }

        if ($count > 0 && $enabledCount === 0) {
            $this->components->warn(
                'All discovered modules are disabled. If modules are expected to be enabled, '
                . 'verify the state volume is mounted before building caches.',
            );
        }
    }
}
