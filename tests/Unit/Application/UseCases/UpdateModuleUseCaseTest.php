<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Unit\Application\UseCases;

use Ewk\LaravelModules\Application\Enums\LifecycleOperation;
use Ewk\LaravelModules\Application\Support\LifecycleRegistryInvalidator;
use Ewk\LaravelModules\Application\UseCases\UpdateModuleUseCase;
use Ewk\LaravelModules\Contracts\ModuleDiagnosticsInterface;
use Ewk\LaravelModules\Contracts\ModuleManifestRepositoryInterface;
use Ewk\LaravelModules\Exceptions\ManifestWriteException;
use Ewk\LaravelModules\Exceptions\ModuleUpdateException;
use Ewk\LaravelModules\Support\Logging\NullModuleDiagnostics;
use Ewk\LaravelModules\Tests\Support\CreatesLifecycleEnvironment;
use Ewk\LaravelModules\Tests\Support\CreatesModuleFiles;
use Ewk\LaravelModules\Tests\Support\CreatesSourceArchive;
use Illuminate\Filesystem\Filesystem;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Throwable;
use stdClass;
use RuntimeException;

#[CoversClass(UpdateModuleUseCase::class)]
#[Group('lifecycle')]
final class UpdateModuleUseCaseTest extends TestCase
{
    use CreatesLifecycleEnvironment;
    use CreatesModuleFiles;
    use CreatesSourceArchive;
    use MockeryPHPUnitIntegration;

    private const string VALID_CHECKSUM = 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855';

    private string $tempDir;

    private string $stateRoot;

    private Filesystem $filesystem;

    protected function setUp(): void
    {
        parent::setUp();
        $this->filesystem = new Filesystem();
        $this->tempDir = sys_get_temp_dir() . '/update_test_' . uniqid();
        $this->stateRoot = $this->tempDir . '/storage/app/private/modules';
        $this->filesystem->makeDirectory($this->tempDir . '/bootstrap/cache', 0755, true);
        $this->filesystem->makeDirectory($this->tempDir . '/app/Modules', 0755, true);
        $this->filesystem->makeDirectory($this->tempDir . '/backups', 0755, true);
        $this->filesystem->makeDirectory($this->tempDir . '/sources', 0755, true);
    }

    protected function tearDown(): void
    {
        $this->filesystem->deleteDirectory($this->tempDir);
        parent::tearDown();
    }

    #[Test]
    public function updatesModuleSuccessfully(): void
    {
        $this->createInstalledModule('blog', '1.0.0');
        $sourceDir = $this->createSourceZip('blog', '2.0.0');
        $useCase = $this->makeUseCase();

        $result = $useCase->execute('blog', $sourceDir);

        $this->assertSame('1.0.0', $result->oldVersion->value);
        $this->assertSame('2.0.0', $result->newVersion->value);
        $this->assertSame('blog', $result->name);
    }

    #[Test]
    public function throwsOnNameMismatch(): void
    {
        $this->createInstalledModule('blog', '1.0.0');
        $sourceDir = $this->createSourceZip('forum', '2.0.0');
        $useCase = $this->makeUseCase();

        $this->expectException(ModuleUpdateException::class);
        $this->expectExceptionMessageMatches('/mismatch/');

        $useCase->execute('blog', $sourceDir);
    }

    #[Test]
    public function preservesStateFromTarget(): void
    {
        $this->createInstalledModule('blog', '1.0.0', enabled: false, installedAt: '2026-01-01T00:00:00+00:00');
        $sourceDir = $this->createSourceZip('blog', '2.0.0');
        $useCase = $this->makeUseCase();

        $result = $useCase->execute('blog', $sourceDir);

        $state = json_decode(file_get_contents($this->stateRoot . '/blog/state.json'), true);
        $this->assertFalse($state['enabled']);
        $this->assertSame('2026-01-01T00:00:00+00:00', $state['installed_at']);
    }

    #[Test]
    public function preservesValidExplicitValues(): void
    {
        $schema = [
            'enable_comments' => ['type' => 'bool', 'default' => true],
            'max_posts' => ['type' => 'int', 'default' => 20, 'min' => 1, 'max' => 100],
        ];
        $values = ['enable_comments' => false, 'max_posts' => 50];

        $this->createInstalledModule('blog', '1.0.0', schema: $schema, values: $values);
        $sourceDir = $this->createSourceZip('blog', '2.0.0', schema: $schema);
        $useCase = $this->makeUseCase();

        $result = $useCase->execute('blog', $sourceDir);

        $state = json_decode(file_get_contents($this->stateRoot . '/blog/state.json'), true);
        $this->assertFalse($state['settings']['values']['enable_comments']);
        $this->assertSame(50, $state['settings']['values']['max_posts']);
        $this->assertEmpty($result->skippedValues);
    }

    #[Test]
    public function skippedValuesHaveReasons(): void
    {
        $oldSchema = [
            'enable_comments' => ['type' => 'bool', 'default' => true],
            'old_feature' => ['type' => 'bool', 'default' => false],
            'bad_value' => ['type' => 'int', 'default' => 1, 'min' => 1, 'max' => 10],
        ];
        $oldValues = ['enable_comments' => false, 'old_feature' => true, 'bad_value' => 5];
        $newSchema = [
            'enable_comments' => ['type' => 'bool', 'default' => true],
            'bad_value' => ['type' => 'int', 'default' => 1, 'min' => 1, 'max' => 3],
        ];

        $this->createInstalledModule('blog', '1.0.0', schema: $oldSchema, values: $oldValues);
        $sourceDir = $this->createSourceZip('blog', '2.0.0', schema: $newSchema);
        $useCase = $this->makeUseCase();

        $result = $useCase->execute('blog', $sourceDir);

        $removedKey = null;
        $invalidKey = null;
        foreach ($result->skippedValues as $skipped) {
            if ($skipped->key === 'old_feature') {
                $removedKey = $skipped;
            }
            if ($skipped->key === 'bad_value') {
                $invalidKey = $skipped;
            }
        }

        $this->assertNotNull($removedKey);
        $this->assertSame('removed from schema', $removedKey->reason);

        $this->assertNotNull($invalidKey);
        $this->assertStringContainsString('invalid value', $invalidKey->reason);
    }

    #[Test]
    public function skipsRemovedSchemaKeys(): void
    {
        $oldSchema = [
            'enable_comments' => ['type' => 'bool', 'default' => true],
            'old_feature' => ['type' => 'bool', 'default' => false],
        ];
        $oldValues = ['enable_comments' => false, 'old_feature' => true];
        $newSchema = ['enable_comments' => ['type' => 'bool', 'default' => true]];

        $this->createInstalledModule('blog', '1.0.0', schema: $oldSchema, values: $oldValues);
        $sourceDir = $this->createSourceZip('blog', '2.0.0', schema: $newSchema);
        $useCase = $this->makeUseCase();

        $result = $useCase->execute('blog', $sourceDir);

        $skippedKeys = array_map(fn($s) => $s->key, $result->skippedValues);
        $this->assertContains('old_feature', $skippedKeys);
    }

    #[Test]
    public function rollbackOnManifestWriteFailure(): void
    {
        $this->createInstalledModule('blog', '1.0.0');
        $sourceDir = $this->createSourceZip('blog', '2.0.0');

        $originalManifest = json_decode(file_get_contents($this->tempDir . '/app/Modules/Blog/module.json'), true);
        $originalState = json_decode(file_get_contents($this->stateRoot . '/blog/state.json'), true);

        $failingManifests = $this->createMock(ModuleManifestRepositoryInterface::class);
        $failingManifests->method('load')->willReturnCallback(
            fn(string $path) => $this->makeRealManifestRepo()->load($path),
        );
        $failingManifests->method('writeManifest')->willThrowException(
            new ManifestWriteException('simulated write failure'),
        );

        $useCase = $this->makeUseCase(manifestRepository: $failingManifests);

        try {
            $useCase->execute('blog', $sourceDir);
            $this->fail('Expected ModuleUpdateException');
        } catch (ModuleUpdateException $e) {
            $this->assertStringContainsString('restored from backup', $e->getMessage());
            $this->assertInstanceOf(ManifestWriteException::class, $e->getPrevious());
        }

        $restoredManifest = json_decode(file_get_contents($this->tempDir . '/app/Modules/Blog/module.json'), true);
        $restoredState = json_decode(file_get_contents($this->stateRoot . '/blog/state.json'), true);
        $this->assertSame($originalManifest, $restoredManifest);
        $this->assertSame($originalState['enabled'], $restoredState['enabled']);
    }

    #[Test]
    public function doubleFaultPersistAndRestoreFailure(): void
    {
        $this->createInstalledModule('blog', '1.0.0');
        $sourceDir = $this->createSourceZip('blog', '2.0.0');

        $failingManifests = $this->createMock(ModuleManifestRepositoryInterface::class);
        $failingManifests->method('load')->willReturnCallback(
            fn(string $path) => $this->makeRealManifestRepo()->load($path),
        );
        $failingManifests->method('writeManifest')->willReturnCallback(function (): void {
            $backupDirs = glob($this->tempDir . '/backups/blog-*');
            foreach ($backupDirs as $dir) {
                $this->filesystem->deleteDirectory($dir);
            }

            throw new ManifestWriteException('simulated write failure');
        });

        $useCase = $this->makeUseCase(manifestRepository: $failingManifests);

        set_error_handler(static fn(): bool => true, E_WARNING);

        try {
            $useCase->execute('blog', $sourceDir);
            $this->fail('Expected ModuleUpdateException');
        } catch (ModuleUpdateException $e) {
            $this->assertStringContainsString('restore also failed', $e->getMessage());
            $this->assertStringContainsString('Backup remains at', $e->getMessage());
            $this->assertInstanceOf(ManifestWriteException::class, $e->getPrevious());
        } finally {
            restore_error_handler();
        }
    }

    #[Test]
    public function updateUpdatesOriginInstalledVersion(): void
    {
        $this->createInstalledModule('blog', '1.0.0', source: ['kind' => 'zip', 'installed_version' => '1.0.0', 'checksum' => self::VALID_CHECKSUM]);
        $zipPath = $this->createSourceZip('blog', '2.0.0');
        $useCase = $this->makeUseCase();

        $useCase->execute('blog', $zipPath);

        $state = json_decode(file_get_contents($this->stateRoot . '/blog/state.json'), true);
        $this->assertArrayHasKey('source', $state);
        $this->assertSame('zip', $state['source']['kind']);
        $this->assertSame('2.0.0', $state['source']['installed_version']);
        $this->assertSame(hash_file('sha256', $zipPath), $state['source']['checksum']);
    }

    #[Test]
    public function updateWritesArchiveProvenanceWhenSourceAbsent(): void
    {
        $this->createInstalledModule('blog', '1.0.0');
        $zipPath = $this->createSourceZip('blog', '2.0.0');
        $useCase = $this->makeUseCase();

        $useCase->execute('blog', $zipPath);

        $state = json_decode(file_get_contents($this->stateRoot . '/blog/state.json'), true);
        $this->assertArrayHasKey('source', $state);
        $this->assertSame('zip', $state['source']['kind']);
        $this->assertSame('2.0.0', $state['source']['installed_version']);
        $this->assertSame(hash_file('sha256', $zipPath), $state['source']['checksum']);
    }

    #[Test]
    public function updateReplacesOriginDroppingOldChecksum(): void
    {
        // Start from a zip-origin whose checksum is VALID_CHECKSUM, then update from
        // a different archive. The origin is fully REPLACED (ModuleOrigin::forZip),
        // not merged: the new checksum must be present AND the old one must be gone
        // from state.json entirely.
        $this->createInstalledModule('blog', '1.0.0', source: ['kind' => 'zip', 'installed_version' => '1.0.0', 'checksum' => self::VALID_CHECKSUM]);
        $zipPath = $this->createSourceZip('blog', '2.0.0');
        $useCase = $this->makeUseCase();

        $useCase->execute('blog', $zipPath);

        $stateJson = file_get_contents($this->stateRoot . '/blog/state.json');
        $state = json_decode($stateJson, true);

        $newChecksum = hash_file('sha256', $zipPath);
        $this->assertSame($newChecksum, $state['source']['checksum']);
        $this->assertNotSame(self::VALID_CHECKSUM, $state['source']['checksum']);
        $this->assertStringNotContainsString(self::VALID_CHECKSUM, $stateJson);
    }

    #[Test]
    public function updateRewritesLocalOriginToZip(): void
    {
        $this->createInstalledModule('blog', '1.0.0', source: ['kind' => 'local', 'installed_version' => '1.0.0']);
        $zipPath = $this->createSourceZip('blog', '2.0.0');
        $useCase = $this->makeUseCase();

        $useCase->execute('blog', $zipPath);

        $state = json_decode(file_get_contents($this->stateRoot . '/blog/state.json'), true);
        $this->assertSame('zip', $state['source']['kind']);
        $this->assertSame('2.0.0', $state['source']['installed_version']);
        $this->assertSame(hash_file('sha256', $zipPath), $state['source']['checksum']);
    }

    #[Test]
    public function successfulUpdateCleansUpBackup(): void
    {
        $this->createInstalledModule('blog', '1.0.0');
        $sourceDir = $this->createSourceZip('blog', '2.0.0');
        $useCase = $this->makeUseCase();

        $useCase->execute('blog', $sourceDir);

        $backupDirs = glob($this->tempDir . '/backups/blog-*');
        $this->assertEmpty($backupDirs, 'Backup directory should be cleaned up after successful update');
    }

    #[Test]
    public function emitsLifecycleFailedCarryingTheRootCauseWhenPersistenceFails(): void
    {
        $this->createInstalledModule('blog', '1.0.0');
        $sourceDir = $this->createSourceZip('blog', '2.0.0');

        $failingManifests = $this->createMock(ModuleManifestRepositoryInterface::class);
        $failingManifests->method('load')->willReturnCallback(
            fn(string $path) => $this->makeRealManifestRepo()->load($path),
        );
        $failingManifests->method('writeManifest')->willThrowException(
            new ManifestWriteException('simulated write failure'),
        );

        /** @var ModuleDiagnosticsInterface&Mockery\MockInterface $diagnostics */
        $diagnostics = Mockery::spy(ModuleDiagnosticsInterface::class);

        $useCase = $this->makeUseCase(manifestRepository: $failingManifests, diagnostics: $diagnostics);

        try {
            $useCase->execute('blog', $sourceDir);
            $this->fail('Expected ModuleUpdateException');
        } catch (ModuleUpdateException) {
            // expected
        }

        $diagnostics->shouldHaveReceived('lifecycleStarted')->once();
        // The backup is taken before persistence, then rolled back when the write
        // fails — both compensating markers fire before the terminal `failed`.
        $diagnostics->shouldHaveReceived('lifecycleBackupCreated')
            ->once()
            ->with(LifecycleOperation::Update, 'blog', Mockery::type('string'));
        $diagnostics->shouldHaveReceived('lifecycleRolledBack')
            ->once()
            ->with(LifecycleOperation::Update, 'blog', 'persistence');
        // The terminal `failed` carries the wrapped exception whose $previous is
        // the original write failure — the root cause is never lost.
        $diagnostics->shouldHaveReceived('lifecycleFailed')->once()->with(
            LifecycleOperation::Update,
            'blog',
            Mockery::on(static fn(Throwable $e): bool => $e instanceof ModuleUpdateException
                && $e->getPrevious() instanceof ManifestWriteException),
        );
        $diagnostics->shouldNotHaveReceived('lifecycleSucceeded');
    }

    #[Test]
    public function emitsStartedBackupCreatedAndSucceededOnceOnTheHappyPath(): void
    {
        $this->createInstalledModule('blog', '1.0.0');
        $sourceDir = $this->createSourceZip('blog', '2.0.0');

        /** @var ModuleDiagnosticsInterface&Mockery\MockInterface $diagnostics */
        $diagnostics = Mockery::spy(ModuleDiagnosticsInterface::class);

        $useCase = $this->makeUseCase(diagnostics: $diagnostics);

        $useCase->execute('blog', $sourceDir);

        $diagnostics->shouldHaveReceived('lifecycleStarted')->once()->with(LifecycleOperation::Update, 'blog', 'zip');
        $diagnostics->shouldHaveReceived('lifecycleBackupCreated')
            ->once()
            ->with(LifecycleOperation::Update, 'blog', Mockery::type('string'));
        $diagnostics->shouldHaveReceived('lifecycleSucceeded')->once()->with(LifecycleOperation::Update, 'blog');
        $diagnostics->shouldNotHaveReceived('lifecycleFailed');
        $diagnostics->shouldNotHaveReceived('lifecycleRolledBack');
    }

    #[Test]
    public function cacheInvalidationFailurePreservesModuleAndStateBytes(): void
    {
        $this->createInstalledModule('blog', '1.0.0');
        $source = $this->createSourceZip('blog', '2.0.0');
        $manifestPath = $this->tempDir . '/app/Modules/Blog/module.json';
        $statePath = $this->stateRoot . '/blog/state.json';
        $manifestBefore = file_get_contents($manifestPath);
        $stateBefore = file_get_contents($statePath);

        /** @var ModuleDiagnosticsInterface&Mockery\MockInterface $diagnostics */
        $diagnostics = Mockery::spy(ModuleDiagnosticsInterface::class);
        $useCase = $this->makeUseCase(
            diagnostics: $diagnostics,
            invalidator: $this->failingInvalidatorForUpdate(),
        );

        try {
            $useCase->execute('blog', $source);
            self::fail('Expected cache invalidation failure');
        } catch (RuntimeException $exception) {
            self::assertSame('cache forget failed', $exception->getMessage());
        }

        self::assertSame($manifestBefore, file_get_contents($manifestPath));
        self::assertSame($stateBefore, file_get_contents($statePath));
        self::assertSame([], glob($this->tempDir . '/backups/blog-*') ?: []);
        $diagnostics->shouldHaveReceived('lifecycleStarted')->once();
        $diagnostics->shouldHaveReceived('lifecycleFailed')->once();
        $diagnostics->shouldNotHaveReceived('lifecycleSucceeded');
        $diagnostics->shouldNotHaveReceived('lifecycleBackupCreated');
    }

    private function makeUseCase(
        ?ModuleManifestRepositoryInterface $manifestRepository = null,
        ?ModuleDiagnosticsInterface $diagnostics = null,
        ?LifecycleRegistryInvalidator $invalidator = null,
    ): UpdateModuleUseCase {
        $config = $this->lifecycleConfig(backupPath: $this->tempDir . '/backups');
        $stateRepo = $this->lifecycleStateRepository($config);
        $manifests = $this->lifecycleManifestRepository($stateRepo);
        $cache = $this->lifecycleRegistryCache($stateRepo);
        $registry = $this->lifecycleRegistry($manifests, $stateRepo, $config);

        return new UpdateModuleUseCase(
            $registry,
            $manifestRepository ?? $manifests,
            $stateRepo,
            $this->lifecycleSourcePreparer(),
            $this->lifecycleDependencyGuard($registry),
            $this->lifecycleDirectoryOps($this->lifecycleDirectoryPaths($config)),
            $invalidator ?? $this->lifecycleInvalidator($cache, $registry),
            $diagnostics ?? new NullModuleDiagnostics(),
        );
    }

    private function failingInvalidatorForUpdate(): LifecycleRegistryInvalidator
    {
        $config = $this->lifecycleConfig(backupPath: $this->tempDir . '/backups');
        $stateRepo = $this->lifecycleStateRepository($config);
        $registry = $this->lifecycleRegistry($this->lifecycleManifestRepository($stateRepo), $stateRepo, $config);

        return $this->lifecycleFailingInvalidator($registry);
    }

    private function makeRealManifestRepo(): \Ewk\LaravelModules\Manifest\ModuleManifestRepository
    {
        $config = $this->lifecycleConfig(backupPath: $this->tempDir . '/backups');

        return $this->lifecycleManifestRepository($this->lifecycleStateRepository($config));
    }

    /**
     * @param array<string, mixed>      $schema
     * @param array<string, mixed>      $values
     * @param array<string, mixed>|null $source
     */
    private function createInstalledModule(
        string $name,
        string $version,
        bool $enabled = true,
        ?string $installedAt = null,
        array $schema = [],
        array $values = [],
        ?array $source = null,
    ): void {
        $this->writeModuleManifest(
            $this->tempDir . '/app/Modules',
            $name,
            $version,
            schema: $schema ?: new stdClass(),
        );
        $this->writeModuleState($this->stateRoot, $name, $enabled, $installedAt, $values ?: new stdClass(), $source);
    }

    /**
     * @param array<string, mixed> $schema
     */
    private function createSourceZip(string $name, string $version, array $schema = []): string
    {
        return $this->zipModuleSource(
            $this->tempDir . '/sources/' . $name . '-' . $version . '.zip',
            $this->moduleManifestArray($name, $version, schema: $schema ?: new stdClass()),
        );
    }
}
