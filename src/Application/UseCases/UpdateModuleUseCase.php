<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Application\UseCases;

use Ewk\LaravelModules\Application\DTOs\SkippedFeatureValue;
use Ewk\LaravelModules\Application\DTOs\UpdateModuleResult;
use Ewk\LaravelModules\Application\Enums\LifecycleOperation;
use Ewk\LaravelModules\Application\Support\LifecycleRegistryInvalidator;
use Ewk\LaravelModules\Application\Support\ModuleDependencyGuard;
use Ewk\LaravelModules\Application\Support\ModuleDirectoryOperations;
use Ewk\LaravelModules\Application\Support\ModuleSourcePreparer;
use Ewk\LaravelModules\Application\Support\ModuleMutationLock;
use Ewk\LaravelModules\Contracts\ModuleDiagnosticsInterface;
use Ewk\LaravelModules\Contracts\ModuleManifestRepositoryInterface;
use Ewk\LaravelModules\Contracts\ModuleRegistryInterface;
use Ewk\LaravelModules\Contracts\ModuleStateRepositoryInterface;
use Ewk\LaravelModules\Exceptions\DirectoryOperationException;
use Ewk\LaravelModules\Exceptions\ModuleUpdateException;
use Ewk\LaravelModules\Manifest\VO\FeatureSchema;
use Ewk\LaravelModules\Manifest\VO\FeatureValues;
use Ewk\LaravelModules\Manifest\VO\Module;
use Ewk\LaravelModules\Manifest\VO\ModuleOrigin;
use Ewk\LaravelModules\Manifest\VO\ModuleState;
use Ewk\LaravelModules\Manifest\VO\ModuleStateDocument;
use Ewk\LaravelModules\Support\Logging\NullModuleDiagnostics;
use Throwable;

final readonly class UpdateModuleUseCase
{
    public function __construct(
        private ModuleRegistryInterface $registry,
        private ModuleManifestRepositoryInterface $manifestRepository,
        private ModuleStateRepositoryInterface $stateRepository,
        private ModuleSourcePreparer $sourcePreparer,
        private ModuleDependencyGuard $dependencyGuard,
        private ModuleDirectoryOperations $directoryOps,
        private LifecycleRegistryInvalidator $invalidator,
        private ModuleDiagnosticsInterface $diagnostics = new NullModuleDiagnostics(),
        private ModuleMutationLock $mutationLock = new ModuleMutationLock(),
    ) {}

    public function execute(string $moduleName, string $sourcePath): UpdateModuleResult
    {
        $prepared = $this->sourcePreparer->prepare($sourcePath);

        try {
            return $this->mutationLock->runLifecycle($moduleName, function () use ($moduleName, $prepared): UpdateModuleResult {
                $existingModule = $this->registry->find($moduleName);
                $sourceName = $prepared->moduleName();
                if ($sourceName !== $moduleName) {
                    throw ModuleUpdateException::nameMismatch($moduleName, $sourceName);
                }

                $this->diagnostics->lifecycleStarted(LifecycleOperation::Update, $moduleName, $prepared->sourceKind->value);

                try {
                    $preservedState = ModuleState::updatedFrom($existingModule->state);

                    $candidate = Module::fromManifest(
                        path: $existingModule->path,
                        namespace: $existingModule->namespace,
                        manifest: $prepared->manifest,
                        manifestPath: $prepared->manifestPath,
                        state: $preservedState,
                    );

                    $allModules = $this->registry->all();
                    $candidateGraph = array_map(
                        static fn(Module $m): Module => $m->name === $moduleName ? $candidate : $m,
                        $allModules,
                    );
                    $this->dependencyGuard->assertGraphValid($candidateGraph);

                    $existingStateDocument = $this->stateRepository->read($existingModule->name, $existingModule);
                    $existingValues = $existingStateDocument->values;

                    $updatedOrigin = ModuleOrigin::forZip($candidate->meta->version, $prepared->checksum);
                    $this->invalidator->flushAndReset();

                    try {
                        $backupPath = $this->directoryOps->replaceDirectoryWithBackup(
                            $existingModule->path,
                            $prepared->path,
                            $moduleName,
                        );
                    } catch (DirectoryOperationException $e) {
                        throw ModuleUpdateException::forModule($moduleName, $e->getMessage(), $e);
                    }

                    $this->diagnostics->lifecycleBackupCreated(LifecycleOperation::Update, $moduleName, $backupPath);

                    try {
                        $this->manifestRepository->writeManifest($candidate);

                        [$mergedValues, $skippedDetails] = $this->mergeValues(
                            $existingValues,
                            $candidate->features,
                            $candidate->name,
                            $candidate->manifestPath(),
                        );

                        $this->stateRepository->writeDocument(
                            $moduleName,
                            new ModuleStateDocument($preservedState, $mergedValues, $updatedOrigin),
                        );
                    } catch (Throwable $e) {
                        try {
                            $this->directoryOps->restoreBackup($backupPath, $existingModule->path);
                            $this->stateRepository->writeDocument($existingModule->name, $existingStateDocument);
                        } catch (Throwable $restoreError) {
                            throw ModuleUpdateException::forModule(
                                $moduleName,
                                "persistence failed and restore also failed. Backup remains at [{$backupPath}]. "
                                . "Original error: {$e->getMessage()}. Restore error: {$restoreError->getMessage()}",
                                $e,
                            );
                        }

                        $this->diagnostics->lifecycleRolledBack(LifecycleOperation::Update, $moduleName, 'persistence');

                        throw ModuleUpdateException::forModule(
                            $moduleName,
                            'persistence failed after directory replacement, restored from backup.',
                            $e,
                        );
                    }

                    $this->directoryOps->tryDeleteDirectory($backupPath);

                    $this->diagnostics->lifecycleSucceeded(LifecycleOperation::Update, $moduleName);

                    return new UpdateModuleResult(
                        name: $moduleName,
                        oldVersion: $existingModule->meta->version,
                        newVersion: $candidate->meta->version,
                        skippedValues: $skippedDetails,
                        path: $existingModule->path,
                    );
                } catch (Throwable $e) {
                    $this->diagnostics->lifecycleFailed(LifecycleOperation::Update, $moduleName, $e);

                    throw $e;
                }
            });
        } finally {
            $this->sourcePreparer->cleanup($prepared);
        }
    }

    /**
     * @return array{0: FeatureValues, 1: list<SkippedFeatureValue>}
     */
    private function mergeValues(
        FeatureValues $existingValues,
        FeatureSchema $newSchema,
        string $moduleName,
        string $manifestPath,
    ): array {
        $existingArray = $existingValues->toArray();
        $newSchemaDefinitions = $newSchema->all();
        $merged = [];
        $skipped = [];

        foreach ($existingArray as $key => $value) {
            if (! isset($newSchemaDefinitions[$key])) {
                $skipped[] = new SkippedFeatureValue($key, 'removed from schema');

                continue;
            }

            $definition = $newSchemaDefinitions[$key];

            try {
                $merged[$key] = $definition->normalize($value, $manifestPath);
            } catch (Throwable $e) {
                $skipped[] = new SkippedFeatureValue($key, 'invalid value: ' . $e->getMessage());
            }
        }

        return [
            FeatureValues::fromArray($merged, $newSchema, $moduleName, $manifestPath),
            $skipped,
        ];
    }
}
