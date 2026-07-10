<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Feature\MoonShine;

use Ewk\LaravelModules\Contracts\ModuleRegistryInterface;
use Ewk\LaravelModules\Manifest\VO\FeatureSchema;
use Ewk\LaravelModules\MoonShine\Resources\ModulesResource;
use Ewk\LaravelModules\Providers\ModuleLoaderServiceProvider;
use Ewk\LaravelModules\Tests\Support\FakeModuleRegistry;
use Ewk\LaravelModules\Tests\Support\ModuleFactory;
use MoonShine\Laravel\Providers\MoonShineServiceProvider;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * HTTP smoke coverage for the package-level MoonShine admin pages.
 */
#[Group('feature')]
final class ModuleAdminPagesHttpTest extends TestCase
{
    /**
     * @param \Illuminate\Foundation\Application $app
     *
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [MoonShineServiceProvider::class, ModuleLoaderServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=');
        $app['config']->set('moonshine.auth.enabled', false);
        $app['config']->set('moonshine.auth.middleware', []);
        $app['config']->set('moonshine.use_migrations', false);
        $app['config']->set('moonshine.use_notifications', false);
        $app['config']->set('moonshine.use_database_notifications', false);
        $app['config']->set('modules.moonshine.enabled', true);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $registry = new FakeModuleRegistry();
        $registry->add(ModuleFactory::make(
            name: 'blog',
            features: FeatureSchema::fromArray([
                'comments' => ['type' => 'bool', 'default' => true],
            ], '/tmp/module.json'),
        ));

        $this->app->instance(ModuleRegistryInterface::class, $registry);
    }

    #[Test]
    public function indexPageOpens(): void
    {
        $this->get($this->resource()->getIndexPageUrl())->assertOk();
    }

    #[Test]
    public function settingsPageOpensForAConfiguredModule(): void
    {
        $this->get($this->resource()->getFormPageUrl('blog'))->assertOk();
    }

    #[Test]
    public function detailPageOpens(): void
    {
        $this->get($this->resource()->getDetailPageUrl('blog'))->assertOk();
    }

    private function resource(): ModulesResource
    {
        return $this->app->make(ModulesResource::class);
    }
}
