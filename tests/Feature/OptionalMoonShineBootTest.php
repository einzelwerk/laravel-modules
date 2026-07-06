<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Feature;

use Ewk\LaravelModules\Contracts\ModuleRegistryInterface;
use Ewk\LaravelModules\Manifest\VO\Module;
use Ewk\LaravelModules\Providers\ModuleLoaderServiceProvider;
use Ewk\LaravelModules\Tests\Fixtures\MoonShineModules\Alpha\MoonShine\Pages\AlphaDashboardPage;
use Ewk\LaravelModules\Tests\Fixtures\MoonShineModules\Alpha\MoonShine\Resources\AlphaFirstResource;
use Ewk\LaravelModules\Tests\Support\ModuleFactory;
use Illuminate\Foundation\Application;
use Mockery;
use Mockery\Expectation;
use Mockery\MockInterface;
use MoonShine\Contracts\Core\DependencyInjection\CoreContract;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

#[Group('feature')]
final class OptionalMoonShineBootTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    #[Test]
    public function providerBootsWithoutBoundMoonshineCore(): void
    {
        $provider = $this->provider();
        $provider->register();
        $this->application()->instance(ModuleRegistryInterface::class, new MoonShineFakeRegistry());

        $provider->boot();

        $this->expectNotToPerformAssertions();
    }

    #[Test]
    public function moonshineRegistersModuleClassesWhenCoreResolvesAfterProviderBoot(): void
    {
        /** @var CoreContract&MockInterface $core */
        $core = Mockery::mock(CoreContract::class);
        /** @var Expectation $expectation */
        $expectation = $core->shouldReceive('resources');
        $expectation->once()
            ->with([AlphaFirstResource::class])
            ->andReturn($core);
        /** @var Expectation $pagesExpectation */
        $pagesExpectation = $core->shouldReceive('pages');
        $pagesExpectation->once()
            ->with([AlphaDashboardPage::class])
            ->andReturn($core);
        // The admin-resource registration branch also runs (full MoonShine stack
        // is installed in the test env); it is not the focus here, so allow it.
        $core->shouldReceive('resources')->andReturnSelf();
        $core->shouldReceive('pages')->andReturnSelf();

        $app = $this->application();
        $provider = $this->provider();
        $provider->register();

        $app->instance(ModuleRegistryInterface::class, new MoonShineFakeRegistry([
            $this->alphaFixtureModule(),
            ModuleFactory::make(name: 'disabled', enabled: false),
        ]));

        $app->singleton(CoreContract::class, static fn() => $core);
        $provider->boot();

        $app->make(CoreContract::class);
    }

    #[Test]
    public function moonshineRegistersModuleClassesWhenCoreWasResolvedBeforeProviderBoot(): void
    {
        /** @var CoreContract&MockInterface $core */
        $core = Mockery::mock(CoreContract::class);
        /** @var Expectation $expectation */
        $expectation = $core->shouldReceive('resources');
        $expectation->once()
            ->with([AlphaFirstResource::class])
            ->andReturn($core);
        /** @var Expectation $pagesExpectation */
        $pagesExpectation = $core->shouldReceive('pages');
        $pagesExpectation->once()
            ->with([AlphaDashboardPage::class])
            ->andReturn($core);
        // The admin-resource registration branch also runs (full MoonShine stack
        // is installed in the test env); it is not the focus here, so allow it.
        $core->shouldReceive('resources')->andReturnSelf();
        $core->shouldReceive('pages')->andReturnSelf();

        $app = $this->application();
        $provider = $this->provider();
        $provider->register();

        $app->instance(ModuleRegistryInterface::class, new MoonShineFakeRegistry([
            $this->alphaFixtureModule(),
            ModuleFactory::make(name: 'disabled', enabled: false),
        ]));

        $app->singleton(CoreContract::class, static fn() => $core);
        $app->make(CoreContract::class);

        $provider->boot();
    }

    #[Test]
    public function moonshineLoaderIsNotInTaggedPipeline(): void
    {
        $provider = $this->provider();
        $provider->register();
        $this->application()->instance(ModuleRegistryInterface::class, new MoonShineFakeRegistry());
        $provider->boot();

        $loaderClasses = array_map(
            static fn(object $loader): string => $loader::class,
            iterator_to_array($this->application()->tagged(ModuleLoaderServiceProvider::LOADER_TAG)),
        );

        self::assertNotContains('Ewk\\LaravelModules\\Loaders\\MoonShineLoader', $loaderClasses);
    }

    private function provider(): ModuleLoaderServiceProvider
    {
        return new ModuleLoaderServiceProvider($this->application());
    }

    private function alphaFixtureModule(): Module
    {
        return ModuleFactory::make(
            name: 'alpha',
            path: __DIR__ . '/../Fixtures/MoonShineModules/Alpha',
            namespace: 'Ewk\\LaravelModules\\Tests\\Fixtures\\MoonShineModules\\Alpha',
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

final readonly class MoonShineFakeRegistry implements ModuleRegistryInterface
{
    /**
     * @param array<int, Module> $modules
     */
    public function __construct(
        private array $modules = [],
    ) {}

    public function all(): array
    {
        return $this->modules;
    }

    public function find(string $name): Module
    {
        throw new RuntimeException("Module [{$name}] was not registered in fake registry.");
    }

    public function has(string $name): bool
    {
        return false;
    }

    public function reset(): void {}

}
