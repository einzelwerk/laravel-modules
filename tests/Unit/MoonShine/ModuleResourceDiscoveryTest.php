<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Unit\MoonShine;

use Ewk\LaravelModules\Manifest\VO\Module;
use Ewk\LaravelModules\MoonShine\ModuleResourceDiscovery;
use Ewk\LaravelModules\Tests\Fixtures\MoonShineModules\Alpha\MoonShine\Pages\AlphaDashboardPage;
use Ewk\LaravelModules\Tests\Fixtures\MoonShineModules\Alpha\MoonShine\Resources\AlphaFirstResource;
use Ewk\LaravelModules\Tests\Fixtures\MoonShineModules\Gamma\MoonShine\Resources\GammaResource;
use Ewk\LaravelModules\Tests\Support\ModuleFactory;
use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ModuleResourceDiscovery::class)]
#[Group('moonshine')]
final class ModuleResourceDiscoveryTest extends TestCase
{
    private const string FIXTURE_NAMESPACE = 'Ewk\\LaravelModules\\Tests\\Fixtures\\MoonShineModules';

    #[Test]
    public function findsConcreteResourceAndPageClassesAndFiltersAbstractAndUnrelatedOnes(): void
    {
        $discovered = $this->discovery()->discover($this->fixtureModule('alpha', 'Alpha'));

        // AbstractAlphaResource (abstract) and AlphaArticle (no contract) must
        // not appear in either list.
        self::assertSame([AlphaFirstResource::class], $discovered->resources);
        self::assertSame([AlphaDashboardPage::class], $discovered->pages);
    }

    #[Test]
    public function neverProbesFilesWithNonClassPathSegments(): void
    {
        // Gamma ships Routes/web.php and Config/gamma.php traps that throw on
        // include: a class_exists() probe on their derived FQCNs would include
        // them through Composer's PSR-4 loader and blow up this test.
        $discovered = $this->discovery()->discover($this->fixtureModule('gamma', 'Gamma'));

        self::assertSame([GammaResource::class], $discovered->resources);
        self::assertSame([], $discovered->pages);
    }

    #[Test]
    public function returnsEmptyListsWhenModuleDirectoryIsMissing(): void
    {
        $module = ModuleFactory::make(
            name: 'ghost',
            path: $this->fixturesRoot() . '/DoesNotExist',
            namespace: self::FIXTURE_NAMESPACE . '\\DoesNotExist',
        );

        $discovered = $this->discovery()->discover($module);

        self::assertSame([], $discovered->resources);
        self::assertSame([], $discovered->pages);
    }

    private function discovery(): ModuleResourceDiscovery
    {
        return new ModuleResourceDiscovery(new Filesystem());
    }

    private function fixtureModule(string $name, string $directory): Module
    {
        return ModuleFactory::make(
            name: $name,
            path: $this->fixturesRoot() . '/' . $directory,
            namespace: self::FIXTURE_NAMESPACE . '\\' . $directory,
        );
    }

    private function fixturesRoot(): string
    {
        return \dirname(__DIR__, 2) . '/Fixtures/MoonShineModules';
    }
}
