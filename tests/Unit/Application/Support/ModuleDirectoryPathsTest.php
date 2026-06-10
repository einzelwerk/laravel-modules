<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Unit\Application\Support;

use Ewk\LaravelModules\Application\Support\ModuleDirectoryPaths;
use Ewk\LaravelModules\Exceptions\InvalidConfigurationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ModuleDirectoryPaths::class)]
#[Group('lifecycle')]
final class ModuleDirectoryPathsTest extends TestCase
{
    private string $basePath;

    private string $appPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->basePath = '/project';
        $this->appPath = '/project/app';
    }

    #[Test]
    public function defaultTargetRootReturnsFirstConfiguredRoot(): void
    {
        $paths = $this->makePaths(['app/Modules', 'app/Integrations']);

        $this->assertSame('/project/app/Modules', $paths->defaultTargetRoot());
    }

    #[Test]
    public function resolveTargetRootAcceptsConfiguredRoot(): void
    {
        $paths = $this->makePaths(['app/Modules', 'app/Integrations']);

        $this->assertSame('/project/app/Integrations', $paths->resolveTargetRoot('app/Integrations'));
    }

    #[Test]
    public function resolveTargetRootRejectsUnknownRoot(): void
    {
        $paths = $this->makePaths(['app/Modules']);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageMatches('/not a configured module root/');

        $paths->resolveTargetRoot('app/Unknown');
    }

    #[Test]
    public function configuredRootsRejectsRootOutsideAppPath(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageMatches('/resolves outside app_path/');

        $paths = $this->makePaths(['vendor/some-package']);
        $paths->configuredRoots();
    }

    // Structural validation (non-empty list, non-empty string entries) is owned
    // by ModulePathsConfig and locked in ModulePathsConfigTest /
    // ModuleLoaderServiceProviderTest. This service owns only the app_path guard
    // asserted above.

    #[Test]
    public function targetModulePathBuildsStudlyCasePath(): void
    {
        $paths = $this->makePaths(['app/Modules']);

        $this->assertSame(
            '/project/app/Modules/UserAuth',
            $paths->targetModulePath('/project/app/Modules', 'user_auth'),
        );
    }

    #[Test]
    public function targetModulePathHandlesSimpleName(): void
    {
        $paths = $this->makePaths(['app/Modules']);

        $this->assertSame(
            '/project/app/Modules/Blog',
            $paths->targetModulePath('/project/app/Modules', 'blog'),
        );
    }

    #[Test]
    public function backupRootKeepsAbsoluteConfiguredPath(): void
    {
        $paths = $this->makePaths(['app/Modules'], '/custom/backups');

        $this->assertSame('/custom/backups', $paths->backupRoot());
    }

    #[Test]
    public function backupRootResolvesRelativePathAgainstBasePath(): void
    {
        $paths = $this->makePaths(['app/Modules'], 'storage/app/module-backups');

        $this->assertSame('/project/storage/app/module-backups', $paths->backupRoot());
    }

    #[Test]
    public function backupPathIncludesModuleNameAndTimestamp(): void
    {
        $paths = $this->makePaths(['app/Modules'], '/backups');

        $result = $paths->backupPath('blog');

        $this->assertMatchesRegularExpression('#^/backups/blog-\d{8}-\d{6}-[0-9a-f]{8}$#', $result);
    }

    /**
     * @param list<string> $directories
     */
    private function makePaths(
        array $directories,
        string $backup = '/project/storage/app/module-backups',
    ): ModuleDirectoryPaths {
        return new ModuleDirectoryPaths(
            directories: $directories,
            basePath: $this->basePath,
            appPath: $this->appPath,
            configuredBackupRoot: $backup,
        );
    }
}
