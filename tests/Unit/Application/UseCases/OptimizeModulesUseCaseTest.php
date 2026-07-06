<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Unit\Application\UseCases;

use Ewk\LaravelModules\Application\Enums\LifecycleOperation;
use Ewk\LaravelModules\Tests\Support\SpyExceptionHandler;
use Ewk\LaravelModules\Application\UseCases\OptimizeModulesUseCase;
use Ewk\LaravelModules\Contracts\ModuleDiagnosticsInterface;
use Ewk\LaravelModules\Contracts\ModuleRegistryCacheInterface;
use Ewk\LaravelModules\Manifest\ManifestDocumentReader;
use Ewk\LaravelModules\Manifest\ManifestSettingsValidator;
use Ewk\LaravelModules\Manifest\ManifestValidator;
use Ewk\LaravelModules\Manifest\ModuleManifestRepository;
use Ewk\LaravelModules\Manifest\ModuleStateRepository;
use Ewk\LaravelModules\Registry\ModuleDirectoryScanner;
use Ewk\LaravelModules\Registry\ModuleRegistrySnapshotBuilder;
use Ewk\LaravelModules\Support\AtomicJsonWriter;
use Ewk\LaravelModules\Support\LocalFilesystem;
use Ewk\LaravelModules\Support\ModuleLayout;
use Ewk\LaravelModules\Support\ModuleStatePaths;
use Ewk\LaravelModules\Support\TopologicalSorter;
use Ewk\LaravelModules\Tests\Support\CreatesModuleFiles;
use Ewk\LaravelModules\Tests\Support\FakeNamespaceResolver;
use Illuminate\Filesystem\Filesystem;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(OptimizeModulesUseCase::class)]
#[Group('lifecycle')]
final class OptimizeModulesUseCaseTest extends TestCase
{
    use CreatesModuleFiles;
    use MockeryPHPUnitIntegration;

    private string $tempDir;

    private string $stateRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = sys_get_temp_dir() . '/laravel-modules-opt-uc-' . bin2hex(random_bytes(6));
        $this->stateRoot = $this->tempDir . '/storage/app/private/modules';
        mkdir($this->tempDir . '/app/Modules', 0755, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->tempDir);

        parent::tearDown();
    }

    #[Test]
    public function writesCacheFromFreshScan(): void
    {
        $this->writeModule('users', '1.0.0');
        $this->writeModule('blog', '1.0.0', ['users' => '^1.0']);

        $cache = Mockery::mock(ModuleRegistryCacheInterface::class);
        $cache->expects('write')
            ->once()
            ->withArgs(function (array $loadOrder): bool {
                return \count($loadOrder) === 2
                    && $loadOrder[0]->name === 'users'
                    && $loadOrder[1]->name === 'blog';
            })
            ->andReturn('/path/to/cache/modules.php');

        $result = $this->useCase($cache)->execute();

        self::assertSame('/path/to/cache/modules.php', $result->path);
        self::assertSame(2, $result->count);
    }

    #[Test]
    public function reportsEnabledDisabledSplitAndExistingStateRoot(): void
    {
        $this->writeModule('users', '1.0.0');
        $this->writeModule('blog', '1.0.0', enabled: false);

        $cache = Mockery::mock(ModuleRegistryCacheInterface::class);
        $cache->expects('write')->once()->andReturn('/cache/modules.php');

        $result = $this->useCase($cache)->execute();

        self::assertSame(1, $result->enabledCount);
        self::assertSame(1, $result->disabledCount);
        self::assertTrue($result->stateRootExists);
    }

    #[Test]
    public function reportsMissingStateRootWhenNoStateWasEverWritten(): void
    {
        // Manifest only — no state.json, so the state root directory does not
        // exist at all (the Docker "optimize before volume mount" marker).
        $this->writeModuleManifest($this->tempDir . '/app/Modules', 'blog', schema: []);

        $cache = Mockery::mock(ModuleRegistryCacheInterface::class);
        $cache->expects('write')->once()->andReturn('/cache/modules.php');

        $result = $this->useCase($cache)->execute();

        self::assertFalse($result->stateRootExists);
        self::assertSame(0, $result->enabledCount);
        self::assertSame(1, $result->disabledCount);
    }

    #[Test]
    public function returnsCorrectCountForSingleModule(): void
    {
        $this->writeModule('blog', '1.0.0');

        $cache = Mockery::mock(ModuleRegistryCacheInterface::class);
        $cache->expects('write')->once()->andReturn('/cache/modules.php');

        $result = $this->useCase($cache)->execute();

        self::assertSame(1, $result->count);
    }

    #[Test]
    public function emitsStartedThenSucceededOnceOnTheHappyPath(): void
    {
        $this->writeModule('blog', '1.0.0');

        $cache = Mockery::mock(ModuleRegistryCacheInterface::class);
        $cache->expects('write')->once()->andReturn('/cache/modules.php');

        /** @var ModuleDiagnosticsInterface&Mockery\MockInterface $diagnostics */
        $diagnostics = Mockery::spy(ModuleDiagnosticsInterface::class);

        $this->useCase($cache, $diagnostics)->execute();

        $diagnostics->shouldHaveReceived('lifecycleStarted')->once()->with(LifecycleOperation::Optimize);
        $diagnostics->shouldHaveReceived('lifecycleSucceeded')->once()->with(LifecycleOperation::Optimize);
        $diagnostics->shouldNotHaveReceived('lifecycleFailed');
    }

    private function useCase(
        ModuleRegistryCacheInterface $cache,
        ?ModuleDiagnosticsInterface $diagnostics = null,
    ): OptimizeModulesUseCase {
        $statePaths = new ModuleStatePaths(
            configuredStateRoot: $this->stateRoot,
            basePath: $this->tempDir,
        );
        $filesystem = new LocalFilesystem(new Filesystem());

        if ($diagnostics === null) {
            return new OptimizeModulesUseCase($this->builder(), $cache, $statePaths, $filesystem);
        }

        return new OptimizeModulesUseCase($this->builder(), $cache, $statePaths, $filesystem, $diagnostics);
    }

    private function builder(): ModuleRegistrySnapshotBuilder
    {
        $layout = new ModuleLayout();
        $validator = new ManifestValidator(new ManifestSettingsValidator());

        $stateRepo = new ModuleStateRepository(
            paths: new ModuleStatePaths(
                configuredStateRoot: $this->stateRoot,
                basePath: $this->tempDir,
            ),
            writer: new AtomicJsonWriter(),
            filesystem: new LocalFilesystem(new Filesystem()),
        );

        return new ModuleRegistrySnapshotBuilder(
            scanner: new ModuleDirectoryScanner(
                directories: ['app/Modules'],
                filesystem: new LocalFilesystem(new Filesystem()),
                layout: $layout,
                basePath: $this->tempDir,
                appPath: $this->tempDir . '/app',
            ),
            manifests: new ModuleManifestRepository(
                layout: $layout,
                writer: new AtomicJsonWriter(),
                validator: $validator,
                namespaceResolver: new FakeNamespaceResolver($this->tempDir),
                documentReader: new ManifestDocumentReader(),
                stateRepository: $stateRepo,
                filesystem: new LocalFilesystem(new Filesystem()),
            ),
            sorter: new TopologicalSorter(),
            exceptionHandler: new SpyExceptionHandler(),
        );
    }

    /**
     * @param array<string, string> $dependencies
     */
    private function writeModule(string $name, string $version, array $dependencies = [], bool $enabled = true): void
    {
        $this->writeModuleManifest($this->tempDir . '/app/Modules', $name, $version, $dependencies, schema: []);
        $this->writeModuleState($this->stateRoot, $name, $enabled, values: new stdClass());
    }

}
