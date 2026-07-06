<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Feature\MoonShine;

use Ewk\LaravelModules\Contracts\ModuleRegistryInterface;
use Ewk\LaravelModules\Manifest\VO\Module;
use Ewk\LaravelModules\Providers\ModuleLoaderServiceProvider;
use Ewk\LaravelModules\Tests\Fixtures\MoonShineModules\Alpha\MoonShine\Pages\AlphaDashboardPage;
use Ewk\LaravelModules\Tests\Fixtures\MoonShineModules\Alpha\MoonShine\Resources\AlphaFirstResource;
use Ewk\LaravelModules\Tests\Fixtures\MoonShineModules\Beta\MoonShine\Pages\BetaDashboardPage;
use Ewk\LaravelModules\Tests\Fixtures\MoonShineModules\Beta\MoonShine\Resources\BetaFirstResource;
use Ewk\LaravelModules\Tests\Support\FakeModuleRegistry;
use Ewk\LaravelModules\Tests\Support\ModuleFactory;
use Illuminate\Foundation\Application;
use MoonShine\Contracts\Core\DependencyInjection\CoreContract;
use MoonShine\Laravel\Providers\MoonShineServiceProvider;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * Regression for the "only the first module's namespace wins" bug: the vendor
 * `$core->autoload($namespace)` channel memoizes its first scan, so per-module
 * autoload calls silently dropped every module after the first. This test runs
 * against the real MoonShine core (no Mockery) and proves classes of BOTH
 * enabled modules end up registered.
 */
#[Group('feature')]
final class ModuleResourceAutoloadTest extends TestCase
{
    private const string FIXTURE_NAMESPACE = 'Ewk\\LaravelModules\\Tests\\Fixtures\\MoonShineModules';

    /**
     * @param Application $app
     *
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [MoonShineServiceProvider::class];
    }

    #[Test]
    public function registersResourcesAndPagesOfAllEnabledModulesOnRealCore(): void
    {
        $app = $this->application();
        // Admin UI off: keep the core registry limited to the module classes
        // under test.
        $app['config']->set('modules.moonshine.enabled', false);

        $provider = new ModuleLoaderServiceProvider($app);
        $provider->register();

        $registry = new FakeModuleRegistry();
        $registry->add($this->fixtureModule('alpha', 'Alpha'));
        $registry->add($this->fixtureModule('beta', 'Beta'));
        $app->instance(ModuleRegistryInterface::class, $registry);

        $provider->boot();

        $core = $app->make(CoreContract::class);
        self::assertInstanceOf(CoreContract::class, $core);

        $resourceClasses = $this->classNames($core->getResources());
        $pageClasses = $this->classNames($core->getPages());

        self::assertContains(AlphaFirstResource::class, $resourceClasses);
        self::assertContains(BetaFirstResource::class, $resourceClasses);
        self::assertContains(AlphaDashboardPage::class, $pageClasses);
        self::assertContains(BetaDashboardPage::class, $pageClasses);
    }

    /**
     * @param iterable<object> $instances
     *
     * @return list<class-string>
     */
    private function classNames(iterable $instances): array
    {
        $classes = [];

        foreach ($instances as $instance) {
            $classes[] = $instance::class;
        }

        return $classes;
    }

    private function fixtureModule(string $name, string $directory): Module
    {
        return ModuleFactory::make(
            name: $name,
            path: \dirname(__DIR__, 2) . '/Fixtures/MoonShineModules/' . $directory,
            namespace: self::FIXTURE_NAMESPACE . '\\' . $directory,
        );
    }

    private function application(): Application
    {
        if ($this->app === null) {
            self::fail('Testbench application is not initialized.');
        }

        return $this->app;
    }
}
