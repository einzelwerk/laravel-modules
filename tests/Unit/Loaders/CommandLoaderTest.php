<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Unit\Loaders;

use Ewk\LaravelModules\Loaders\CommandLoader;
use Ewk\LaravelModules\Loaders\VO\LoadStatus;
use Ewk\LaravelModules\Loaders\VO\SkipReason;
use Ewk\LaravelModules\Support\ContainerLifecycleHooks;
use Ewk\LaravelModules\Support\ModuleLayout;
use Ewk\LaravelModules\Tests\Support\ModuleFactory;
use Ewk\LaravelModules\Tests\Support\Stubs\CommandRecordingKernel;
use Ewk\LaravelModules\Tests\Support\UsesTempDirectory;
use Illuminate\Contracts\Console\Kernel as ConsoleKernelContract;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

#[CoversClass(CommandLoader::class)]
#[Group('loaders')]
final class CommandLoaderTest extends TestCase
{
    use UsesTempDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTempDirectory('command-loader');
    }

    protected function tearDown(): void
    {
        $this->deleteTempDirectory();

        parent::tearDown();
    }

    #[Test]
    public function registersCommandPathsViaKernel(): void
    {
        $modulePath = $this->tempDir . '/Blog';
        $commandsDir = $modulePath . '/Console/Commands';
        mkdir($commandsDir, 0755, true);
        file_put_contents($commandsDir . '/PublishPostCommand.php', '<?php // command');
        $app = new Application($this->tempDir);
        $kernel = new CommandRecordingKernel();

        $report = $this->loader($app)
            ->load(ModuleFactory::make(path: $modulePath, namespace: 'App\\Modules\\Blog'));

        $app->singleton(ConsoleKernelContract::class, static fn(): CommandRecordingKernel => $kernel);
        $app->make(ConsoleKernelContract::class);

        self::assertSame([], $kernel->addedCommandPaths);

        $app->boot();

        self::assertContains($commandsDir, $kernel->addedCommandPaths);
        self::assertTrue($report->wasApplied());
        self::assertSame(['commands' => ['Console/Commands']], $report->artifacts);
    }

    #[Test]
    public function registersCommandPathsWhenContractKernelWasAlreadyResolved(): void
    {
        $modulePath = $this->tempDir . '/Blog';
        $commandsDir = $modulePath . '/Console/Commands';
        mkdir($commandsDir, 0755, true);
        $app = new Application($this->tempDir);
        $kernel = new CommandRecordingKernel();
        $app->instance(ConsoleKernelContract::class, $kernel);
        $app->make(ConsoleKernelContract::class);

        $this->loader($app)
            ->load(ModuleFactory::make(path: $modulePath, namespace: 'App\\Modules\\Blog'));

        self::assertSame([], $kernel->addedCommandPaths);

        $app->boot();

        self::assertContains($commandsDir, $kernel->addedCommandPaths);
    }

    #[Test]
    public function registersCommandPathsImmediatelyWhenAppIsAlreadyBooted(): void
    {
        $modulePath = $this->tempDir . '/Blog';
        $commandsDir = $modulePath . '/Console/Commands';
        mkdir($commandsDir, 0755, true);
        $app = new Application($this->tempDir);
        $kernel = new CommandRecordingKernel();
        $app->instance(ConsoleKernelContract::class, $kernel);
        $app->make(ConsoleKernelContract::class);
        $app->boot();

        $this->loader($app)
            ->load(ModuleFactory::make(path: $modulePath, namespace: 'App\\Modules\\Blog'));

        self::assertContains($commandsDir, $kernel->addedCommandPaths);
    }

    #[Test]
    public function returnsEarlyWhenCommandsDirectoryIsMissing(): void
    {
        $app = new Application($this->tempDir);
        $kernel = new CommandRecordingKernel();

        $report = $this->loader($app)
            ->load(ModuleFactory::make(path: $this->tempDir . '/Blog'));

        $app->singleton(ConsoleKernelContract::class, static fn(): CommandRecordingKernel => $kernel);
        $app->make(ConsoleKernelContract::class);
        $app->boot();

        self::assertSame([], $kernel->addedCommandPaths);
        self::assertSame(LoadStatus::Skipped, $report->status);
        self::assertSame(SkipReason::NoDirectory, $report->reason);
    }

    #[Test]
    public function returnsEarlyWhenNotRunningInConsole(): void
    {
        $modulePath = $this->tempDir . '/Blog';
        $commandsDir = $modulePath . '/Console/Commands';
        mkdir($commandsDir, 0755, true);
        file_put_contents($commandsDir . '/SomeCommand.php', '<?php // command');
        $app = new Application($this->tempDir);
        $reflection = new ReflectionProperty(Application::class, 'isRunningInConsole');
        $reflection->setValue($app, false);
        $kernel = new CommandRecordingKernel();

        $report = $this->loader($app)
            ->load(ModuleFactory::make(path: $modulePath, namespace: 'App\\Modules\\Blog'));

        $app->singleton(ConsoleKernelContract::class, static fn(): CommandRecordingKernel => $kernel);
        $app->make(ConsoleKernelContract::class);
        $app->boot();

        self::assertSame([], $kernel->addedCommandPaths);
        self::assertSame(LoadStatus::Skipped, $report->status);
        self::assertSame(SkipReason::NotRunningInConsole, $report->reason);
    }

    private function loader(Application $app): CommandLoader
    {
        return new CommandLoader($app, new ContainerLifecycleHooks($app), new Filesystem(), new ModuleLayout());
    }
}
