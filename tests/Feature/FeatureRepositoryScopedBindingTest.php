<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Feature;

use Ewk\LaravelModules\Contracts\FeatureRepositoryInterface;
use Ewk\LaravelModules\Tests\Support\SpyExceptionHandler;
use Ewk\LaravelModules\Contracts\ModuleManifestRepositoryInterface;
use Ewk\LaravelModules\Contracts\ModuleRegistryInterface;
use Ewk\LaravelModules\Contracts\ModuleStateRepositoryInterface;
use Ewk\LaravelModules\Manifest\FeatureRepository;
use Ewk\LaravelModules\Manifest\ManifestDocumentReader;
use Ewk\LaravelModules\Manifest\ManifestSettingsValidator;
use Ewk\LaravelModules\Manifest\ManifestValidator;
use Ewk\LaravelModules\Manifest\ModuleManifestRepository;
use Ewk\LaravelModules\Manifest\ModuleRegistry;
use Ewk\LaravelModules\Manifest\ModuleStateRepository;
use Ewk\LaravelModules\Manifest\VO\FeatureValues;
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
use Illuminate\Foundation\Application;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

#[Group('feature')]
final class FeatureRepositoryScopedBindingTest extends TestCase
{
    use CreatesModuleFiles;
    private string $modulePath;

    private string $tempDir;

    private string $stateRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = sys_get_temp_dir() . '/laravel-modules-scoped-features-' . bin2hex(random_bytes(6));
        $this->modulePath = $this->tempDir . '/app/Modules/Blog';
        $this->stateRoot = $this->tempDir . '/storage/app/private/modules';

        mkdir($this->modulePath, 0755, true);
        $this->writeManifest(['comments_enabled' => false]);
        $this->bindFeatureServices();
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->tempDir);

        parent::tearDown();
    }

    #[Test]
    public function scopedFeatureRepositorySeesManifestChangesOnNextScope(): void
    {
        $firstRequest = $this->application()->make(FeatureRepositoryInterface::class);

        self::assertFalse($firstRequest->getBool('blog', 'comments_enabled'));

        $this->updateValues(['comments_enabled' => true]);

        self::assertFalse($firstRequest->getBool('blog', 'comments_enabled'));

        $this->application()->forgetScopedInstances();
        $secondRequest = $this->application()->make(FeatureRepositoryInterface::class);

        self::assertTrue($secondRequest->getBool('blog', 'comments_enabled'));
    }

    #[Test]
    public function featureValueStaysStableWithinSingleScope(): void
    {
        $repository = $this->application()->make(FeatureRepositoryInterface::class);

        self::assertFalse($repository->getBool('blog', 'comments_enabled'));

        $this->updateValues(['comments_enabled' => true]);
        $sameScope = $this->application()->make(FeatureRepositoryInterface::class);

        self::assertSame($repository, $sameScope);
        self::assertFalse($sameScope->getBool('blog', 'comments_enabled'));
    }

    #[Test]
    public function forgetScopedInstancesYieldsFreshRepositoryInstance(): void
    {
        $firstRequest = $this->application()->make(FeatureRepositoryInterface::class);

        $this->application()->forgetScopedInstances();
        $secondRequest = $this->application()->make(FeatureRepositoryInterface::class);

        self::assertNotSame($firstRequest, $secondRequest);
    }

    private function bindFeatureServices(): void
    {
        $app = $this->application();
        $layout = new ModuleLayout();
        $validator = new ManifestValidator(new ManifestSettingsValidator());

        $statePaths = new ModuleStatePaths(
            configuredStateRoot: $this->stateRoot,
            basePath: $this->tempDir,
        );
        $stateRepository = new ModuleStateRepository(
            paths: $statePaths,
            writer: new AtomicJsonWriter(),
            filesystem: new LocalFilesystem(new Filesystem()),
        );

        $app->instance(ModuleStateRepositoryInterface::class, $stateRepository);

        $app->instance(ModuleManifestRepositoryInterface::class, new ModuleManifestRepository(
            layout: $layout,
            writer: new AtomicJsonWriter(),
            validator: $validator,
            namespaceResolver: new FakeNamespaceResolver($this->tempDir),
            documentReader: new ManifestDocumentReader(),
            stateRepository: $stateRepository,
            filesystem: new LocalFilesystem(new Filesystem()),
        ));

        $app->instance(ModuleRegistryInterface::class, new ModuleRegistry(
            builder: new ModuleRegistrySnapshotBuilder(
                scanner: new ModuleDirectoryScanner(
                    directories: ['app/Modules'],
                    filesystem: new LocalFilesystem(new Filesystem()),
                    layout: $layout,
                    basePath: $this->tempDir,
                    appPath: $this->tempDir . '/app',
                ),
                manifests: $app->make(ModuleManifestRepositoryInterface::class),
                sorter: new TopologicalSorter(),
                exceptionHandler: new SpyExceptionHandler(),
            ),
            cache: new ModuleRegistryCache(
                validator: $validator,
                layout: $layout,
                stateRepository: $stateRepository,
                basePath: $this->tempDir,
                exceptionHandler: new SpyExceptionHandler(),
            ),
        ));

        $app->scoped(FeatureRepositoryInterface::class, FeatureRepository::class);
    }

    /**
     * @param array<string, bool|int|string> $values
     */
    private function updateValues(array $values): void
    {
        $manifestRepository = $this->application()->make(ModuleManifestRepositoryInterface::class);
        $stateRepository = $this->application()->make(ModuleStateRepositoryInterface::class);
        $module = $manifestRepository->load($this->modulePath);
        $stateRepository->writeValues(
            $module,
            FeatureValues::fromArray($values, $module->features, $module->name, $module->manifestPath()),
        );
    }

    /**
     * @param array<string, bool|int|string> $values
     */
    private function writeManifest(array $values): void
    {
        $this->writeModuleManifest($this->tempDir . '/app/Modules', 'blog', schema: [
            'comments_enabled' => ['type' => 'bool', 'default' => false],
        ]);
        $this->writeModuleState($this->stateRoot, 'blog', values: $values);
    }

    private function application(): Application
    {
        if ($this->app === null) {
            self::fail('Testbench application is not initialized.');
        }

        return $this->app;
    }

}
