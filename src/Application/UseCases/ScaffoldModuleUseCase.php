<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Application\UseCases;

use Ewk\LaravelModules\Application\DTOs\ScaffoldModuleConfig;
use Ewk\LaravelModules\Application\DTOs\ScaffoldModuleResult;
use Ewk\LaravelModules\Application\Enums\LifecycleOperation;
use Ewk\LaravelModules\Application\Support\LifecycleRegistryInvalidator;
use Ewk\LaravelModules\Application\Support\ModuleDirectoryOperations;
use Ewk\LaravelModules\Application\Support\ModuleDirectoryPaths;
use Ewk\LaravelModules\Application\Support\ModuleSkeletonBuilder;
use Ewk\LaravelModules\Application\Support\ModuleMutationLock;
use Ewk\LaravelModules\Application\Support\PartialModuleRollback;
use Ewk\LaravelModules\Contracts\ModuleDiagnosticsInterface;
use Ewk\LaravelModules\Contracts\ModuleManifestRepositoryInterface;
use Ewk\LaravelModules\Contracts\ModuleRegistryInterface;
use Ewk\LaravelModules\Contracts\ModuleStateRepositoryInterface;
use Ewk\LaravelModules\Contracts\NamespaceResolverInterface;
use Ewk\LaravelModules\Exceptions\DirectoryOperationException;
use Ewk\LaravelModules\Exceptions\ModuleAlreadyExistsException;
use Ewk\LaravelModules\Exceptions\ModuleScaffoldException;
use Ewk\LaravelModules\Manifest\Enums\ModuleKind;
use Ewk\LaravelModules\Manifest\ManifestValidator;
use Ewk\LaravelModules\Manifest\Parsing\ManifestFieldReader;
use Ewk\LaravelModules\Manifest\VO\FeatureSchema;
use Ewk\LaravelModules\Manifest\VO\FeatureValues;
use Ewk\LaravelModules\Manifest\VO\ManifestMeta;
use Ewk\LaravelModules\Manifest\VO\Module;
use Ewk\LaravelModules\Manifest\VO\ModuleDependencies;
use Ewk\LaravelModules\Manifest\VO\ModuleOrigin;
use Ewk\LaravelModules\Manifest\VO\ModuleState;
use Ewk\LaravelModules\Manifest\VO\ModuleStateDocument;
use Ewk\LaravelModules\Manifest\VO\Version;
use Ewk\LaravelModules\Support\Logging\NullModuleDiagnostics;
use Ewk\LaravelModules\Support\PathNormalizer;
use Illuminate\Support\Str;
use Throwable;

final readonly class ScaffoldModuleUseCase
{
    private const string DEFAULT_VERSION = '1.0.0';

    public function __construct(
        private ModuleRegistryInterface $registry,
        private ModuleManifestRepositoryInterface $manifestRepository,
        private ModuleStateRepositoryInterface $stateRepository,
        private NamespaceResolverInterface $namespaceResolver,
        private ModuleDirectoryPaths $paths,
        private LifecycleRegistryInvalidator $invalidator,
        private ModuleSkeletonBuilder $skeletonBuilder,
        private ModuleDirectoryOperations $directoryOps,
        private PartialModuleRollback $rollback,
        private ModuleDiagnosticsInterface $diagnostics = new NullModuleDiagnostics(),
        private ModuleMutationLock $mutationLock = new ModuleMutationLock(),
    ) {}

    public function execute(ScaffoldModuleConfig $config): ScaffoldModuleResult
    {
        $this->validateName($config->name);

        $targetRoot = $config->directory !== null
            ? $this->paths->resolveTargetRoot($config->directory)
            : $this->paths->defaultTargetRoot();

        $targetPath = $this->paths->targetModulePath($targetRoot, $config->name);

        $namespace = $this->namespaceResolver->resolve($targetPath);
        $studlyName = Str::studly($config->name);
        $resolvedKind = $config->kind ?? $this->inferKind($targetRoot);

        return $this->mutationLock->runLifecycle($config->name, function () use ($config, $targetPath, $namespace, $studlyName, $resolvedKind): ScaffoldModuleResult {
            $this->assertNotExists($config->name, $targetPath, $config->force);

            $this->diagnostics->lifecycleStarted(LifecycleOperation::Scaffold, $config->name);

            try {
                $this->invalidator->flushAndReset();

                if ($config->force && $this->directoryOps->exists($targetPath)) {
                    try {
                        $this->directoryOps->deleteDirectory($targetPath);
                    } catch (DirectoryOperationException $e) {
                        throw ModuleScaffoldException::forModule($config->name, "failed to remove existing directory [{$targetPath}].", $e);
                    }
                }

                try {
                    $this->skeletonBuilder->build($targetPath, $namespace, $studlyName, $config->name, $config->components);

                    $state = ModuleState::initialState(enabled: $config->enabled);

                    $module = new Module(
                        name: $config->name,
                        displayName: $studlyName,
                        namespace: $namespace,
                        path: $targetPath,
                        schemaVersion: ManifestValidator::CURRENT_SCHEMA_VERSION,
                        meta: new ManifestMeta(
                            name: $config->name,
                            displayName: $studlyName,
                            kind: $resolvedKind,
                            version: new Version(self::DEFAULT_VERSION),
                            author: null,
                            description: null,
                            license: null,
                            dependencies: new ModuleDependencies([]),
                            group: $config->group,
                        ),
                        state: $state,
                        features: new FeatureSchema([]),
                    );

                    $this->manifestRepository->writeManifest($module);

                    $values = new FeatureValues($module->features, []);
                    $origin = ModuleOrigin::forLocal($module->meta->version);
                    $this->stateRepository->writeDocument($config->name, new ModuleStateDocument($state, $values, $origin));
                } catch (Throwable $e) {
                    $cleanupNote = $this->rollback->rollback($config->name, $targetPath);

                    $this->diagnostics->lifecycleRolledBack(LifecycleOperation::Scaffold, $config->name, 'scaffold');

                    if ($e instanceof ModuleScaffoldException) {
                        throw $e;
                    }

                    throw ModuleScaffoldException::forModule(
                        $config->name,
                        'scaffold failed.' . $cleanupNote,
                        $e,
                    );
                }

                $this->diagnostics->lifecycleSucceeded(LifecycleOperation::Scaffold, $config->name);

                $providerClass = $namespace . '\\Providers\\' . $studlyName . 'ServiceProvider';

                return new ScaffoldModuleResult(
                    name: $config->name,
                    path: $targetPath,
                    enabled: $config->enabled,
                    providerClass: $providerClass,
                );
            } catch (Throwable $e) {
                $this->diagnostics->lifecycleFailed(LifecycleOperation::Scaffold, $config->name, $e);

                throw $e;
            }
        });
    }

    private function validateName(string $name): void
    {
        try {
            ManifestFieldReader::assertModuleName($name, 'meta.name', 'scaffold');
        } catch (Throwable $e) {
            throw ModuleScaffoldException::forModule($name, 'invalid module name — must be lowercase snake_case.', $e);
        }
    }

    private function inferKind(string $targetRoot): ModuleKind
    {
        $lastSegment = basename($targetRoot);

        return match ($lastSegment) {
            'Integrations' => ModuleKind::Integration,
            'Subsystems' => ModuleKind::Subsystem,
            default => ModuleKind::Module,
        };
    }

    private function assertNotExists(string $name, string $targetPath, bool $force): void
    {
        if ($this->registry->has($name)) {
            if (! $force) {
                throw ModuleAlreadyExistsException::forName($name);
            }

            $existing = $this->registry->find($name);

            if (PathNormalizer::normalize($existing->path) !== PathNormalizer::normalize($targetPath)) {
                throw ModuleAlreadyExistsException::forName($name);
            }
        }

        if (! $force && $this->directoryOps->exists($targetPath)) {
            throw ModuleAlreadyExistsException::forPath($name, $targetPath);
        }
    }
}
