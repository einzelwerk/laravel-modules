<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Application\UseCases;

use Ewk\LaravelModules\Application\DTOs\InstallModuleResult;
use Ewk\LaravelModules\Application\Enums\LifecycleOperation;
use Ewk\LaravelModules\Application\Support\LifecycleRegistryInvalidator;
use Ewk\LaravelModules\Application\Support\ModuleDependencyGuard;
use Ewk\LaravelModules\Application\Support\ModuleDirectoryOperations;
use Ewk\LaravelModules\Application\Support\ModuleDirectoryPaths;
use Ewk\LaravelModules\Application\Support\ModuleSourcePreparer;
use Ewk\LaravelModules\Application\Support\ModuleMutationLock;
use Ewk\LaravelModules\Application\Support\PartialModuleRollback;
use Ewk\LaravelModules\Contracts\ModuleDiagnosticsInterface;
use Ewk\LaravelModules\Contracts\ModuleManifestRepositoryInterface;
use Ewk\LaravelModules\Contracts\ModuleRegistryInterface;
use Ewk\LaravelModules\Contracts\ModuleStateRepositoryInterface;
use Ewk\LaravelModules\Contracts\NamespaceResolverInterface;
use Ewk\LaravelModules\Exceptions\DirectoryOperationException;
use Ewk\LaravelModules\Exceptions\ModuleAlreadyExistsException;
use Ewk\LaravelModules\Exceptions\ModuleInstallException;
use Ewk\LaravelModules\Manifest\VO\FeatureValues;
use Ewk\LaravelModules\Manifest\VO\Module;
use Ewk\LaravelModules\Manifest\VO\ModuleOrigin;
use Ewk\LaravelModules\Manifest\VO\ModuleState;
use Ewk\LaravelModules\Manifest\VO\ModuleStateDocument;
use Ewk\LaravelModules\Support\Logging\NullModuleDiagnostics;
use Throwable;

final readonly class InstallModuleUseCase
{
    public function __construct(
        private ModuleRegistryInterface $registry,
        private ModuleManifestRepositoryInterface $manifestRepository,
        private ModuleStateRepositoryInterface $stateRepository,
        private ModuleSourcePreparer $sourcePreparer,
        private ModuleDirectoryPaths $paths,
        private ModuleDependencyGuard $dependencyGuard,
        private ModuleDirectoryOperations $directoryOps,
        private LifecycleRegistryInvalidator $invalidator,
        private NamespaceResolverInterface $namespaceResolver,
        private PartialModuleRollback $rollback,
        private ModuleDiagnosticsInterface $diagnostics = new NullModuleDiagnostics(),
        private ModuleMutationLock $mutationLock = new ModuleMutationLock(),
    ) {}

    public function execute(string $sourcePath, ?string $directory = null, bool $enabled = true): InstallModuleResult
    {
        $prepared = $this->sourcePreparer->prepare($sourcePath);

        try {
            $moduleName = $prepared->moduleName();

            return $this->mutationLock->runLifecycle($moduleName, function () use ($prepared, $moduleName, $directory, $enabled): InstallModuleResult {
                $this->assertNotInRegistry($moduleName);

                $this->diagnostics->lifecycleStarted(LifecycleOperation::Install, $moduleName, $prepared->sourceKind->value);

                try {
                    $targetRoot = $directory !== null
                        ? $this->paths->resolveTargetRoot($directory)
                        : $this->paths->defaultTargetRoot();

                    $targetPath = $this->paths->targetModulePath($targetRoot, $moduleName);

                    if ($this->directoryOps->exists($targetPath)) {
                        throw ModuleAlreadyExistsException::forPath($moduleName, $targetPath);
                    }

                    $namespace = $this->namespaceResolver->resolve($targetPath);

                    $candidateState = ModuleState::initialState(enabled: $enabled);

                    $candidate = Module::fromManifest(
                        path: $targetPath,
                        namespace: $namespace,
                        manifest: $prepared->manifest,
                        manifestPath: $prepared->manifestPath,
                        state: $candidateState,
                    );

                    $allModules = $this->registry->all();
                    $allModules[] = $candidate;
                    $this->dependencyGuard->assertGraphValid($allModules);
                    $this->invalidator->flushAndReset();

                    try {
                        $this->directoryOps->copyDirectory($prepared->path, $targetPath);
                    } catch (DirectoryOperationException $e) {
                        throw ModuleInstallException::forSource($prepared->path, $e->getMessage(), $e);
                    }

                    try {
                        $this->manifestRepository->writeManifest($candidate);

                        $values = new FeatureValues($candidate->features, []);
                        $origin = ModuleOrigin::forZip($candidate->meta->version, $prepared->checksum);
                        $this->stateRepository->writeDocument(
                            $candidate->name,
                            new ModuleStateDocument($candidateState, $values, $origin),
                        );
                    } catch (Throwable $e) {
                        $cleanupNote = $this->rollback->rollback($moduleName, $targetPath);

                        $this->diagnostics->lifecycleRolledBack(LifecycleOperation::Install, $moduleName, 'persistence');

                        throw ModuleInstallException::forModule(
                            $moduleName,
                            'persistence failed after copy.' . $cleanupNote,
                            $e,
                        );
                    }

                    $this->diagnostics->lifecycleSucceeded(LifecycleOperation::Install, $moduleName);

                    return new InstallModuleResult(
                        name: $candidate->name,
                        path: $targetPath,
                        enabled: $enabled,
                        sourceKind: $prepared->sourceKind,
                    );
                } catch (Throwable $e) {
                    $this->diagnostics->lifecycleFailed(LifecycleOperation::Install, $moduleName, $e);

                    throw $e;
                }
            });
        } finally {
            $this->sourcePreparer->cleanup($prepared);
        }
    }

    private function assertNotInRegistry(string $name): void
    {
        if ($this->registry->has($name)) {
            throw ModuleAlreadyExistsException::forName($name);
        }
    }
}
