<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Unit\Loaders;

use Ewk\LaravelModules\Loaders\BladeComponentLoader;
use Ewk\LaravelModules\Loaders\VO\LoadStatus;
use Ewk\LaravelModules\Loaders\VO\SkipReason;
use Ewk\LaravelModules\Support\ContainerLifecycleHooks;
use Ewk\LaravelModules\Support\ModuleLayout;
use Ewk\LaravelModules\Tests\Support\ModuleFactory;
use Ewk\LaravelModules\Tests\Support\UsesTempDirectory;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\View\Compilers\BladeCompiler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(BladeComponentLoader::class)]
#[Group('loaders')]
final class BladeComponentLoaderTest extends TestCase
{
    use UsesTempDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTempDirectory('blade-component-loader');
    }

    protected function tearDown(): void
    {
        $this->deleteTempDirectory();

        parent::tearDown();
    }

    #[Test]
    public function registersBladeComponentNamespaceForModule(): void
    {
        $modulePath = $this->tempDir . '/Blog';
        mkdir($modulePath . '/View/Components', 0755, true);
        $blade = new BladeCompiler(new Filesystem(), $this->tempDir);
        $app = new Application($this->tempDir);
        $app->singleton(BladeCompiler::class, static fn(): BladeCompiler => $blade);

        $report = $this->loader($app)
            ->load(ModuleFactory::make(name: 'blog', path: $modulePath, namespace: 'App\\Modules\\Blog'));

        self::assertFalse($app->resolved(BladeCompiler::class));

        $app->make(BladeCompiler::class);

        $namespaces = $blade->getClassComponentNamespaces();
        self::assertArrayHasKey('blog', $namespaces);
        self::assertSame('App\\Modules\\Blog\\View\\Components', $namespaces['blog']);
        self::assertTrue($report->wasApplied());
        self::assertSame(['components' => ['View/Components']], $report->artifacts);
    }

    #[Test]
    public function registersBladeComponentNamespaceWhenCompilerWasAlreadyResolved(): void
    {
        $modulePath = $this->tempDir . '/Blog';
        mkdir($modulePath . '/View/Components', 0755, true);
        $blade = new BladeCompiler(new Filesystem(), $this->tempDir);
        $app = new Application($this->tempDir);
        $app->instance(BladeCompiler::class, $blade);
        $app->make(BladeCompiler::class);

        $this->loader($app)
            ->load(ModuleFactory::make(name: 'blog', path: $modulePath, namespace: 'App\\Modules\\Blog'));

        $namespaces = $blade->getClassComponentNamespaces();
        self::assertArrayHasKey('blog', $namespaces);
        self::assertSame('App\\Modules\\Blog\\View\\Components', $namespaces['blog']);
    }

    #[Test]
    public function returnsEarlyWhenBladeComponentsDirectoryIsMissing(): void
    {
        $blade = new BladeCompiler(new Filesystem(), $this->tempDir);
        $app = new Application($this->tempDir);
        $app->singleton(BladeCompiler::class, static fn(): BladeCompiler => $blade);

        $report = $this->loader($app)
            ->load(ModuleFactory::make(path: $this->tempDir . '/Missing'));

        $app->make(BladeCompiler::class);

        self::assertSame([], $blade->getClassComponentNamespaces());
        self::assertSame(LoadStatus::Skipped, $report->status);
        self::assertSame(SkipReason::NoDirectory, $report->reason);
    }

    private function loader(Application $app): BladeComponentLoader
    {
        return new BladeComponentLoader(new ContainerLifecycleHooks($app), new Filesystem(), new ModuleLayout());
    }
}
