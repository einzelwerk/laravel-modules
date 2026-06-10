<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Unit\Registry;

use Ewk\LaravelModules\Contracts\ModuleDiagnosticsInterface;
use Ewk\LaravelModules\Manifest\ManifestDocumentReader;
use Ewk\LaravelModules\Manifest\ManifestSettingsValidator;
use Ewk\LaravelModules\Manifest\ManifestValidator;
use Ewk\LaravelModules\Manifest\ModuleManifestRepository;
use Ewk\LaravelModules\Manifest\ModuleStateRepository;
use Ewk\LaravelModules\Registry\ModuleDirectoryScanner;
use Ewk\LaravelModules\Registry\ModuleRegistrySnapshotBuilder;
use Ewk\LaravelModules\Support\AtomicJsonWriter;
use Ewk\LaravelModules\Support\LocalFilesystem;
use Ewk\LaravelModules\Support\Logging\NullModuleDiagnostics;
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

#[CoversClass(ModuleRegistrySnapshotBuilder::class)]
#[Group('registry')]
final class ModuleRegistrySnapshotBuilderTest extends TestCase
{
    use CreatesModuleFiles;
    use MockeryPHPUnitIntegration;

    private string $tempDir;

    private string $stateRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = sys_get_temp_dir() . '/laravel-modules-builder-' . bin2hex(random_bytes(6));
        $this->stateRoot = $this->tempDir . '/storage/app/private/modules';
        mkdir($this->tempDir . '/app/Modules', 0755, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->tempDir);

        parent::tearDown();
    }

    #[Test]
    public function scansDirectoriesAndReturnsSortedSnapshot(): void
    {
        $this->writeModule('users', '1.2.0');
        $this->writeModule('blog', '1.0.0', ['users' => '^1.0']);

        $builder = $this->builder();
        $snapshot = $builder->build();

        self::assertSame(2, $snapshot->count());
        self::assertSame(['users', 'blog'], array_map(
            static fn($m): string => $m->name,
            $snapshot->all(),
        ));
    }

    #[Test]
    public function returnsEmptySnapshotForNoModules(): void
    {
        $builder = $this->builder();
        $snapshot = $builder->build();

        self::assertSame(0, $snapshot->count());
        self::assertSame([], $snapshot->all());
    }

    #[Test]
    public function ignoresDirectoriesWithoutManifest(): void
    {
        mkdir($this->tempDir . '/app/Modules/Empty', 0755, true);
        $this->writeModule('blog', '1.0.0');

        $builder = $this->builder();
        $snapshot = $builder->build();

        self::assertSame(1, $snapshot->count());
        self::assertSame('blog', $snapshot->find('blog')->name);
    }

    #[Test]
    public function reportsDiscoveredModulesAndCompletionToDiagnostics(): void
    {
        $this->writeModule('users', '1.2.0');
        $this->writeModule('blog', '1.0.0', ['users' => '^1.0']);

        /** @var ModuleDiagnosticsInterface&Mockery\MockInterface $diagnostics */
        $diagnostics = Mockery::spy(ModuleDiagnosticsInterface::class);

        $this->builder($diagnostics)->build();

        $diagnostics->shouldHaveReceived('discoveryModuleFound')->twice();
        $diagnostics->shouldHaveReceived('discoveryCompleted')->once()->with(2, 2, 0);
    }

    private function builder(?ModuleDiagnosticsInterface $diagnostics = null): ModuleRegistrySnapshotBuilder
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
            diagnostics: $diagnostics ?? new NullModuleDiagnostics(),
        );
    }

    /**
     * @param array<string, string> $dependencies
     */
    private function writeModule(string $name, string $version, array $dependencies = []): void
    {
        $this->writeModuleManifest($this->tempDir . '/app/Modules', $name, $version, $dependencies, schema: []);
        $this->writeModuleState($this->stateRoot, $name, values: new stdClass());
    }

}
