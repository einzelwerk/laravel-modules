<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Console\Commands\Modules;

use Ewk\LaravelModules\Application\UseCases\UpdateModuleUseCase;
use Ewk\LaravelModules\Console\Concerns\WarnsAboutStaleRouteCache;
use Ewk\LaravelModules\Contracts\ModuleExceptionInterface;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Foundation\Application;

final class ModulesUpdateCommand extends Command
{
    use ConfirmableTrait;
    use WarnsAboutStaleRouteCache;

    protected $signature = 'modules:update
        {name : The module name to update}
        {source : Path to updated .zip archive}
        {--force : Force the operation to run in production}';

    protected $description = 'Update a module from an archive';

    public function handle(UpdateModuleUseCase $useCase, Application $app): int
    {
        if (! $this->confirmToProceed()) {
            return self::FAILURE;
        }

        /** @var string $name */
        $name = $this->argument('name');
        /** @var string $source */
        $source = $this->argument('source');

        try {
            $result = $useCase->execute($name, $source);

            $this->components->info("Module [{$result->name}] updated.");
            $this->components->twoColumnDetail('Version', "{$result->oldVersion->value} → {$result->newVersion->value}");
            $this->components->twoColumnDetail('Path', $result->path);

            if ($result->skippedValues !== []) {
                $this->newLine();
                $this->components->warn('Skipped settings values (removed or invalid in new schema):');
                foreach ($result->skippedValues as $skipped) {
                    $this->components->twoColumnDetail($skipped->key, "<comment>{$skipped->reason}</comment>");
                }
            }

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
