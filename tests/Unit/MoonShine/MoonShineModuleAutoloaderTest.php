<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Unit\MoonShine;

use Ewk\LaravelModules\Contracts\ModuleRegistryInterface;
use Ewk\LaravelModules\Manifest\VO\Module;
use Ewk\LaravelModules\MoonShine\ModuleResourceDiscovery;
use Ewk\LaravelModules\MoonShine\MoonShineModuleAutoloader;
use Ewk\LaravelModules\Tests\Fixtures\MoonShineModules\Alpha\MoonShine\Pages\AlphaDashboardPage;
use Ewk\LaravelModules\Tests\Fixtures\MoonShineModules\Alpha\MoonShine\Resources\AlphaFirstResource;
use Ewk\LaravelModules\Tests\Fixtures\MoonShineModules\Beta\MoonShine\Pages\BetaDashboardPage;
use Ewk\LaravelModules\Tests\Fixtures\MoonShineModules\Beta\MoonShine\Resources\BetaFirstResource;
use Ewk\LaravelModules\Tests\Support\ModuleFactory;
use Illuminate\Filesystem\Filesystem;
use Mockery;
use Mockery\Expectation;
use Mockery\MockInterface;
use MoonShine\Contracts\Core\DependencyInjection\CoreContract;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(MoonShineModuleAutoloader::class)]
#[Group('moonshine')]
final class MoonShineModuleAutoloaderTest extends TestCase
{
    private const string FIXTURE_NAMESPACE = 'Ewk\\LaravelModules\\Tests\\Fixtures\\MoonShineModules';

    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    #[Test]
    public function registersClassesOfAllEnabledModulesWithOneExplicitCall(): void
    {
        /** @var CoreContract&MockInterface $core */
        $core = Mockery::mock(CoreContract::class);
        /** @var Expectation $resources */
        $resources = $core->shouldReceive('resources');
        $resources->once()
            ->with([AlphaFirstResource::class, BetaFirstResource::class])
            ->andReturn($core);
        /** @var Expectation $pages */
        $pages = $core->shouldReceive('pages');
        $pages->once()
            ->with([AlphaDashboardPage::class, BetaDashboardPage::class])
            ->andReturn($core);

        $this->autoloader([
            $this->fixtureModule('alpha', 'Alpha'),
            $this->fixtureModule('beta', 'Beta'),
        ])->autoload($core);
    }

    #[Test]
    public function skipsDisabledModules(): void
    {
        /** @var CoreContract&MockInterface $core */
        $core = Mockery::mock(CoreContract::class);
        /** @var Expectation $resources */
        $resources = $core->shouldReceive('resources');
        $resources->once()
            ->with([BetaFirstResource::class])
            ->andReturn($core);
        /** @var Expectation $pages */
        $pages = $core->shouldReceive('pages');
        $pages->once()
            ->with([BetaDashboardPage::class])
            ->andReturn($core);

        $this->autoloader([
            $this->fixtureModule('alpha', 'Alpha', enabled: false),
            $this->fixtureModule('beta', 'Beta'),
        ])->autoload($core);
    }

    #[Test]
    public function registersNothingWhenNoEnabledModuleShipsMoonShineClasses(): void
    {
        /** @var CoreContract&MockInterface $core */
        $core = Mockery::mock(CoreContract::class);
        $core->shouldNotReceive('resources');
        $core->shouldNotReceive('pages');

        $ghost = ModuleFactory::make(
            name: 'ghost',
            path: $this->fixturesRoot() . '/DoesNotExist',
            namespace: self::FIXTURE_NAMESPACE . '\\DoesNotExist',
        );

        $this->autoloader([$ghost])->autoload($core);
    }

    /**
     * @param array<int, Module> $modules
     */
    private function autoloader(array $modules): MoonShineModuleAutoloader
    {
        /** @var ModuleRegistryInterface&MockInterface $registry */
        $registry = Mockery::mock(ModuleRegistryInterface::class);
        /** @var Expectation $all */
        $all = $registry->shouldReceive('all');
        $all->once()->andReturn($modules);

        return new MoonShineModuleAutoloader($registry, new ModuleResourceDiscovery(new Filesystem()));
    }

    private function fixtureModule(string $name, string $directory, bool $enabled = true): Module
    {
        return ModuleFactory::make(
            name: $name,
            enabled: $enabled,
            path: $this->fixturesRoot() . '/' . $directory,
            namespace: self::FIXTURE_NAMESPACE . '\\' . $directory,
        );
    }

    private function fixturesRoot(): string
    {
        return \dirname(__DIR__, 2) . '/Fixtures/MoonShineModules';
    }
}
