<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Unit\Application\Support;

use Ewk\LaravelModules\Application\Support\ModuleMutationLock;
use Ewk\LaravelModules\Exceptions\FileLockException;
use Ewk\LaravelModules\Exceptions\ModuleMutationLockedException;
use Ewk\LaravelModules\Support\FileLock;
use Ewk\LaravelModules\Tests\Support\UsesTempDirectory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ModuleMutationLock::class)]
#[Group('lifecycle')]
final class ModuleMutationLockTest extends TestCase
{
    use UsesTempDirectory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTempDirectory('module_mutation_lock');
    }

    protected function tearDown(): void
    {
        $this->deleteTempDirectory();
        parent::tearDown();
    }

    #[Test]
    public function lifecycleHoldsRegistryThenModuleButNotStateLock(): void
    {
        $files = new FileLock($this->tempDir . '/locks');
        $lock = new ModuleMutationLock($files);

        $result = $lock->runLifecycle('blog', function () use ($files): string {
            $this->assertContended($files, 'module-operation:registry');
            $this->assertContended($files, 'module-operation:blog');

            return $files->trySynchronized('module-state:blog', static fn(): string => 'done');
        });

        self::assertSame('done', $result);
    }

    #[Test]
    public function featureWriteContentionBecomesTypedMutationException(): void
    {
        $files = new FileLock($this->tempDir . '/locks');
        $lock = new ModuleMutationLock($files);

        $this->expectException(ModuleMutationLockedException::class);
        $this->expectExceptionMessage('feature-write:blog');

        $files->synchronized(
            'module-operation:blog',
            fn(): mixed => $lock->runFeatureWrite('blog', static fn(): null => null),
        );
    }

    private function assertContended(FileLock $files, string $key): void
    {
        try {
            $files->trySynchronized($key, static fn(): null => null);
            self::fail("Expected lock [{$key}] to be held.");
        } catch (FileLockException $exception) {
            self::assertTrue($exception->isContention());
        }
    }
}
