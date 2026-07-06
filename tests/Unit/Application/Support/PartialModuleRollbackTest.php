<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Unit\Application\Support;

use Ewk\LaravelModules\Application\Support\ModuleDirectoryOperations;
use Ewk\LaravelModules\Application\Support\ModuleDirectoryPaths;
use Ewk\LaravelModules\Application\Support\PartialModuleRollback;
use Ewk\LaravelModules\Contracts\ModuleStateRepositoryInterface;
use Ewk\LaravelModules\Support\LocalFilesystem;
use Ewk\LaravelModules\Tests\Support\UsesTempDirectory;
use Illuminate\Filesystem\Filesystem;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(PartialModuleRollback::class)]
#[Group('lifecycle')]
final class PartialModuleRollbackTest extends TestCase
{
    use MockeryPHPUnitIntegration;
    use UsesTempDirectory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTempDirectory('rollback');
    }

    protected function tearDown(): void
    {
        $this->deleteTempDirectory();
        parent::tearDown();
    }

    #[Test]
    public function rollbackConfirmsRemovalOnSuccess(): void
    {
        $targetPath = $this->tempDir . '/Blog';
        mkdir($targetPath, 0755, true);
        file_put_contents($targetPath . '/dummy.txt', 'content');

        /** @var ModuleStateRepositoryInterface&Mockery\MockInterface $stateRepo */
        $stateRepo = Mockery::mock(ModuleStateRepositoryInterface::class);
        $stateRepo->shouldReceive('delete')->with('blog')->once();

        $rollback = new PartialModuleRollback($this->makeDirectoryOps(), $stateRepo);

        $note = $rollback->rollback('blog', $targetPath);

        $this->assertSame(' Rolled back target directory.', $note);
        $this->assertDirectoryDoesNotExist($targetPath);
    }

    #[Test]
    public function rollbackReportsWhenTargetDirectoryCannotBeRemoved(): void
    {
        $targetPath = $this->tempDir . '/Blog';
        mkdir($targetPath, 0755, true);
        file_put_contents($targetPath . '/dummy.txt', 'content');
        // Read-only directory: entries inside cannot be unlinked, so the
        // directory survives the delete attempt.
        chmod($targetPath, 0555);

        /** @var ModuleStateRepositoryInterface&Mockery\MockInterface $stateRepo */
        $stateRepo = Mockery::mock(ModuleStateRepositoryInterface::class);
        $stateRepo->shouldReceive('delete')->with('blog')->once();

        $rollback = new PartialModuleRollback($this->makeDirectoryOps(), $stateRepo);

        try {
            $note = $rollback->rollback('blog', $targetPath);
        } finally {
            chmod($targetPath, 0755);
        }

        $this->assertStringContainsString('could not be removed', $note);
        $this->assertStringNotContainsString('Rolled back', $note);
        $this->assertDirectoryExists($targetPath);
    }

    #[Test]
    public function rollbackReturnsCleanupNoteWhenStateDeleteFails(): void
    {
        $targetPath = $this->tempDir . '/Blog';
        mkdir($targetPath, 0755, true);

        /** @var ModuleStateRepositoryInterface&Mockery\MockInterface $stateRepo */
        $stateRepo = Mockery::mock(ModuleStateRepositoryInterface::class);
        $stateRepo->shouldReceive('delete')
            ->andThrow(new RuntimeException('state delete failed'));

        $rollback = new PartialModuleRollback($this->makeDirectoryOps(), $stateRepo);

        $note = $rollback->rollback('blog', $targetPath);

        $this->assertStringContainsString('State cleanup also failed', $note);
        $this->assertStringContainsString('state delete failed', $note);
    }

    #[Test]
    public function rollbackHandlesNonExistentDirectory(): void
    {
        /** @var ModuleStateRepositoryInterface&Mockery\MockInterface $stateRepo */
        $stateRepo = Mockery::mock(ModuleStateRepositoryInterface::class);
        $stateRepo->shouldReceive('delete')->once();

        $rollback = new PartialModuleRollback($this->makeDirectoryOps(), $stateRepo);

        $note = $rollback->rollback('blog', $this->tempDir . '/Nonexistent');

        $this->assertSame(' Rolled back target directory.', $note);
    }

    private function makeDirectoryOps(): ModuleDirectoryOperations
    {
        return new ModuleDirectoryOperations(
            new LocalFilesystem(new Filesystem()),
            new ModuleDirectoryPaths(
                directories: ['app/Modules'],
                basePath: $this->tempDir,
                appPath: $this->tempDir . '/app',
                configuredBackupRoot: $this->tempDir . '/storage/app/module-backups',
            ),
        );
    }
}
