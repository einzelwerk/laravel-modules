<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Unit\Manifest;

use Ewk\LaravelModules\Contracts\ModuleDiagnosticsInterface;
use Ewk\LaravelModules\Tests\Support\SpyExceptionHandler;
use Ewk\LaravelModules\Exceptions\ModuleNotFoundException;
use Ewk\LaravelModules\Manifest\ManifestDocumentReader;
use Ewk\LaravelModules\Manifest\ManifestSettingsValidator;
use Ewk\LaravelModules\Manifest\ManifestValidator;
use Ewk\LaravelModules\Manifest\ModuleManifestRepository;
use Ewk\LaravelModules\Manifest\ModuleRegistry;
use Ewk\LaravelModules\Manifest\ModuleStateRepository;
use Ewk\LaravelModules\Registry\ModuleDirectoryScanner;
use Ewk\LaravelModules\Registry\ModuleRegistryCache;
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

#[CoversClass(ModuleRegistry::class)]
#[Group('manifest')]
final class ModuleRegistryTest extends TestCase
{
    use CreatesModuleFiles;
    use MockeryPHPUnitIntegration;
    private string $tempDir;

    private string $stateRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = sys_get_temp_dir() . '/laravel-modules-registry-' . bin2hex(random_bytes(6));
        $this->stateRoot = $this->tempDir . '/storage/app/private/modules';
        mkdir($this->tempDir . '/app/Modules', 0755, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->tempDir);

        parent::tearDown();
    }

    #[Test]
    public function scansConfiguredDirectoriesAndSortsByDependencies(): void
    {
        mkdir($this->tempDir . '/app/Modules/Empty');
        $this->writeModule('Users', 'users', '1.2.0');
        $this->writeModule('Blog', 'blog', '1.0.0', ['users' => '^1.0']);

        $registry = $this->registry();

        self::assertSame(['users', 'blog'], array_map(
            static fn($module): string => $module->name,
            $registry->all(),
        ));
        self::assertCount(2, $registry->all());
        self::assertSame('App\\Modules\\Blog', $registry->find('blog')->namespace);
    }

    #[Test]
    public function readsSupportedCacheWhenPresent(): void
    {
        // The module directory must exist: a cached module whose directory
        // vanished is skipped by the cache loader.
        mkdir($this->tempDir . '/app/Modules/Cached', 0755, true);

        $cachePath = $this->tempDir . '/bootstrap/cache/modules.php';
        mkdir(\dirname($cachePath), 0755, true);
        file_put_contents($cachePath, '<?php return ' . var_export([
            'version' => 1,
            'modules' => [
                'cached' => [
                    'path' => $this->tempDir . '/app/Modules/Cached',
                    'namespace' => 'App\\Cached',
                    'manifest' => $this->manifest('cached', '1.0.0'),
                ],
            ],
            'load_order' => ['cached'],
        ], true) . ';' . PHP_EOL);

        $registry = $this->registry();

        self::assertSame(['cached'], array_map(
            static fn($module): string => $module->name,
            $registry->all(),
        ));
        self::assertSame('App\\Cached', $registry->find('cached')->namespace);
    }

    #[Test]
    public function ignoresLegacyProviderCacheFile(): void
    {
        mkdir($this->tempDir . '/bootstrap/cache', 0755, true);
        file_put_contents($this->tempDir . '/bootstrap/cache/modules-providers.php', '<?php return ["Legacy\\\\Provider"];');
        $this->writeModule('Users', 'users', '1.0.0');

        self::assertSame(['users'], array_map(
            static fn($module): string => $module->name,
            $this->registry()->all(),
        ));
    }

    #[Test]
    public function throwsWhenModuleIsMissing(): void
    {
        $this->expectException(ModuleNotFoundException::class);
        $this->expectExceptionMessage('Module [missing] was not found');

        $this->registry()->find('missing');
    }

    #[Test]
    public function emitsCacheMissOnAColdLoadFromAFreshScan(): void
    {
        $this->writeModule('Blog', 'blog', '1.0.0');

        /** @var ModuleDiagnosticsInterface&Mockery\MockInterface $diagnostics */
        $diagnostics = Mockery::spy(ModuleDiagnosticsInterface::class);

        $this->registry($diagnostics)->all();

        $diagnostics->shouldHaveReceived('cacheMiss')->once();
        $diagnostics->shouldNotHaveReceived('cacheHit');
    }

    #[Test]
    public function emitsCacheHitWithTheModuleCountOnAWarmLoad(): void
    {
        // The module directory must exist: a cached module whose directory
        // vanished is skipped by the cache loader.
        mkdir($this->tempDir . '/app/Modules/Cached', 0755, true);

        $cachePath = $this->tempDir . '/bootstrap/cache/modules.php';
        mkdir(\dirname($cachePath), 0755, true);
        file_put_contents($cachePath, '<?php return ' . var_export([
            'version' => 1,
            'modules' => [
                'cached' => [
                    'path' => $this->tempDir . '/app/Modules/Cached',
                    'namespace' => 'App\\Cached',
                    'manifest' => $this->manifest('cached', '1.0.0'),
                ],
            ],
            'load_order' => ['cached'],
        ], true) . ';' . PHP_EOL);

        /** @var ModuleDiagnosticsInterface&Mockery\MockInterface $diagnostics */
        $diagnostics = Mockery::spy(ModuleDiagnosticsInterface::class);

        $this->registry($diagnostics)->all();

        $diagnostics->shouldHaveReceived('cacheHit')->once()->with(1);
        $diagnostics->shouldNotHaveReceived('cacheMiss');
    }

    private function stateRepository(): ModuleStateRepository
    {
        return new ModuleStateRepository(
            paths: new ModuleStatePaths(
                configuredStateRoot: $this->stateRoot,
                basePath: $this->tempDir,
            ),
            writer: new AtomicJsonWriter(),
            filesystem: new LocalFilesystem(new Filesystem()),
        );
    }

    private function registry(?ModuleDiagnosticsInterface $diagnostics = null): ModuleRegistry
    {
        $layout = new ModuleLayout();
        $validator = new ManifestValidator(new ManifestSettingsValidator());
        $stateRepo = $this->stateRepository();

        $manifests = new ModuleManifestRepository(
            layout: $layout,
            writer: new AtomicJsonWriter(),
            validator: $validator,
            namespaceResolver: new FakeNamespaceResolver($this->tempDir),
            documentReader: new ManifestDocumentReader(),
            stateRepository: $stateRepo,
            filesystem: new LocalFilesystem(new Filesystem()),
        );

        return new ModuleRegistry(
            builder: new ModuleRegistrySnapshotBuilder(
                scanner: new ModuleDirectoryScanner(
                    directories: ['app/Modules'],
                    filesystem: new LocalFilesystem(new Filesystem()),
                    layout: $layout,
                    basePath: $this->tempDir,
                    appPath: $this->tempDir . '/app',
                ),
                manifests: $manifests,
                sorter: new TopologicalSorter(),
                exceptionHandler: new SpyExceptionHandler(),
            ),
            cache: new ModuleRegistryCache(
                validator: $validator,
                layout: $layout,
                stateRepository: $stateRepo,
                basePath: $this->tempDir,
                exceptionHandler: new SpyExceptionHandler(),
            ),
            diagnostics: $diagnostics ?? new NullModuleDiagnostics(),
        );
    }

    /**
     * @param array<string, string> $dependencies
     *
     * @return array<string, mixed>
     */
    private function manifest(string $name, string $version, array $dependencies = []): array
    {
        return [
            'schema_version' => 1,
            'meta' => [
                'name' => $name,
                'display_name' => ucfirst($name),
                'kind' => 'module',
                'version' => $version,
                'dependencies' => $dependencies,
            ],
            'settings' => [
                'schema' => [],
            ],
        ];
    }

    /**
     * @param array<string, string> $dependencies
     */
    private function writeModule(string $directory, string $name, string $version, array $dependencies = []): void
    {
        $this->writeModuleManifest($this->tempDir . '/app/Modules', $name, $version, $dependencies, schema: []);
        $this->writeModuleState($this->stateRoot, $name, values: new stdClass());
    }

}
