<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Feature\MoonShine;

use Ewk\LaravelModules\Contracts\ModuleRegistryInterface;
use Ewk\LaravelModules\MoonShine\Pages\ModuleDetailPage;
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
 * The per-module autoload bridge runs whenever core is present; the admin resource
 * and its pages are registered only when `modules.moonshine.enabled` is true.
 */
#[Group('feature')]
final class ModuleAdminRegistrationTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    #[Test]
    public function registersResourceAndPagesWhenEnabled(): void
    {
        $core = $this->core();
        $core->shouldReceive('autoload')->andReturnSelf();
        $core->shouldReceive('resources')->once()->with([ModulesResource::class])->andReturnSelf();
        $core->shouldReceive('pages')->once()
            ->with([ModuleIndexPage::class, ModuleFormPage::class, ModuleDetailPage::class])
            ->andReturnSelf();

        $this->bootWithCore($core, enabled: true);
    }

    #[Test]
    public function skipsResourceRegistrationButKeepsAutoloadWhenDisabled(): void
    {
        $core = $this->core();
        // The per-module autoload bridge must still run for the enabled module...
        $core->shouldReceive('autoload')->once()->with('App\\Modules\\Blog')->andReturnSelf();
        // ...but the admin resource/pages must not be registered.
        $core->shouldNotReceive('resources');
        $core->shouldNotReceive('pages');

        $this->bootWithCore($core, enabled: false);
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
        $registry->add(ModuleFactory::make(name: 'blog', namespace: 'App\\Modules\\Blog', enabled: true));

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
