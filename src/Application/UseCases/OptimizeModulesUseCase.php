<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Application\UseCases;

use Ewk\LaravelModules\Application\DTOs\OptimizeModulesResult;
use Ewk\LaravelModules\Application\Enums\LifecycleOperation;
use Ewk\LaravelModules\Contracts\ModuleDiagnosticsInterface;
use Ewk\LaravelModules\Contracts\ModuleRegistryCacheInterface;
use Ewk\LaravelModules\Registry\ModuleRegistrySnapshotBuilder;
use Ewk\LaravelModules\Support\Logging\NullModuleDiagnostics;
use Throwable;

final readonly class OptimizeModulesUseCase
{
    public function __construct(
        private ModuleRegistrySnapshotBuilder $builder,
        private ModuleRegistryCacheInterface $cache,
        private ModuleDiagnosticsInterface $diagnostics = new NullModuleDiagnostics(),
    ) {}

    public function execute(): OptimizeModulesResult
    {
        $this->diagnostics->lifecycleStarted(LifecycleOperation::Optimize);

        try {
            $snapshot = $this->builder->build();
            $cachePath = $this->cache->write($snapshot->all());

            $this->diagnostics->lifecycleSucceeded(LifecycleOperation::Optimize);

            return new OptimizeModulesResult(
                path: $cachePath,
                count: $snapshot->count(),
            );
        } catch (Throwable $e) {
            $this->diagnostics->lifecycleFailed(LifecycleOperation::Optimize, exception: $e);

            throw $e;
        }
    }
}
