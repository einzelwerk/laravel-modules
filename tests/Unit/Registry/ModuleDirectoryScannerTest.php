<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Unit\Registry;

use Ewk\LaravelModules\Contracts\ModuleDiagnosticsInterface;
use Ewk\LaravelModules\Exceptions\InvalidConfigurationException;
use Ewk\LaravelModules\Registry\ModuleDirectoryScanner;
use Ewk\LaravelModules\Support\LocalFilesystem;
use Ewk\LaravelModules\Support\Logging\NullModuleDiagnostics;
use Ewk\LaravelModules\Support\ModuleLayout;
use Illuminate\Filesystem\Filesystem;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ModuleDirectoryScanner::class)]
#[Group('registry')]
final class ModuleDirectoryScannerTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = sys_get_temp_dir() . '/laravel-modules-scanner-' . bin2hex(random_bytes(6));
        mkdir($this->tempDir . '/app/Modules', 0755, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->tempDir);

        parent::tearDown();
    }

    #[Test]
    public function scansConfiguredDirectories(): void
    {
        $this->createModule('Blog');
        $this->createModule('Users');

        $paths = $this->scanner(['app/Modules'])->scan();

        self::assertCount(2, $paths);
        self::assertStringContainsString('Blog', $paths[0]);
        self::assertStringContainsString('Users', $paths[1]);
    }

    #[Test]
    public function ignoresDirectoriesWithoutManifest(): void
    {
        $this->createModule('Blog');
        mkdir($this->tempDir . '/app/Modules/Empty', 0755, true);

        $paths = $this->scanner(['app/Modules'])->scan();

        self::assertCount(1, $paths);
    }

    // Structural validation of `modules.paths.directories` (non-array config,
    // non-string / empty entries) now lives at the composition root, before the
    // scanner is constructed. Those cases are locked in
    // ModuleLoaderServiceProviderTest; the scanner only owns the app_path guard.

    #[Test]
    public function returnsSortedPaths(): void
    {
        $this->createModule('Zzz');
        $this->createModule('Aaa');

        $paths = $this->scanner(['app/Modules'])->scan();

        self::assertStringContainsString('Aaa', $paths[0]);
        self::assertStringContainsString('Zzz', $paths[1]);
    }

    #[Test]
    public function returnsEmptyForMissingDirectory(): void
    {
        $paths = $this->scanner(['app/NonexistentPath'])->scan();

        self::assertSame([], $paths);
    }

    #[Test]
    public function throwsForDirectoryOutsideAppPath(): void
    {
        $outsideDir = $this->tempDir . '/outside';
        mkdir($outsideDir . '/Modules/Blog', 0755, true);
        file_put_contents($outsideDir . '/Modules/Blog/module.json', '{}');

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('resolves outside app_path()');

        $this->scanner(['outside/Modules'])->scan();
    }

    #[Test]
    public function reportsAMissingRootToDiagnosticsWithTheRelativeDirectory(): void
    {
        /** @var ModuleDiagnosticsInterface&Mockery\MockInterface $diagnostics */
        $diagnostics = Mockery::spy(ModuleDiagnosticsInterface::class);

        $this->scanner(['app/NonexistentPath'], $diagnostics)->scan();

        $diagnostics->shouldHaveReceived('discoveryRootMissing')->once()->with('app/NonexistentPath');
    }

    #[Test]
    public function reportsARejectedRootToDiagnosticsBeforeThrowing(): void
    {
        $outsideDir = $this->tempDir . '/outside';
        mkdir($outsideDir . '/Modules/Blog', 0755, true);
        file_put_contents($outsideDir . '/Modules/Blog/module.json', '{}');

        /** @var ModuleDiagnosticsInterface&Mockery\MockInterface $diagnostics */
        $diagnostics = Mockery::spy(ModuleDiagnosticsInterface::class);

        try {
            $this->scanner(['outside/Modules'], $diagnostics)->scan();
            self::fail('Expected InvalidConfigurationException');
        } catch (InvalidConfigurationException) {
            // expected
        }

        $diagnostics->shouldHaveReceived('discoveryRootRejected')
            ->once()
            ->with('outside/Modules', Mockery::type('string'));
    }

    /**
     * @param list<string> $directories
     */
    private function scanner(array $directories, ?ModuleDiagnosticsInterface $diagnostics = null): ModuleDirectoryScanner
    {
        return new ModuleDirectoryScanner(
            directories: $directories,
            filesystem: new LocalFilesystem(new Filesystem()),
            layout: new ModuleLayout(),
            basePath: $this->tempDir,
            appPath: $this->tempDir . '/app',
            diagnostics: $diagnostics ?? new NullModuleDiagnostics(),
        );
    }

    private function createModule(string $name): void
    {
        $path = $this->tempDir . '/app/Modules/' . $name;
        mkdir($path, 0755, true);
        file_put_contents($path . '/module.json', '{}');
    }

}
