<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Unit\Registry;

use Ewk\LaravelModules\Contracts\ModuleDiagnosticsInterface;
use Ewk\LaravelModules\Exceptions\InvalidManifestException;
use Ewk\LaravelModules\Exceptions\InvalidModuleStateException;
use Ewk\LaravelModules\Exceptions\ModuleRegistryException;
use Ewk\LaravelModules\Tests\Support\SpyExceptionHandler;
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

    #[Test]
    public function skipsModuleWithInvalidManifestAndKeepsTheRest(): void
    {
        $this->writeModule('blog', '1.0.0');
        mkdir($this->tempDir . '/app/Modules/Broken', 0755, true);
        file_put_contents(
            $this->tempDir . '/app/Modules/Broken/module.json',
            '{"schema_version": 1, "meta": {"name": "broken"}}',
        );

        /** @var ModuleDiagnosticsInterface&Mockery\MockInterface $diagnostics */
        $diagnostics = Mockery::spy(ModuleDiagnosticsInterface::class);
        $handler = new SpyExceptionHandler();

        $snapshot = $this->builder($diagnostics, $handler)->build();

        self::assertSame(1, $snapshot->count());
        self::assertSame('blog', $snapshot->find('blog')->name);

        $diagnostics->shouldHaveReceived('moduleSkipped')->once()->with(
            'Broken',
            Mockery::type('string'),
            Mockery::type(InvalidManifestException::class),
        );
        self::assertCount(1, $handler->reported);
        self::assertInstanceOf(ModuleRegistryException::class, $handler->reported[0]);
        self::assertInstanceOf(InvalidManifestException::class, $handler->reported[0]->getPrevious());
    }

    #[Test]
    public function skipsModuleWithBrokenStateFileAndKeepsTheRest(): void
    {
        $this->writeModule('blog', '1.0.0');
        $brokenPath = $this->writeModuleManifest($this->tempDir . '/app/Modules', 'broken', schema: []);
        self::assertDirectoryExists($brokenPath);
        // Unknown top-level keys are rejected by the strict state parser.
        mkdir($this->stateRoot . '/broken', 0755, true);
        file_put_contents($this->stateRoot . '/broken/state.json', '{"enabled": true, "unexpected": 1}');

        /** @var ModuleDiagnosticsInterface&Mockery\MockInterface $diagnostics */
        $diagnostics = Mockery::spy(ModuleDiagnosticsInterface::class);
        $handler = new SpyExceptionHandler();

        $snapshot = $this->builder($diagnostics, $handler)->build();

        self::assertSame(1, $snapshot->count());
        self::assertSame('blog', $snapshot->find('blog')->name);

        $diagnostics->shouldHaveReceived('moduleSkipped')->once()->with(
            Mockery::type('string'),
            Mockery::type('string'),
            Mockery::type(InvalidModuleStateException::class),
        );
        self::assertCount(1, $handler->reported);
        self::assertInstanceOf(ModuleRegistryException::class, $handler->reported[0]);
    }

    private function builder(
        ?ModuleDiagnosticsInterface $diagnostics = null,
        ?SpyExceptionHandler $exceptionHandler = null,
    ): ModuleRegistrySnapshotBuilder {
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
            exceptionHandler: $exceptionHandler ?? new SpyExceptionHandler(),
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
