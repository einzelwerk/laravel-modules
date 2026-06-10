<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Support;

use Ewk\LaravelModules\Application\Support\LifecycleRegistryInvalidator;
use Ewk\LaravelModules\Application\Support\ModuleDependencyGuard;
use Ewk\LaravelModules\Contracts\ModuleManifestRepositoryInterface;
use Ewk\LaravelModules\Contracts\ModuleRegistryInterface;
use Ewk\LaravelModules\Contracts\ModuleStateRepositoryInterface;
use Ewk\LaravelModules\Manifest\ModuleManifestRepository;
use Ewk\LaravelModules\Manifest\ModuleRegistry;
use Ewk\LaravelModules\Manifest\ModuleStateRepository;
use Ewk\LaravelModules\Registry\ModuleRegistryCache;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Testing\PendingCommand;

/**
 * Using class must use CreatesLifecycleEnvironment and define $tempDir, $stateRoot, $app.
 *
 * @property \Illuminate\Foundation\Application $app
 */
trait RegistersLifecycleCommands
{
    /**
     * @return array{config: Repository, stateRepo: ModuleStateRepository, manifests: ModuleManifestRepository, cache: ModuleRegistryCache, registry: ModuleRegistry}
     */
    protected function registerCoreLifecycleServices(?string $backupPath = null): array
    {
        $config = $this->lifecycleConfig(backupPath: $backupPath);
        $stateRepo = $this->lifecycleStateRepository($config);
        $manifests = $this->lifecycleManifestRepository($stateRepo);
        $cache = $this->lifecycleRegistryCache($stateRepo);
        $registry = $this->lifecycleRegistry($manifests, $stateRepo, $config);

        $this->app->instance(ModuleRegistryInterface::class, $registry);
        $this->app->instance(ModuleManifestRepositoryInterface::class, $manifests);
        $this->app->instance(ModuleStateRepositoryInterface::class, $stateRepo);
        $this->app->instance(ModuleDependencyGuard::class, $this->lifecycleDependencyGuard($registry));
        $this->app->instance(LifecycleRegistryInvalidator::class, $this->lifecycleInvalidator($cache, $registry));

        return compact('config', 'stateRepo', 'manifests', 'cache', 'registry');
    }

    /**
     * @param class-string $commandClass
     */
    protected function registerArtisanCommand(string $commandClass): void
    {
        $this->app->make(Kernel::class)->registerCommand($this->app->make($commandClass));
    }

    protected function artisanCommand(string $command): PendingCommand
    {
        $result = $this->artisan($command);
        \assert($result instanceof PendingCommand);

        return $result;
    }
}
