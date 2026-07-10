<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Application\UseCases;

use Ewk\LaravelModules\Application\DTOs\ClearModulesOptimizeCacheResult;
use Ewk\LaravelModules\Application\Enums\LifecycleOperation;
use Ewk\LaravelModules\Application\Support\LifecycleRegistryInvalidator;
use Ewk\LaravelModules\Application\Support\ModuleMutationLock;
use Ewk\LaravelModules\Contracts\ModuleDiagnosticsInterface;
use Ewk\LaravelModules\Contracts\ModuleRegistryCacheInterface;
use Ewk\LaravelModules\Support\Logging\NullModuleDiagnostics;
use Throwable;

final readonly class ClearModulesOptimizeCacheUseCase
{
    public function __construct(
        private ModuleRegistryCacheInterface $cache,
        private LifecycleRegistryInvalidator $invalidator,
        private ModuleDiagnosticsInterface $diagnostics = new NullModuleDiagnostics(),
        private ModuleMutationLock $mutationLock = new ModuleMutationLock(),
    ) {}

    public function execute(): ClearModulesOptimizeCacheResult
    {
        return $this->mutationLock->runRegistryOperation(fn(): ClearModulesOptimizeCacheResult => $this->executeLocked());
    }

    private function executeLocked(): ClearModulesOptimizeCacheResult
    {
        if (! $this->cache->exists()) {
            return new ClearModulesOptimizeCacheResult(cleared: false);
        }

        $this->diagnostics->lifecycleStarted(LifecycleOperation::ClearCache);

        try {
            $this->invalidator->flushAndReset();

            $this->diagnostics->lifecycleSucceeded(LifecycleOperation::ClearCache);

            return new ClearModulesOptimizeCacheResult(cleared: true);
        } catch (Throwable $e) {
            $this->diagnostics->lifecycleFailed(LifecycleOperation::ClearCache, exception: $e);

            throw $e;
        }
    }
}
