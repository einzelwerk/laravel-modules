<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Providers;

use Override;
use Ewk\LaravelModules\Console\Commands\Make\MakeCast;
use Ewk\LaravelModules\Console\Commands\Make\MakeChannel;
use Ewk\LaravelModules\Console\Commands\Make\MakeComponent;
use Ewk\LaravelModules\Console\Commands\Make\MakeConsoleCommand;
use Ewk\LaravelModules\Console\Commands\Make\MakeController;
use Ewk\LaravelModules\Console\Commands\Make\MakeEvent;
use Ewk\LaravelModules\Console\Commands\Make\MakeException;
use Ewk\LaravelModules\Console\Commands\Make\MakeFactory;
use Ewk\LaravelModules\Console\Commands\Make\MakeJob;
use Ewk\LaravelModules\Console\Commands\Make\MakeListener;
use Ewk\LaravelModules\Console\Commands\Make\MakeMail;
use Ewk\LaravelModules\Console\Commands\Make\MakeMiddleware;
use Ewk\LaravelModules\Console\Commands\Make\MakeMigration;
use Ewk\LaravelModules\Console\Commands\Make\MakeModel;
use Ewk\LaravelModules\Console\Commands\Make\MakeNotification;
use Ewk\LaravelModules\Console\Commands\Make\MakeObserver;
use Ewk\LaravelModules\Console\Commands\Make\MakePolicy;
use Ewk\LaravelModules\Console\Commands\Make\MakeProvider;
use Ewk\LaravelModules\Console\Commands\Make\MakeRequest;
use Ewk\LaravelModules\Console\Commands\Make\MakeResource;
use Ewk\LaravelModules\Console\Commands\Make\MakeRule;
use Ewk\LaravelModules\Console\Commands\Make\MakeSeeder;
use Ewk\LaravelModules\Console\Commands\Make\MakeTest;
use Illuminate\Console\Application as ConsoleApplication;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Console\Factories\FactoryMakeCommand;
use Illuminate\Database\Console\Migrations\MigrateMakeCommand;
use Illuminate\Database\Console\Seeds\SeederMakeCommand;
use Illuminate\Foundation\Console\CastMakeCommand;
use Illuminate\Foundation\Console\ChannelMakeCommand;
use Illuminate\Foundation\Console\ComponentMakeCommand;
use Illuminate\Foundation\Console\ConsoleMakeCommand;
use Illuminate\Foundation\Console\EventMakeCommand;
use Illuminate\Foundation\Console\ExceptionMakeCommand;
use Illuminate\Foundation\Console\JobMakeCommand;
use Illuminate\Foundation\Console\ListenerMakeCommand;
use Illuminate\Foundation\Console\MailMakeCommand;
use Illuminate\Foundation\Console\ModelMakeCommand;
use Illuminate\Foundation\Console\NotificationMakeCommand;
use Illuminate\Foundation\Console\ObserverMakeCommand;
use Illuminate\Foundation\Console\PolicyMakeCommand;
use Illuminate\Foundation\Console\ProviderMakeCommand;
use Illuminate\Foundation\Console\RequestMakeCommand;
use Illuminate\Foundation\Console\ResourceMakeCommand;
use Illuminate\Foundation\Console\RuleMakeCommand;
use Illuminate\Foundation\Console\TestMakeCommand;
use Illuminate\Routing\Console\ControllerMakeCommand;
use Illuminate\Routing\Console\MiddlewareMakeCommand;
use Illuminate\Support\Composer;
use Illuminate\Support\ServiceProvider;

/**
 * Shadows the native `make:*` generators with their module-aware subclasses so the
 * familiar command names gain a transparent `--module` option without changing
 * their signature or behaviour in host mode.
 *
 * Laravel's (deferred) `ArtisanServiceProvider` binds every generator as a
 * `singleton(<ParentFqcn>::class, …)` and resolves commands from that FQCN. We
 * rebind each parent FQCN to our subclass; re-applying the rebind on
 * `Console\Application::starting` (the concrete console application class, not the
 * `Artisan` facade) guarantees we win regardless of when the deferred provider
 * loads. `make:migration` keeps its special `MigrationCreator`/`Composer`
 * constructor wiring.
 */
final class ModuleGeneratorCommandsServiceProvider extends ServiceProvider
{
    /**
     * Native generator FQCN => module-aware subclass.
     *
     * @var array<class-string, class-string>
     */
    private const array GENERATORS = [
        ModelMakeCommand::class => MakeModel::class,
        ControllerMakeCommand::class => MakeController::class,
        RequestMakeCommand::class => MakeRequest::class,
        ResourceMakeCommand::class => MakeResource::class,
        EventMakeCommand::class => MakeEvent::class,
        ListenerMakeCommand::class => MakeListener::class,
        JobMakeCommand::class => MakeJob::class,
        MailMakeCommand::class => MakeMail::class,
        NotificationMakeCommand::class => MakeNotification::class,
        ObserverMakeCommand::class => MakeObserver::class,
        MiddlewareMakeCommand::class => MakeMiddleware::class,
        ConsoleMakeCommand::class => MakeConsoleCommand::class,
        RuleMakeCommand::class => MakeRule::class,
        CastMakeCommand::class => MakeCast::class,
        ChannelMakeCommand::class => MakeChannel::class,
        ProviderMakeCommand::class => MakeProvider::class,
        ExceptionMakeCommand::class => MakeException::class,
        PolicyMakeCommand::class => MakePolicy::class,
        ComponentMakeCommand::class => MakeComponent::class,
        FactoryMakeCommand::class => MakeFactory::class,
        SeederMakeCommand::class => MakeSeeder::class,
        TestMakeCommand::class => MakeTest::class,
    ];

    #[Override]
    public function register(): void
    {
        $this->shadowGenerators();
    }

    public function boot(): void
    {
        ConsoleApplication::starting(function (): void {
            $this->shadowGenerators();
        });
    }

    private function shadowGenerators(): void
    {
        foreach (self::GENERATORS as $native => $moduleAware) {
            $this->app->singleton($native, $moduleAware);
        }

        $this->app->singleton(MigrateMakeCommand::class, static fn(Application $app): MakeMigration => new MakeMigration($app->make('migration.creator'), $app->make(Composer::class)));
    }
}
