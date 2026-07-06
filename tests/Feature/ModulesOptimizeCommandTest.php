<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Feature;

use Ewk\LaravelModules\Application\Support\LifecycleRegistryInvalidator;
use Ewk\LaravelModules\Tests\Support\SpyExceptionHandler;
use Ewk\LaravelModules\Application\UseCases\ClearModulesOptimizeCacheUseCase;
use Ewk\LaravelModules\Application\UseCases\OptimizeModulesUseCase;
use Ewk\LaravelModules\Console\Commands\Modules\ModulesOptimizeClearCommand;
use Ewk\LaravelModules\Console\Commands\Modules\ModulesOptimizeCommand;
use Ewk\LaravelModules\Exceptions\ModuleCacheWriteException;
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
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Testing\PendingCommand;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

#[Group('feature')]
final class ModulesOptimizeCommandTest extends TestCase
{
    use CreatesModuleFiles;
    private string $modulePath;

    private string $tempDir;

    private string $stateRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = sys_get_temp_dir() . '/laravel-modules-optimize-' . bin2hex(random_bytes(6));
        $this->modulePath = $this->tempDir . '/app/Modules/Blog';
        $this->stateRoot = $this->tempDir . '/storage/app/private/modules';

        mkdir($this->modulePath, 0755, true);
        $this->writeManifest();

        $app = $this->application();
        $cache = $this->registryCache();
        $builder = $this->snapshotBuilder();
        $registry = $this->registry($builder, $cache);

        $app->instance(ModuleRegistryCache::class, $cache);
        $app->instance(ModuleRegistrySnapshotBuilder::class, $builder);
        $app->instance(ModuleRegistry::class, $registry);

        $optimizeUseCase = new OptimizeModulesUseCase(
            $builder,
            $cache,
            new ModuleStatePaths(configuredStateRoot: $this->stateRoot, basePath: $this->tempDir),
            new LocalFilesystem(new Filesystem()),
        );
        $app->instance(OptimizeModulesUseCase::class, $optimizeUseCase);

        $invalidator = new LifecycleRegistryInvalidator($cache, $registry);
        $clearUseCase = new ClearModulesOptimizeCacheUseCase($cache, $invalidator);
        $app->instance(ClearModulesOptimizeCacheUseCase::class, $clearUseCase);

        $app->make(Kernel::class)->registerCommand($app->make(ModulesOptimizeCommand::class));
        $app->make(Kernel::class)->registerCommand($app->make(ModulesOptimizeClearCommand::class));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->tempDir);

        parent::tearDown();
    }

    #[Test]
    public function optimizeWritesModuleCache(): void
    {
        $this->artisanCommand('modules:optimize')->assertSuccessful();

        $cachePath = $this->tempDir . '/bootstrap/cache/modules.php';
        self::assertFileExists($cachePath);

        $payload = require $cachePath;

        self::assertSame(1, $payload['version']);
        self::assertSame(['blog'], $payload['load_order']);
        self::assertSame('App\\Modules\\Blog', $payload['modules']['blog']['namespace']);
    }

    #[Test]
    public function optimizeOutputsEnabledDisabledSplit(): void
    {
        $usersPath = $this->tempDir . '/app/Modules/Users';
        mkdir($usersPath, 0755, true);
        $this->writeModuleManifest($this->tempDir . '/app/Modules', 'users', schema: []);
        $this->writeModuleState($this->stateRoot, 'users', false);

        $this->artisanCommand('modules:optimize')
            ->assertSuccessful()
            ->expectsOutputToContain('Enabled')
            ->expectsOutputToContain('Disabled');
    }

    #[Test]
    public function optimizeWarnsWhenStateRootIsMissing(): void
    {
        (new Filesystem())->deleteDirectory($this->stateRoot);

        $this->artisanCommand('modules:optimize')
            ->assertSuccessful()
            ->expectsOutputToContain('does not exist');
    }

    #[Test]
    public function optimizeWarnsWhenAllModulesAreDisabled(): void
    {
        $this->writeModuleState($this->stateRoot, 'blog', false);

        $this->artisanCommand('modules:optimize')
            ->assertSuccessful()
            ->expectsOutputToContain('All discovered modules are disabled');
    }

    #[Test]
    public function optimizeThrowsWhenCacheCannotBeWritten(): void
    {
        // A directory squatting on the cache file path makes the atomic rename
        // impossible; the exception must escape the command so a surrounding
        // `php artisan optimize` fails instead of exiting 0.
        mkdir($this->tempDir . '/bootstrap/cache/modules.php', 0755, true);

        $this->expectException(ModuleCacheWriteException::class);

        $this->artisanCommand('modules:optimize')->run();
    }

    #[Test]
    public function optimizeClearRemovesOnlyModuleCache(): void
    {
        mkdir($this->tempDir . '/bootstrap/cache', 0755, true);
        file_put_contents($this->tempDir . '/bootstrap/cache/modules.php', '<?php return [];');
        file_put_contents($this->tempDir . '/bootstrap/cache/modules-providers.php', '<?php return [];');

        $this->artisanCommand('modules:optimize-clear')->assertSuccessful();

        self::assertFileDoesNotExist($this->tempDir . '/bootstrap/cache/modules.php');
        self::assertFileExists($this->tempDir . '/bootstrap/cache/modules-providers.php');
    }

    #[Test]
    public function optimizeClearResetsInMemoryRegistryInSameProcess(): void
    {
        /** @var ModuleRegistry $registry */
        $registry = $this->application()->make(ModuleRegistry::class);

        self::assertSame(['blog'], array_map(
            static fn(object $module): string => $module->name,
            $registry->all(),
        ));

        $usersPath = $this->tempDir . '/app/Modules/Users';
        mkdir($usersPath, 0755, true);
        $this->writeManifest($usersPath, 'users', 'Users');
        mkdir($this->tempDir . '/bootstrap/cache', 0755, true);
        file_put_contents($this->tempDir . '/bootstrap/cache/modules.php', '<?php return [];');

        $this->artisanCommand('modules:optimize-clear')->assertSuccessful();

        self::assertSame(['blog', 'users'], array_map(
            static fn(object $module): string => $module->name,
            $registry->all(),
        ));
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

    private function registryCache(): ModuleRegistryCache
    {
        return new ModuleRegistryCache(
            validator: new ManifestValidator(new ManifestSettingsValidator()),
            layout: new ModuleLayout(),
            stateRepository: $this->stateRepository(),
            basePath: $this->tempDir,
            exceptionHandler: new SpyExceptionHandler(),
        );
    }

    private function snapshotBuilder(): ModuleRegistrySnapshotBuilder
    {
        $layout = new ModuleLayout();
        $validator = new ManifestValidator(new ManifestSettingsValidator());

        $stateRepository = $this->stateRepository();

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
                stateRepository: $stateRepository,
                filesystem: new LocalFilesystem(new Filesystem()),
            ),
            sorter: new TopologicalSorter(),
            exceptionHandler: new SpyExceptionHandler(),
        );
    }

    private function registry(
        ModuleRegistrySnapshotBuilder $builder,
        ModuleRegistryCache $cache,
    ): ModuleRegistry {
        return new ModuleRegistry(
            builder: $builder,
            cache: $cache,
        );
    }

    private function application(): Application
    {
        if ($this->app === null) {
            self::fail('Testbench application is not initialized.');
        }

        return $this->app;
    }

    private function artisanCommand(string $command): PendingCommand
    {
        $pendingCommand = $this->artisan($command);

        if (! $pendingCommand instanceof PendingCommand) {
            self::fail("Command [{$command}] did not return a pending command instance.");
        }

        return $pendingCommand;
    }

    private function writeManifest(
        ?string $modulePath = null,
        string $name = 'blog',
        string $displayName = 'Blog',
    ): void {
        $this->writeModuleManifest($this->tempDir . '/app/Modules', $name, schema: []);
        $this->writeModuleState($this->stateRoot, $name);
    }

}
