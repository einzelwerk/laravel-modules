<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Unit\Registry;

use Ewk\LaravelModules\Contracts\ModuleDiagnosticsInterface;
use Ewk\LaravelModules\Tests\Support\SpyExceptionHandler;
use Ewk\LaravelModules\Contracts\ModuleStateRepositoryInterface;
use Ewk\LaravelModules\Exceptions\InvalidManifestException;
use Ewk\LaravelModules\Exceptions\InvalidModuleCacheException;
use Ewk\LaravelModules\Exceptions\InvalidModuleStateException;
use Ewk\LaravelModules\Exceptions\ModuleRegistryException;
use Ewk\LaravelModules\Manifest\ManifestSettingsValidator;
use Ewk\LaravelModules\Manifest\ManifestValidator;
use Ewk\LaravelModules\Manifest\VO\ModuleState;
use Ewk\LaravelModules\Registry\ModuleRegistryCache;
use Ewk\LaravelModules\Support\Logging\NullModuleDiagnostics;
use Ewk\LaravelModules\Support\ModuleLayout;
use Ewk\LaravelModules\Tests\Support\ModuleFactory;
use Illuminate\Filesystem\Filesystem;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ModuleRegistryCache::class)]
#[Group('registry')]
final class ModuleRegistryCacheTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = sys_get_temp_dir() . '/laravel-modules-cache-' . bin2hex(random_bytes(6));
        mkdir($this->tempDir . '/bootstrap/cache', 0755, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->tempDir);

        parent::tearDown();
    }

    #[Test]
    public function buildsPayloadWithoutStateOrValues(): void
    {
        $cache = $this->cache();
        $module = ModuleFactory::make(name: 'blog');

        $payload = $cache->buildPayload([$module]);

        self::assertSame(1, $payload->version);
        self::assertSame(['blog'], $payload->loadOrder);
        self::assertArrayHasKey('blog', $payload->modules);
        self::assertArrayHasKey('schema_version', $payload->modules['blog']->manifest);
        self::assertSame(1, $payload->modules['blog']->manifest['schema_version']);
        self::assertArrayNotHasKey('state', $payload->modules['blog']->manifest);
        self::assertArrayNotHasKey('values', $payload->modules['blog']->manifest['settings']);
    }

    #[Test]
    public function writesAndReadsCacheRoundTrip(): void
    {
        $cache = $this->cache();
        $module = ModuleFactory::make(name: 'blog', path: $this->tempDir . '/app/Modules/Blog');
        mkdir($this->tempDir . '/app/Modules/Blog', 0755, true);
        file_put_contents($this->tempDir . '/app/Modules/Blog/module.json', '{}');

        $cachePath = $cache->write([$module]);

        self::assertFileExists($cachePath);
        self::assertFileDoesNotExist($cachePath . '.lock');
        self::assertTrue($cache->exists());
    }

    #[Test]
    public function preservesExistingCacheFilePermissionsOnAtomicWrite(): void
    {
        $cache = $this->cache();
        $cachePath = $cache->cachePath();
        file_put_contents($cachePath, '<?php return [];');
        chmod($cachePath, 0640);

        $cache->write([ModuleFactory::make(name: 'blog')]);

        self::assertSame(0640, fileperms($cachePath) & 0777);
    }

    #[Test]
    public function reportsExistenceCorrectly(): void
    {
        $cache = $this->cache();

        self::assertFalse($cache->exists());

        file_put_contents($cache->cachePath(), '<?php return [];');

        self::assertTrue($cache->exists());
    }

    #[Test]
    public function forgetsCacheFile(): void
    {
        $cache = $this->cache();
        file_put_contents($cache->cachePath(), '<?php return [];');

        $cache->forget();

        self::assertFileDoesNotExist($cache->cachePath());
    }

    #[Test]
    public function forgetIsIdempotent(): void
    {
        $cache = $this->cache();

        $cache->forget();

        self::assertFileDoesNotExist($cache->cachePath());
    }

    #[Test]
    public function rejectsOutdatedCachePayload(): void
    {
        $cache = $this->cache();
        file_put_contents($cache->cachePath(), '<?php return ' . var_export([
            'version' => 0,
            'modules' => [],
            'load_order' => [],
        ], true) . ';');

        $this->expectException(InvalidModuleCacheException::class);
        $this->expectExceptionMessage('version is not supported');

        $cache->load();
    }

    #[Test]
    public function throwsForWrongCacheVersion(): void
    {
        $cache = $this->cache();
        file_put_contents($cache->cachePath(), '<?php return ' . var_export([
            'version' => 99,
            'modules' => [],
            'load_order' => [],
        ], true) . ';');

        $this->expectException(InvalidModuleCacheException::class);
        $this->expectExceptionMessage('version is not supported');

        $cache->load();
    }

    #[Test]
    public function wrapsCacheRequireFailures(): void
    {
        $cache = $this->cache();
        file_put_contents($cache->cachePath(), '<?php throw new RuntimeException("broken cache");');

        $this->expectException(InvalidModuleCacheException::class);
        $this->expectExceptionMessage('cache file could not be loaded: broken cache');

        $cache->load();
    }

    #[Test]
    public function throwsWhenLoadOrderReferencesMissingModule(): void
    {
        $cache = $this->cache();
        file_put_contents($cache->cachePath(), '<?php return ' . var_export([
            'version' => 1,
            'modules' => [],
            'load_order' => ['missing'],
        ], true) . ';');

        $this->expectException(InvalidModuleCacheException::class);
        $this->expectExceptionMessage('references missing module [missing]');

        $cache->load();
    }

    #[Test]
    public function throwsWhenLoadOrderContainsDuplicates(): void
    {
        $cache = $this->cache();
        file_put_contents($cache->cachePath(), '<?php return ' . var_export([
            'version' => 1,
            'modules' => [
                'blog' => ['path' => '/tmp/blog', 'namespace' => 'App\\Blog', 'manifest' => []],
            ],
            'load_order' => ['blog', 'blog'],
        ], true) . ';');

        $this->expectException(InvalidModuleCacheException::class);
        $this->expectExceptionMessage('duplicate name [blog]');

        $cache->load();
    }

    #[Test]
    public function throwsWhenCachedManifestHasIntegerKeys(): void
    {
        $cache = $this->cache();
        file_put_contents($cache->cachePath(), '<?php return ' . var_export([
            'version' => 1,
            'modules' => [
                'blog' => ['path' => '/tmp/blog', 'namespace' => 'App\\Blog', 'manifest' => [1 => 'x']],
            ],
            'load_order' => ['blog'],
        ], true) . ';');

        $this->expectException(InvalidModuleCacheException::class);
        $this->expectExceptionMessage('manifest must be an object');

        $cache->load();
    }

    #[Test]
    public function throwsWhenModuleAbsentFromLoadOrder(): void
    {
        $cache = $this->cache();
        file_put_contents($cache->cachePath(), '<?php return ' . var_export([
            'version' => 1,
            'modules' => [
                'blog' => ['path' => '/tmp/blog', 'namespace' => 'App\\Blog', 'manifest' => []],
                'users' => ['path' => '/tmp/users', 'namespace' => 'App\\Users', 'manifest' => []],
            ],
            'load_order' => ['blog'],
        ], true) . ';');

        $this->expectException(InvalidModuleCacheException::class);
        $this->expectExceptionMessage('absent from load_order');

        $cache->load();
    }

    #[Test]
    public function reportsCacheInvalidWithTheCaughtExceptionToDiagnostics(): void
    {
        /** @var ModuleDiagnosticsInterface&Mockery\MockInterface $diagnostics */
        $diagnostics = Mockery::spy(ModuleDiagnosticsInterface::class);
        $cache = $this->cache($diagnostics);
        file_put_contents($cache->cachePath(), '<?php return ' . var_export([
            'version' => 99,
            'modules' => [],
            'load_order' => [],
        ], true) . ';');

        try {
            $cache->load();
            self::fail('Expected InvalidModuleCacheException');
        } catch (InvalidModuleCacheException) {
            // expected
        }

        $diagnostics->shouldHaveReceived('cacheInvalid')->once()->with(
            Mockery::type('string'),
            Mockery::type(InvalidModuleCacheException::class),
        );
    }

    #[Test]
    public function reportsCacheWrittenAndClearedToDiagnostics(): void
    {
        /** @var ModuleDiagnosticsInterface&Mockery\MockInterface $diagnostics */
        $diagnostics = Mockery::spy(ModuleDiagnosticsInterface::class);
        $cache = $this->cache($diagnostics);

        $cache->write([ModuleFactory::make(name: 'blog')]);
        $cache->forget();

        $diagnostics->shouldHaveReceived('cacheWritten')->once()->with(1, Mockery::type('string'));
        $diagnostics->shouldHaveReceived('cacheCleared')->once();
    }

    #[Test]
    public function skipsModuleWhoseManifestFailsRevalidationAndKeepsTheRest(): void
    {
        /** @var ModuleDiagnosticsInterface&Mockery\MockInterface $diagnostics */
        $diagnostics = Mockery::spy(ModuleDiagnosticsInterface::class);
        $handler = new SpyExceptionHandler();
        $cache = $this->cache($diagnostics, $handler);

        $this->writeCachePayload($cache, [
            'blog' => $this->descriptor('blog'),
            'broken' => $this->descriptor('broken', manifest: ['schema_version' => 1, 'meta' => ['name' => 'broken']]),
        ], ['blog', 'broken']);

        $loaded = $cache->load();

        self::assertSame(['blog'], array_keys($loaded['modules']));
        self::assertCount(1, $loaded['loadOrder']);

        $diagnostics->shouldHaveReceived('moduleSkipped')->once()->with(
            'broken',
            Mockery::type('string'),
            Mockery::type(InvalidManifestException::class),
        );
        self::assertCount(1, $handler->reported);
        self::assertInstanceOf(ModuleRegistryException::class, $handler->reported[0]);
        self::assertInstanceOf(InvalidManifestException::class, $handler->reported[0]->getPrevious());
    }

    #[Test]
    public function skipsModuleWhoseStateFileIsBrokenAndKeepsTheRest(): void
    {
        $stateRepo = $this->createMock(ModuleStateRepositoryInterface::class);
        $stateRepo->method('readState')->willReturnCallback(
            static function (string $name) {
                if ($name === 'broken') {
                    throw InvalidModuleStateException::forModule('broken', 'state.json is corrupted.');
                }

                return ModuleState::defaultDisabled();
            },
        );

        /** @var ModuleDiagnosticsInterface&Mockery\MockInterface $diagnostics */
        $diagnostics = Mockery::spy(ModuleDiagnosticsInterface::class);
        $handler = new SpyExceptionHandler();
        $cache = $this->cache($diagnostics, $handler, $stateRepo);

        $this->writeCachePayload($cache, [
            'blog' => $this->descriptor('blog'),
            'broken' => $this->descriptor('broken'),
        ], ['blog', 'broken']);

        $loaded = $cache->load();

        self::assertSame(['blog'], array_keys($loaded['modules']));

        $diagnostics->shouldHaveReceived('moduleSkipped')->once()->with(
            'broken',
            Mockery::type('string'),
            Mockery::type(InvalidModuleStateException::class),
        );
        self::assertCount(1, $handler->reported);
        self::assertInstanceOf(ModuleRegistryException::class, $handler->reported[0]);
    }

    #[Test]
    public function skipsModuleWhoseDirectoryNoLongerExists(): void
    {
        /** @var ModuleDiagnosticsInterface&Mockery\MockInterface $diagnostics */
        $diagnostics = Mockery::spy(ModuleDiagnosticsInterface::class);
        $handler = new SpyExceptionHandler();
        $cache = $this->cache($diagnostics, $handler);

        $gone = $this->descriptor('gone');
        (new Filesystem())->deleteDirectory($gone['path']);

        $this->writeCachePayload($cache, [
            'blog' => $this->descriptor('blog'),
            'gone' => $gone,
        ], ['blog', 'gone']);

        $loaded = $cache->load();

        self::assertSame(['blog'], array_keys($loaded['modules']));

        // No exception exists for a vanished directory — diagnostics only.
        $diagnostics->shouldHaveReceived('moduleSkipped')->once()->with(
            'gone',
            Mockery::pattern('/no longer exists/'),
        );
        self::assertSame([], $handler->reported);
    }

    /**
     * @param array<string, mixed>|null $manifest
     *
     * @return array{path: string, namespace: string, manifest: array<string, mixed>}
     */
    private function descriptor(string $name, ?array $manifest = null): array
    {
        $path = $this->tempDir . '/app/Modules/' . ucfirst($name);

        if (! is_dir($path)) {
            mkdir($path, 0755, true);
        }

        return [
            'path' => $path,
            'namespace' => 'App\\Modules\\' . ucfirst($name),
            'manifest' => $manifest ?? ModuleFactory::make(name: $name)->toDescriptorArray(),
        ];
    }

    /**
     * @param array<string, array{path: string, namespace: string, manifest: array<string, mixed>}> $modules
     * @param list<string>                                                                          $loadOrder
     */
    private function writeCachePayload(ModuleRegistryCache $cache, array $modules, array $loadOrder): void
    {
        file_put_contents($cache->cachePath(), '<?php return ' . var_export([
            'version' => 1,
            'modules' => $modules,
            'load_order' => $loadOrder,
        ], true) . ';');
    }

    private function cache(
        ?ModuleDiagnosticsInterface $diagnostics = null,
        ?SpyExceptionHandler $exceptionHandler = null,
        ?ModuleStateRepositoryInterface $stateRepository = null,
    ): ModuleRegistryCache {
        if ($stateRepository === null) {
            $stateRepo = $this->createMock(ModuleStateRepositoryInterface::class);
            $stateRepo->method('readState')->willReturn(ModuleState::defaultDisabled());
            $stateRepository = $stateRepo;
        }

        return new ModuleRegistryCache(
            validator: new ManifestValidator(new ManifestSettingsValidator()),
            layout: new ModuleLayout(),
            stateRepository: $stateRepository,
            basePath: $this->tempDir,
            exceptionHandler: $exceptionHandler ?? new SpyExceptionHandler(),
            diagnostics: $diagnostics ?? new NullModuleDiagnostics(),
        );
    }

}
