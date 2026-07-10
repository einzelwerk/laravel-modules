<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Application\UseCases;

use Ewk\LaravelModules\Application\Enums\LifecycleOperation;
use Ewk\LaravelModules\Application\Support\LifecycleRegistryInvalidator;
use Ewk\LaravelModules\Application\Support\ModuleDependencyGuard;
use Ewk\LaravelModules\Application\Support\ModuleMutationLock;
use Ewk\LaravelModules\Contracts\ModuleDiagnosticsInterface;
use Ewk\LaravelModules\Contracts\ModuleRegistryInterface;
use Ewk\LaravelModules\Contracts\ModuleStateRepositoryInterface;
use Ewk\LaravelModules\Exceptions\ModuleAlreadyDisabledException;
use Ewk\LaravelModules\Manifest\VO\Module;
use Ewk\LaravelModules\Manifest\VO\ModuleState;
use Ewk\LaravelModules\Support\Logging\NullModuleDiagnostics;
use Throwable;

final readonly class DisableModuleUseCase
{
    public function __construct(
        private ModuleRegistryInterface $registry,
        private ModuleStateRepositoryInterface $stateRepository,
        private ModuleDependencyGuard $dependencyGuard,
        private LifecycleRegistryInvalidator $invalidator,
        private ModuleDiagnosticsInterface $diagnostics = new NullModuleDiagnostics(),
        private ModuleMutationLock $mutationLock = new ModuleMutationLock(),
    ) {}

    public function execute(string $moduleName): Module
    {
        return $this->mutationLock->runLifecycle($moduleName, function () use ($moduleName): Module {
            $module = $this->registry->find($moduleName);

            if (! $module->isEnabled()) {
                throw ModuleAlreadyDisabledException::forModule($moduleName);
            }

            $this->dependencyGuard->assertCanDisable($module);
            $this->diagnostics->lifecycleStarted(LifecycleOperation::Disable, $moduleName);

            try {
                $newState = ModuleState::updatedFrom($module->state)->withEnabled(false);

                $this->invalidator->flushAndReset();
                $updated = $this->stateRepository->writeState($module, $newState);

                $this->diagnostics->lifecycleSucceeded(LifecycleOperation::Disable, $moduleName);

                return $updated;
            } catch (Throwable $e) {
                $this->diagnostics->lifecycleFailed(LifecycleOperation::Disable, $moduleName, $e);

                throw $e;
            }
        });
    }
}
