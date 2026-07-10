<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Unit\Support;

use Ewk\LaravelModules\Exceptions\FileLockException;
use Ewk\LaravelModules\Support\FileLock;
use Ewk\LaravelModules\Tests\Support\UsesTempDirectory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(FileLock::class)]
#[Group('support')]
final class FileLockTest extends TestCase
{
    use UsesTempDirectory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTempDirectory('file_lock');
    }

    protected function tearDown(): void
    {
        $this->deleteTempDirectory();
        parent::tearDown();
    }

    #[Test]
    public function keepsStableHashedLockFileAfterCallback(): void
    {
        $locks = new FileLock($this->tempDir . '/locks');

        $result = $locks->synchronized('module-state:blog', static fn(): string => 'done');

        self::assertSame('done', $result);
        self::assertFileExists($locks->path('module-state:blog'));
        self::assertSame(
            hash('sha256', 'module-state:blog') . '.lock',
            basename($locks->path('module-state:blog')),
        );
    }

    #[Test]
    public function failFastLockReportsContention(): void
    {
        $locks = new FileLock($this->tempDir . '/locks');

        $this->expectException(FileLockException::class);
        $this->expectExceptionMessage('already held');

        $locks->synchronized(
            'registry',
            fn(): mixed => $locks->trySynchronized('registry', static fn(): null => null),
        );
    }
}
