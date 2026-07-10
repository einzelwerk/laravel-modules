<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Application\UseCases;

use Ewk\LaravelModules\Application\DTOs\OptimizeModulesResult;
use Ewk\LaravelModules\Application\Enums\LifecycleOperation;
use Ewk\LaravelModules\Application\Support\ModuleMutationLock;
use Ewk\LaravelModules\Contracts\ModuleDiagnosticsInterface;
use Ewk\LaravelModules\Contracts\ModuleRegistryCacheInterface;
use Ewk\LaravelModules\Manifest\VO\Module;
use Ewk\LaravelModules\Registry\ModuleRegistrySnapshotBuilder;
use Ewk\LaravelModules\Support\LocalFilesystem;
use Ewk\LaravelModules\Support\Logging\NullModuleDiagnostics;
use Ewk\LaravelModules\Support\ModuleStatePaths;
use Throwable;

final readonly class OptimizeModulesUseCase
{
    public function __construct(
        private ModuleRegistrySnapshotBuilder $builder,
        private ModuleRegistryCacheInterface $cache,
        private ModuleStatePaths $statePaths,
        private LocalFilesystem $filesystem,
        private ModuleDiagnosticsInterface $diagnostics = new NullModuleDiagnostics(),
        private ModuleMutationLock $mutationLock = new ModuleMutationLock(),
    ) {}

    public function execute(): OptimizeModulesResult
    {
        return $this->mutationLock->runRegistryOperation(fn(): OptimizeModulesResult => $this->executeLocked());
    }

    private function executeLocked(): OptimizeModulesResult
    {
        $this->diagnostics->lifecycleStarted(LifecycleOperation::Optimize);

        try {
            $snapshot = $this->builder->build();
            $modules = $snapshot->all();
            $cachePath = $this->cache->write($modules);

            $this->diagnostics->lifecycleSucceeded(LifecycleOperation::Optimize);

            $enabledCount = \count(array_filter(
                $modules,
                static fn(Module $module): bool => $module->isEnabled(),
            ));
            $stateRoot = $this->statePaths->root();

            return new OptimizeModulesResult(
                path: $cachePath,
                count: $snapshot->count(),
                enabledCount: $enabledCount,
                disabledCount: $snapshot->count() - $enabledCount,
                stateRoot: $stateRoot,
                stateRootExists: $this->filesystem->isDirectory($stateRoot),
            );
        } catch (Throwable $e) {
            $this->diagnostics->lifecycleFailed(LifecycleOperation::Optimize, exception: $e);

            throw $e;
        }
    }
}
