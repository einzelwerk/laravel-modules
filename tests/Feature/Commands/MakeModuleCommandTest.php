<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Feature\Commands;

use Ewk\LaravelModules\Application\Enums\ScaffoldComponent;
use Ewk\LaravelModules\Application\Support\ModuleDirectoryPaths;
use Ewk\LaravelModules\Application\Support\ModuleSkeletonBuilder;
use Ewk\LaravelModules\Console\Commands\Modules\MakeModuleCommand;
use Ewk\LaravelModules\Contracts\ManifestValidatorInterface;
use Ewk\LaravelModules\Contracts\NamespaceResolverInterface;
use Ewk\LaravelModules\Manifest\ManifestSettingsValidator;
use Ewk\LaravelModules\Manifest\ManifestValidator;
use Ewk\LaravelModules\Support\AtomicFileWriter;
use Ewk\LaravelModules\Support\LocalFilesystem;
use Ewk\LaravelModules\Tests\Support\CreatesLifecycleEnvironment;
use Ewk\LaravelModules\Tests\Support\RegistersLifecycleCommands;
use Illuminate\Filesystem\Filesystem;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

#[Group('feature')]
final class MakeModuleCommandTest extends TestCase
{
    use CreatesLifecycleEnvironment;
    use RegistersLifecycleCommands;

    private string $tempDir;

    private string $stateRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = sys_get_temp_dir() . '/make_module_cmd_' . bin2hex(random_bytes(6));
        $this->stateRoot = $this->tempDir . '/storage/app/private/modules';
        mkdir($this->tempDir . '/app/Modules', 0755, true);
        mkdir($this->tempDir . '/bootstrap/cache', 0755, true);

        $this->registerMakeCommand();
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->tempDir);
        parent::tearDown();
    }

    #[Test]
    public function scaffoldsModuleSuccessfully(): void
    {
        $this->artisanCommand('make:module --no-interaction blog')
            ->assertSuccessful()
            ->expectsOutputToContain('scaffolded');

        $this->assertDirectoryExists($this->tempDir . '/app/Modules/Blog');
        $this->assertFileExists($this->tempDir . '/app/Modules/Blog/module.json');
    }

    #[Test]
    public function scaffoldsDisabledModule(): void
    {
        $this->artisanCommand('make:module --no-interaction blog --disabled')
            ->assertSuccessful();

        $stateFile = $this->stateRoot . '/blog/state.json';
        $this->assertFileExists($stateFile);
        $state = json_decode(
            file_get_contents($stateFile),
            true,
        );
        $this->assertFalse($state['enabled']);
    }

    #[Test]
    public function failsOnInvalidName(): void
    {
        $this->artisanCommand('make:module --no-interaction "Invalid Name!"')
            ->assertFailed()
            ->expectsOutputToContain('invalid module name');
    }

    #[Test]
    public function failsWhenModuleAlreadyExists(): void
    {
        $this->artisanCommand('make:module --no-interaction blog')->assertSuccessful();

        $this->registerMakeCommand();

        $this->artisanCommand('make:module --no-interaction blog')
            ->assertFailed()
            ->expectsOutputToContain('already exists');
    }

    #[Test]
    public function scaffoldsModuleWithDefaultKindInference(): void
    {
        $this->artisanCommand('make:module --no-interaction blog')
            ->assertSuccessful();

        $manifest = json_decode(
            file_get_contents($this->tempDir . '/app/Modules/Blog/module.json'),
            true,
        );

        $this->assertSame(1, $manifest['schema_version']);
        $this->assertSame('module', $manifest['meta']['kind']);
    }

    #[Test]
    public function scaffoldsModuleWithExplicitKind(): void
    {
        $this->artisanCommand('make:module --no-interaction blog --kind=integration')
            ->assertSuccessful();

        $manifest = json_decode(
            file_get_contents($this->tempDir . '/app/Modules/Blog/module.json'),
            true,
        );

        $this->assertSame('integration', $manifest['meta']['kind']);
    }

    #[Test]
    public function failsOnInvalidKind(): void
    {
        $this->artisanCommand('make:module --no-interaction blog --kind=invalid')
            ->assertFailed()
            ->expectsOutputToContain('allowed values: module, subsystem, integration');
    }

    #[Test]
    public function scaffoldsModuleWithValidGroup(): void
    {
        $this->artisanCommand('make:module --no-interaction blog --group=blog-tools')
            ->assertSuccessful();

        $manifest = json_decode(
            file_get_contents($this->tempDir . '/app/Modules/Blog/module.json'),
            true,
        );

        $this->assertSame('blog-tools', $manifest['meta']['group']);
    }

    #[Test]
    public function failsOnEmptyGroup(): void
    {
        $this->artisanCommand('make:module --no-interaction blog --group=')
            ->assertFailed()
            ->expectsOutputToContain('kebab-case');

        $this->assertDirectoryDoesNotExist($this->tempDir . '/app/Modules/Blog');
    }

    #[Test]
    public function failsOnInvalidGroup(): void
    {
        $this->artisanCommand('make:module --no-interaction blog --group="Bad Group"')
            ->assertFailed()
            ->expectsOutputToContain('kebab-case');

        $this->assertDirectoryDoesNotExist($this->tempDir . '/app/Modules/Blog');
    }

    #[Test]
    public function forceOverwritesExisting(): void
    {
        $this->artisanCommand('make:module --no-interaction blog')->assertSuccessful();

        $this->registerMakeCommand();

        $this->artisanCommand('make:module --no-interaction blog --overwrite')
            ->assertSuccessful();
    }

    #[Test]
    public function withOptionScaffoldsOnlySelectedComponents(): void
    {
        $this->artisanCommand('make:module --no-interaction blog --with=routes,views,domain')
            ->assertSuccessful();

        $base = $this->tempDir . '/app/Modules/Blog';
        $this->assertDirectoryExists($base . '/Providers');
        $this->assertDirectoryExists($base . '/Routes');
        $this->assertDirectoryExists($base . '/Resources/views');
        $this->assertDirectoryExists($base . '/Domain/Models');

        $this->assertDirectoryDoesNotExist($base . '/Config');
        $this->assertDirectoryDoesNotExist($base . '/Console/Commands');
        $this->assertDirectoryDoesNotExist($base . '/Database/Factories');
    }

    #[Test]
    public function withOptionFailsFastOnUnknownComponent(): void
    {
        $this->artisanCommand('make:module --no-interaction blog --with=routes,bogus')
            ->assertFailed()
            ->expectsOutputToContain('Unknown module component [bogus]');

        $this->assertDirectoryDoesNotExist($this->tempDir . '/app/Modules/Blog');
    }

    #[Test]
    public function withOptionFailsFastOnDuplicateComponent(): void
    {
        $this->artisanCommand('make:module --no-interaction blog --with=routes,routes')
            ->assertFailed()
            ->expectsOutputToContain('Duplicate module component [routes]');

        $this->assertDirectoryDoesNotExist($this->tempDir . '/app/Modules/Blog');
    }

    #[Test]
    public function emptyWithScaffoldsMandatoryOnly(): void
    {
        $this->artisanCommand('make:module --no-interaction blog --with=')
            ->assertSuccessful();

        $base = $this->tempDir . '/app/Modules/Blog';
        $this->assertDirectoryExists($base . '/Providers');
        $this->assertFileExists($base . '/module.json');

        $this->assertDirectoryDoesNotExist($base . '/Config');
        $this->assertDirectoryDoesNotExist($base . '/Routes');
        $this->assertDirectoryDoesNotExist($base . '/Domain/Models');
    }

    #[Test]
    public function interactiveMultiselectScaffoldsSelectedComponents(): void
    {
        $choices = [];

        foreach (ScaffoldComponent::cases() as $case) {
            $choices[$case->value] = $case->label();
        }

        $this->artisanCommand('make:module blog')
            ->expectsChoice('Which components should the module include?', ['routes', 'application'], $choices)
            ->assertSuccessful();

        $base = $this->tempDir . '/app/Modules/Blog';
        $this->assertDirectoryExists($base . '/Routes');
        $this->assertDirectoryExists($base . '/Application/UseCases');
        $this->assertDirectoryDoesNotExist($base . '/Config');
    }

    #[Test]
    public function interactiveEmptySelectionScaffoldsMandatoryOnly(): void
    {
        $choices = [];

        foreach (ScaffoldComponent::cases() as $case) {
            $choices[$case->value] = $case->label();
        }

        // Deselecting everything in the multiselect is a valid choice: it yields
        // an empty (not null) selection, so only the mandatory root + Providers
        // skeleton is created — no optional directories.
        $this->artisanCommand('make:module blog')
            ->expectsChoice('Which components should the module include?', [], $choices)
            ->assertSuccessful();

        $base = $this->tempDir . '/app/Modules/Blog';
        $this->assertDirectoryExists($base . '/Providers');
        $this->assertFileExists($base . '/module.json');

        $this->assertDirectoryDoesNotExist($base . '/Config');
        $this->assertDirectoryDoesNotExist($base . '/Routes');
        $this->assertDirectoryDoesNotExist($base . '/Domain/Models');
    }

    private function registerMakeCommand(): void
    {
        $services = $this->registerCoreLifecycleServices();
        $this->app->instance(ManifestValidatorInterface::class, new ManifestValidator(new ManifestSettingsValidator()));
        $this->app->instance(NamespaceResolverInterface::class, $this->lifecycleNamespaceResolver());
        $this->app->instance(ModuleDirectoryPaths::class, $this->lifecycleDirectoryPaths($services['config']));
        $this->app->instance(ModuleSkeletonBuilder::class, new ModuleSkeletonBuilder(
            new LocalFilesystem(new Filesystem()),
            new AtomicFileWriter(),
            \dirname(__DIR__, 3) . '/stubs',
        ));
        $this->registerArtisanCommand(MakeModuleCommand::class);
    }
}
