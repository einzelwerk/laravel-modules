<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Unit\Application\Support;

use Ewk\LaravelModules\Application\Support\LifecycleRegistryInvalidator;
use Ewk\LaravelModules\Tests\Support\SpyExceptionHandler;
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
use Ewk\LaravelModules\Support\ModuleLayout;
use Ewk\LaravelModules\Support\ModuleStatePaths;
use Ewk\LaravelModules\Support\TopologicalSorter;
use Ewk\LaravelModules\Tests\Support\CreatesModuleFiles;
use Ewk\LaravelModules\Tests\Support\FakeNamespaceResolver;
use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(LifecycleRegistryInvalidator::class)]
#[Group('lifecycle')]
final class LifecycleRegistryInvalidatorTest extends TestCase
{
    use CreatesModuleFiles;
    private string $tempDir;

    private string $stateRoot;

    private Filesystem $filesystem;

    protected function setUp(): void
    {
        parent::setUp();
        $this->filesystem = new Filesystem();
        $this->tempDir = sys_get_temp_dir() . '/lifecycle_invalidator_' . uniqid();
        $this->stateRoot = $this->tempDir . '/storage/app/private/modules';
        $this->filesystem->makeDirectory($this->tempDir . '/bootstrap/cache', 0755, true);
        $this->filesystem->makeDirectory($this->tempDir . '/app/Modules', 0755, true);
    }

    protected function tearDown(): void
    {
        $this->filesystem->deleteDirectory($this->tempDir);
        parent::tearDown();
    }

    #[Test]
    public function invalidateForgetsCacheFileAndResetsRegistry(): void
    {
        $cachePath = $this->tempDir . '/bootstrap/cache/modules.php';
        file_put_contents($cachePath, '<?php return [];');
        $this->assertFileExists($cachePath);

        [$cache, $registry] = $this->createServices();
        $invalidator = new LifecycleRegistryInvalidator($cache, $registry);

        $invalidator->flushAndReset();

        $this->assertFileDoesNotExist($cachePath);
    }

    #[Test]
    public function invalidateSucceedsWhenCacheDoesNotExist(): void
    {
        $cachePath = $this->tempDir . '/bootstrap/cache/modules.php';
        $this->assertFileDoesNotExist($cachePath);

        [$cache, $registry] = $this->createServices();
        $invalidator = new LifecycleRegistryInvalidator($cache, $registry);

        $invalidator->flushAndReset();

        $this->assertFileDoesNotExist($cachePath);
    }

    #[Test]
    public function invalidateResetsRegistryInMemoryState(): void
    {
        $this->createModuleDirectory('blog', ['name' => 'blog', 'version' => '1.0.0']);

        [$cache, $registry] = $this->createServices();

        $registry->all();
        $this->assertCount(1, $registry->all());

        $this->filesystem->deleteDirectory($this->tempDir . '/app/Modules/Blog');

        $registry->all();
        $this->assertCount(1, $registry->all());

        $invalidator = new LifecycleRegistryInvalidator($cache, $registry);
        $invalidator->flushAndReset();

        $this->assertCount(0, $registry->all());
    }

    /**
     * @return array{0: ModuleRegistryCache, 1: ModuleRegistry}
     */
    private function createServices(): array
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

        $cache = new ModuleRegistryCache(
            validator: $validator,
            layout: $layout,
            stateRepository: $stateRepo,
            basePath: $this->tempDir,
            exceptionHandler: new SpyExceptionHandler(),
        );

        $manifests = new ModuleManifestRepository(
            layout: $layout,
            writer: new AtomicJsonWriter(),
            validator: $validator,
            namespaceResolver: new FakeNamespaceResolver($this->tempDir),
            documentReader: new ManifestDocumentReader(),
            stateRepository: $stateRepo,
            filesystem: new LocalFilesystem(new Filesystem()),
        );

        $registry = new ModuleRegistry(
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
            cache: $cache,
        );

        return [$cache, $registry];
    }

    /**
     * @param array{name: string, version: string} $meta
     */
    private function createModuleDirectory(string $dirName, array $meta): void
    {
        $this->writeModuleManifest($this->tempDir . '/app/Modules', $meta['name'], $meta['version']);
        $this->writeModuleState($this->stateRoot, $meta['name'], values: new stdClass());
    }
}
