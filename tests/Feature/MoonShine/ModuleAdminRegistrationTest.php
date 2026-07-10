<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Feature\MoonShine;

use Ewk\LaravelModules\Contracts\ModuleRegistryInterface;
use Ewk\LaravelModules\MoonShine\Pages\ModuleDetailPage;
use Ewk\LaravelModules\Tests\Fixtures\MoonShineModules\Alpha\MoonShine\Pages\AlphaDashboardPage;
use Ewk\LaravelModules\Tests\Fixtures\MoonShineModules\Alpha\MoonShine\Resources\AlphaFirstResource;
use Ewk\LaravelModules\MoonShine\Pages\ModuleFormPage;
use Ewk\LaravelModules\MoonShine\Pages\ModuleIndexPage;
use Ewk\LaravelModules\MoonShine\Resources\ModulesResource;
use Ewk\LaravelModules\Providers\ModuleLoaderServiceProvider;
use Ewk\LaravelModules\Tests\Support\FakeModuleRegistry;
use Ewk\LaravelModules\Tests\Support\ModuleFactory;
use Illuminate\Foundation\Application;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use MoonShine\Contracts\Core\DependencyInjection\CoreContract;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * Covers config-/stack-gated registration of the admin UI on the MoonShine core.
 * The module resource/page bridge runs whenever core is present; the admin
 * resource and its pages are registered only when `modules.moonshine.enabled`
 * is true.
 */
#[Group('feature')]
final class ModuleAdminRegistrationTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    #[Test]
    public function registersResourceAndPagesWhenEnabled(): void
    {
        $core = $this->core();
        // The module bridge registers the fixture module's classes first...
        $core->shouldReceive('resources')->once()->with([AlphaFirstResource::class])->andReturnSelf();
        $core->shouldReceive('pages')->once()->with([AlphaDashboardPage::class])->andReturnSelf();
        // ...and the admin UI registers its own resource and pages.
        $core->shouldReceive('resources')->once()->with([ModulesResource::class])->andReturnSelf();
        $core->shouldReceive('pages')->once()
            ->with([ModuleIndexPage::class, ModuleFormPage::class, ModuleDetailPage::class])
            ->andReturnSelf();

        $this->bootWithCore($core, enabled: true);
    }

    #[Test]
    public function skipsAdminRegistrationButKeepsModuleBridgeWhenDisabled(): void
    {
        $core = $this->core();
        // The module bridge must still run for the enabled module; the strict
        // once()/with() pair also proves the admin resource/pages are NOT
        // registered — any extra resources()/pages() call would fail the mock.
        $core->shouldReceive('resources')->once()->with([AlphaFirstResource::class])->andReturnSelf();
        $core->shouldReceive('pages')->once()->with([AlphaDashboardPage::class])->andReturnSelf();

        $this->bootWithCore($core, enabled: false);
    }

    #[Test]
    public function adminStackUsesLiteralClassNamesForOptionalVendorProbes(): void
    {
        $providerSource = file_get_contents(\dirname(__DIR__, 3) . '/src/Providers/ModuleLoaderServiceProvider.php');

        self::assertIsString($providerSource);

        foreach ([
            'MoonShine\\Crud\\Resources\\CrudResource',
            'MoonShine\\UI\\Fields\\Switcher',
            'MoonShine\\MenuManager\\Attributes\\CanSee',
            'MoonShine\\Laravel\\MoonShineRequest',
        ] as $optionalClass) {
            self::assertStringContainsString("'" . str_replace('\\', '\\\\', $optionalClass) . "'", $providerSource);
            self::assertStringNotContainsString("use {$optionalClass};", $providerSource);
        }
    }

    private function bootWithCore(CoreContract&MockInterface $core, bool $enabled): void
    {
        $app = $this->application();
        $app['config']->set('modules.moonshine.enabled', $enabled);

        $provider = new ModuleLoaderServiceProvider($app);
        $provider->register();

        $app->instance(ModuleRegistryInterface::class, $this->registry());
        $app->singleton(CoreContract::class, static fn(): CoreContract => $core);

        $provider->boot();

        // Resolving the core triggers the deferred registration callbacks.
        $app->make(CoreContract::class);
    }

    private function registry(): FakeModuleRegistry
    {
        $registry = new FakeModuleRegistry();
        $registry->add(ModuleFactory::make(
            name: 'alpha',
            enabled: true,
            path: \dirname(__DIR__, 2) . '/Fixtures/MoonShineModules/Alpha',
            namespace: 'Ewk\\LaravelModules\\Tests\\Fixtures\\MoonShineModules\\Alpha',
        ));

        return $registry;
    }

    private function core(): CoreContract&MockInterface
    {
        /** @var CoreContract&MockInterface */
        return Mockery::mock(CoreContract::class);
    }

    private function application(): Application
    {
        if ($this->app === null) {
            self::fail('Testbench application is not initialized.');
        }

        return $this->app;
    }
}
