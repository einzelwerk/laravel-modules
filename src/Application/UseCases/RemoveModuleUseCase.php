<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Application\UseCases;

use Ewk\LaravelModules\Application\DTOs\RemoveModuleResult;
use Ewk\LaravelModules\Application\Enums\LifecycleOperation;
use Ewk\LaravelModules\Application\Enums\RemoveStrategy;
use Ewk\LaravelModules\Application\Support\LifecycleRegistryInvalidator;
use Ewk\LaravelModules\Application\Support\ModuleDependencyGuard;
use Ewk\LaravelModules\Application\Support\ModuleDirectoryOperations;
use Ewk\LaravelModules\Application\Support\ModuleMutationLock;
use Ewk\LaravelModules\Contracts\ModuleDiagnosticsInterface;
use Ewk\LaravelModules\Contracts\ModuleRegistryInterface;
use Ewk\LaravelModules\Contracts\ModuleStateRepositoryInterface;
use Ewk\LaravelModules\Exceptions\DirectoryOperationException;
use Ewk\LaravelModules\Exceptions\ModuleRemoveException;
use Ewk\LaravelModules\Manifest\VO\Module;
use Ewk\LaravelModules\Support\Logging\NullModuleDiagnostics;
use Throwable;

final readonly class RemoveModuleUseCase
{
    public function __construct(
        private ModuleRegistryInterface $registry,
        private ModuleStateRepositoryInterface $stateRepository,
        private ModuleDependencyGuard $dependencyGuard,
        private ModuleDirectoryOperations $directoryOps,
        private LifecycleRegistryInvalidator $invalidator,
        private ModuleDiagnosticsInterface $diagnostics = new NullModuleDiagnostics(),
        private ModuleMutationLock $mutationLock = new ModuleMutationLock(),
    ) {}

    public function execute(string $moduleName, RemoveStrategy $strategy = RemoveStrategy::Backup): RemoveModuleResult
    {
        return $this->mutationLock->runLifecycle($moduleName, function () use ($moduleName, $strategy): RemoveModuleResult {
            $module = $this->registry->find($moduleName);
            $this->dependencyGuard->assertCanRemove($module);
            $this->diagnostics->lifecycleStarted(LifecycleOperation::Remove, $moduleName);

            try {
                $this->invalidator->flushAndReset();
                $backupPath = $strategy === RemoveStrategy::Permanent
                ? $this->removePermanently($module)
                : $this->removeWithBackup($module);

                $this->diagnostics->lifecycleSucceeded(LifecycleOperation::Remove, $moduleName);

                return new RemoveModuleResult(
                    name: $moduleName,
                    removedPath: $module->path,
                    backupPath: $backupPath,
                );
            } catch (Throwable $e) {
                $this->diagnostics->lifecycleFailed(LifecycleOperation::Remove, $moduleName, $e);

                throw $e;
            }
        });
    }

    private function removePermanently(Module $module): null
    {
        $existingStateDocument = $this->stateRepository->read($module->name, $module);

        try {
            $this->stateRepository->delete($module->name);
        } catch (Throwable $e) {
            throw ModuleRemoveException::forModule(
                $module->name,
                'state deletion failed, module directory was not touched.',
                $e,
            );
        }

        try {
            $this->directoryOps->deleteDirectory($module->path);
        } catch (DirectoryOperationException $e) {
            try {
                $this->stateRepository->writeDocument($module->name, $existingStateDocument);
            } catch (Throwable $restoreError) {
                throw ModuleRemoveException::forModule(
                    $module->name,
                    "state deleted and directory removal failed, state restore also failed. Orphaned directory at [{$module->path}]. Restore error: {$restoreError->getMessage()}",
                    $e,
                );
            }

            $this->diagnostics->lifecycleRolledBack(LifecycleOperation::Remove, $module->name, 'directory_removal');

            throw ModuleRemoveException::forModule(
                $module->name,
                "directory removal failed, restored state. Directory at [{$module->path}].",
                $e,
            );
        }

        return null;
    }

    private function removeWithBackup(Module $module): string
    {
        try {
            $backupPath = $this->directoryOps->moveToBackup($module->path, $module->name);
        } catch (DirectoryOperationException $e) {
            throw ModuleRemoveException::forModule($module->name, $e->getMessage(), $e);
        }

        $this->diagnostics->lifecycleBackupCreated(LifecycleOperation::Remove, $module->name, $backupPath);

        try {
            $this->stateRepository->moveToBackup($module->name, $backupPath);
        } catch (Throwable $e) {
            try {
                $this->directoryOps->restoreBackup($backupPath, $module->path);
            } catch (Throwable $restoreError) {
                throw ModuleRemoveException::forModule(
                    $module->name,
                    "state backup failed and restore also failed. Module backup at [{$backupPath}]. Original error: {$e->getMessage()}. Restore error: {$restoreError->getMessage()}",
                    $e,
                );
            }

            $this->diagnostics->lifecycleRolledBack(LifecycleOperation::Remove, $module->name, 'state_backup');

            throw ModuleRemoveException::forModule(
                $module->name,
                'state backup failed, restored module from backup.',
                $e,
            );
        }

        return $backupPath;
    }
}
