<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Support;

use Ewk\LaravelModules\Application\Support\LifecycleRegistryInvalidator;
use Ewk\LaravelModules\Application\Support\ModuleDependencyGuard;
use Ewk\LaravelModules\Application\Support\ModuleDirectoryOperations;
use Ewk\LaravelModules\Application\Support\ModuleDirectoryPaths;
use Ewk\LaravelModules\Application\Support\ModuleSourcePreparer;
use Ewk\LaravelModules\Manifest\ManifestDocumentReader;
use Ewk\LaravelModules\Manifest\ManifestSettingsValidator;
use Ewk\LaravelModules\Manifest\ManifestValidator;
use Ewk\LaravelModules\Manifest\ModuleManifestRepository;
use Ewk\LaravelModules\Manifest\ModuleRegistry;
use Ewk\LaravelModules\Manifest\ModuleStateRepository;
use Ewk\LaravelModules\Contracts\ModuleRegistryCacheInterface;
use Ewk\LaravelModules\Registry\ModuleDirectoryScanner;
use Ewk\LaravelModules\Registry\ModuleRegistryCache;
use Ewk\LaravelModules\Registry\ModuleRegistrySnapshotBuilder;
use Ewk\LaravelModules\Support\AtomicJsonWriter;
use Ewk\LaravelModules\Support\AtomicFileWriter;
use Ewk\LaravelModules\Support\FileLock;
use Ewk\LaravelModules\Support\LocalFilesystem;
use Ewk\LaravelModules\Support\ModuleLayout;
use Ewk\LaravelModules\Support\ModulePathsConfig;
use Ewk\LaravelModules\Support\ModuleStatePaths;
use Ewk\LaravelModules\Support\TopologicalSorter;
use Ewk\LaravelModules\Support\ZipExtractor;
use Illuminate\Config\Repository;
use Illuminate\Filesystem\Filesystem;
use RuntimeException;

/**
 * Using class must define: private string $tempDir; private string $stateRoot;
 */
trait CreatesLifecycleEnvironment
{
    /**
     * @param array<int, string> $directories
     */
    protected function lifecycleConfig(
        array $directories = ['app/Modules'],
        ?string $backupPath = null,
    ): Repository {
        return new Repository(['modules' => ['paths' => [
            'directories' => $directories,
            'state' => $this->stateRoot,
            'backup' => $backupPath ?? $this->tempDir . '/storage/app/module-backups',
        ]]]);
    }

    protected function lifecycleStateRepository(Repository $config): ModuleStateRepository
    {
        $paths = new ModuleStatePaths(
            configuredStateRoot: $this->lifecyclePathsConfig($config)->stateRoot(),
            basePath: $this->tempDir,
        );
        $locks = new FileLock($paths->lockRoot());

        return new ModuleStateRepository(
            paths: $paths,
            writer: new AtomicJsonWriter(new AtomicFileWriter($locks)),
            filesystem: new LocalFilesystem(new Filesystem()),
            locks: $locks,
        );
    }

    protected function lifecycleManifestRepository(ModuleStateRepository $stateRepo): ModuleManifestRepository
    {
        return new ModuleManifestRepository(
            layout: new ModuleLayout(),
            writer: new AtomicJsonWriter(),
            validator: new ManifestValidator(new ManifestSettingsValidator()),
            namespaceResolver: new FakeNamespaceResolver($this->tempDir),
            documentReader: new ManifestDocumentReader(),
            stateRepository: $stateRepo,
            filesystem: new LocalFilesystem(new Filesystem()),
        );
    }

    protected function lifecycleRegistryCache(ModuleStateRepository $stateRepo): ModuleRegistryCache
    {
        return new ModuleRegistryCache(
            validator: new ManifestValidator(new ManifestSettingsValidator()),
            layout: new ModuleLayout(),
            stateRepository: $stateRepo,
            basePath: $this->tempDir,
            exceptionHandler: new SpyExceptionHandler(),
        );
    }

    protected function lifecycleSnapshotBuilder(
        ModuleManifestRepository $manifests,
        Repository $config,
    ): ModuleRegistrySnapshotBuilder {
        return new ModuleRegistrySnapshotBuilder(
            scanner: new ModuleDirectoryScanner(
                directories: $this->lifecyclePathsConfig($config)->directories(),
                filesystem: new LocalFilesystem(new Filesystem()),
                layout: new ModuleLayout(),
                basePath: $this->tempDir,
                appPath: $this->tempDir . '/app',
            ),
            manifests: $manifests,
            sorter: new TopologicalSorter(),
            exceptionHandler: new SpyExceptionHandler(),
        );
    }

    protected function lifecycleRegistry(
        ModuleManifestRepository $manifests,
        ModuleStateRepository $stateRepo,
        Repository $config,
    ): ModuleRegistry {
        return new ModuleRegistry(
            builder: $this->lifecycleSnapshotBuilder($manifests, $config),
            cache: $this->lifecycleRegistryCache($stateRepo),
        );
    }

    protected function lifecycleDirectoryPaths(Repository $config): ModuleDirectoryPaths
    {
        $paths = $this->lifecyclePathsConfig($config);

        return new ModuleDirectoryPaths(
            directories: $paths->directories(),
            basePath: $this->tempDir,
            appPath: $this->tempDir . '/app',
            configuredBackupRoot: $paths->backupRoot(),
        );
    }

    /**
     * Build the path config from the test config through the same validating
     * resolver the production composition root uses, so invalid config fails
     * identically in tests and at runtime.
     */
    private function lifecyclePathsConfig(Repository $config): ModulePathsConfig
    {
        return ModulePathsConfig::fromRepository($config);
    }

    protected function lifecycleDirectoryOps(ModuleDirectoryPaths $paths): ModuleDirectoryOperations
    {
        return new ModuleDirectoryOperations(new LocalFilesystem(new Filesystem()), $paths);
    }

    protected function lifecycleDependencyGuard(ModuleRegistry $registry): ModuleDependencyGuard
    {
        return new ModuleDependencyGuard($registry, new TopologicalSorter());
    }

    protected function lifecycleInvalidator(ModuleRegistryCache $cache, ModuleRegistry $registry): LifecycleRegistryInvalidator
    {
        return new LifecycleRegistryInvalidator($cache, $registry);
    }

    protected function lifecycleFailingInvalidator(ModuleRegistry $registry): LifecycleRegistryInvalidator
    {
        $cache = new class implements ModuleRegistryCacheInterface {
            public function cachePath(): string
            {
                return '/failing/modules.php';
            }

            public function exists(): bool
            {
                return true;
            }

            public function load(): array
            {
                return ['modules' => [], 'loadOrder' => []];
            }

            public function write(array $loadOrder): string
            {
                return $this->cachePath();
            }

            public function forget(): void
            {
                throw new RuntimeException('cache forget failed');
            }
        };

        return new LifecycleRegistryInvalidator($cache, $registry);
    }

    protected function lifecycleSourcePreparer(): ModuleSourcePreparer
    {
        $filesystem = new LocalFilesystem(new Filesystem());

        return new ModuleSourcePreparer(
            new ManifestDocumentReader(),
            new ManifestValidator(new ManifestSettingsValidator()),
            new ZipExtractor($filesystem),
            $filesystem,
        );
    }

    protected function lifecycleNamespaceResolver(): FakeNamespaceResolver
    {
        return new FakeNamespaceResolver($this->tempDir);
    }
}
