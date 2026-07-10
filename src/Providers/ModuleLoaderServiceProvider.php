<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Providers;

use Override;
use Ewk\LaravelModules\Application\Support\LifecycleRegistryInvalidator;
use Ewk\LaravelModules\Application\Support\ModuleDependencyGuard;
use Ewk\LaravelModules\Application\Support\ModuleDirectoryOperations;
use Ewk\LaravelModules\Application\Support\ModuleDirectoryPaths;
use Ewk\LaravelModules\Application\Support\ModuleMutationLock;
use Ewk\LaravelModules\Application\Support\ModuleSkeletonBuilder;
use Ewk\LaravelModules\Application\Support\ModuleSourcePreparer;
use Ewk\LaravelModules\Application\UseCases\InstallAgentSkillsUseCase;
use Ewk\LaravelModules\Console\Commands\Make\MakeAction;
use Ewk\LaravelModules\Console\Commands\Make\MakeDto;
use Ewk\LaravelModules\Console\Commands\Make\MakeQuery;
use Ewk\LaravelModules\Console\Commands\Make\MakeUseCase;
use Ewk\LaravelModules\Console\Commands\Make\MakeVo;
use Ewk\LaravelModules\Console\Commands\Modules\MakeModuleCommand;
use Ewk\LaravelModules\Console\Commands\Modules\ModulesAiInstallCommand;
use Ewk\LaravelModules\Console\Commands\Modules\ModulesDisableCommand;
use Ewk\LaravelModules\Console\Commands\Modules\ModulesEnableCommand;
use Ewk\LaravelModules\Console\Commands\Modules\ModulesInstallCommand;
use Ewk\LaravelModules\Console\Commands\Modules\ModulesListCommand;
use Ewk\LaravelModules\Console\Commands\Modules\ModulesOptimizeClearCommand;
use Ewk\LaravelModules\Console\Commands\Modules\ModulesOptimizeCommand;
use Ewk\LaravelModules\Console\Commands\Modules\ModulesRemoveCommand;
use Ewk\LaravelModules\Console\Commands\Modules\ModulesUpdateCommand;
use Ewk\LaravelModules\Contracts\FeatureRepositoryInterface;
use Ewk\LaravelModules\Contracts\LoaderInterface;
use Ewk\LaravelModules\Contracts\ManifestValidatorInterface;
use Ewk\LaravelModules\Contracts\ModuleDiagnosticsInterface;
use Ewk\LaravelModules\Contracts\ModuleManifestRepositoryInterface;
use Ewk\LaravelModules\Contracts\ModuleRegistryCacheInterface;
use Ewk\LaravelModules\Contracts\ModuleRegistryInterface;
use Ewk\LaravelModules\Contracts\ModuleStateRepositoryInterface;
use Ewk\LaravelModules\Contracts\NamespaceResolverInterface;
use Ewk\LaravelModules\Exceptions\InvalidConfigurationException;
use Ewk\LaravelModules\Loaders\BladeComponentLoader;
use Ewk\LaravelModules\Loaders\BroadcastLoader;
use Ewk\LaravelModules\Loaders\CommandLoader;
use Ewk\LaravelModules\Loaders\ConfigLoader;
use Ewk\LaravelModules\Loaders\ConsoleRouteLoader;
use Ewk\LaravelModules\Loaders\EventLoader;
use Ewk\LaravelModules\Loaders\FactoryLoader;
use Ewk\LaravelModules\Loaders\LangLoader;
use Ewk\LaravelModules\Loaders\MiddlewareLoader;
use Ewk\LaravelModules\Loaders\MigrationLoader;
use Ewk\LaravelModules\Loaders\ObserverLoader;
use Ewk\LaravelModules\Loaders\Pipeline\ModuleLoaderPipeline;
use Ewk\LaravelModules\Loaders\PolicyLoader;
use Ewk\LaravelModules\Loaders\RouteLoader;
use Ewk\LaravelModules\Loaders\ServiceProviderLoader;
use Ewk\LaravelModules\Loaders\ViewLoader;
use Ewk\LaravelModules\Manifest\FeatureRepository;
use Ewk\LaravelModules\Manifest\ManifestDocumentReader;
use Ewk\LaravelModules\Manifest\ManifestSettingsValidator;
use Ewk\LaravelModules\Manifest\ManifestValidator;
use Ewk\LaravelModules\Manifest\ModuleManifestRepository;
use Ewk\LaravelModules\Manifest\ModuleRegistry;
use Ewk\LaravelModules\Manifest\ModuleStateRepository;
use Ewk\LaravelModules\MoonShine\ModuleResourceDiscovery;
use Ewk\LaravelModules\MoonShine\MoonShineModuleAutoloader;
use Ewk\LaravelModules\MoonShine\Pages\ModuleDetailPage;
use Ewk\LaravelModules\MoonShine\Pages\ModuleFormPage;
use Ewk\LaravelModules\MoonShine\Pages\ModuleIndexPage;
use Ewk\LaravelModules\MoonShine\Resources\ModulesResource;
use Ewk\LaravelModules\Registry\ModuleDirectoryScanner;
use Ewk\LaravelModules\Registry\ModuleRegistryCache;
use Ewk\LaravelModules\Registry\ModuleRegistrySnapshotBuilder;
use Ewk\LaravelModules\Support\ApplicationNamespaceResolver;
use Ewk\LaravelModules\Support\ArchiveExtractionLimits;
use Ewk\LaravelModules\Support\AtomicFileWriter;
use Ewk\LaravelModules\Support\FileLock;
use Ewk\LaravelModules\Support\AtomicJsonWriter;
use Ewk\LaravelModules\Support\ContainerLifecycleHooks;
use Ewk\LaravelModules\Support\LocalFilesystem;
use Ewk\LaravelModules\Support\Logging\ModuleLogger;
use Ewk\LaravelModules\Support\Logging\NullModuleDiagnostics;
use Ewk\LaravelModules\Support\ModuleLayout;
use Ewk\LaravelModules\Support\ModuleConfigKeys;
use Ewk\LaravelModules\Support\ModulePathsConfig;
use Ewk\LaravelModules\Support\ModuleStatePaths;
use Ewk\LaravelModules\Support\StringKeyedObject;
use Ewk\LaravelModules\Support\TopologicalSorter;
use Ewk\LaravelModules\Support\ZipExtractor;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\ServiceProvider;
use MoonShine\Contracts\Core\DependencyInjection\CoreContract;

final class ModuleLoaderServiceProvider extends ServiceProvider
{
    public const string LOADER_TAG = 'laravel-modules.loaders';

    /**
     * @var array<int, class-string<LoaderInterface>>
     */
    private const array DEFAULT_LOADERS = [
        ConfigLoader::class,
        ServiceProviderLoader::class,
        MigrationLoader::class,
        FactoryLoader::class,
        LangLoader::class,
        ViewLoader::class,
        BladeComponentLoader::class,
        EventLoader::class,
        ObserverLoader::class,
        PolicyLoader::class,
        CommandLoader::class,
        MiddlewareLoader::class,
        RouteLoader::class,
        ConsoleRouteLoader::class,
        BroadcastLoader::class,
    ];

    /**
     * The package's architectural generators. One source for both the singleton
     * factory bindings (they need the injected stub path) and the `commands()`
     * registration, so a new generator is declared in exactly one place.
     *
     * @var array<int, class-string>
     */
    private const array ARCHITECTURAL_GENERATORS = [
        MakeUseCase::class,
        MakeAction::class,
        MakeQuery::class,
        MakeDto::class,
        MakeVo::class,
    ];

    private const string MOONSHINE_CORE_CONTRACT = CoreContract::class;

    /**
     * Vendor classes that only ship with the full MoonShine admin stack
     * (`moonshine/moonshine`). The admin resource is registered only when all of
     * them exist, so a host with `moonshine/core`+`contracts` but no CRUD/UI does
     * not hit a fatal autoload error.
     *
     * @var array<int, class-string>
     */
    private const array MOONSHINE_ADMIN_STACK = [
        'MoonShine\\Crud\\Resources\\CrudResource',
        'MoonShine\\UI\\Fields\\Switcher',
        'MoonShine\\MenuManager\\Attributes\\CanSee',
        'MoonShine\\Laravel\\MoonShineRequest',
    ];

    #[Override]
    public function register(): void
    {
        $this->mergeConfigFrom($this->packageConfigPath(), 'modules');

        $this->registerPathsConfig();
        $this->registerDiagnosticsBindings();
        $this->registerManifestBindings();
        $this->registerStateBindings();
        $this->registerRegistryBindings();
        $this->registerFeatureBindings();
        $this->registerLifecycleBindings();
        $this->registerDefaultLoaders();
        $this->registerMoonShineBindings();
    }

    public function boot(): void
    {
        // Force the eager resolve of the shared paths config so a broken
        // `modules.paths.*` fails fast on worker boot, not deep inside a request
        // when the first path service is built.
        $this->app->make(ModulePathsConfig::class);

        $this->loadTranslationsFrom($this->packageLangPath(), 'module-loader');

        $this->publishes([
            $this->packageConfigPath() => config_path('modules.php'),
        ], 'modules-config');

        $this->publishes([
            $this->packageStubsPath() => base_path('stubs/modules'),
        ], 'modules-stubs');

        $this->publishes([
            $this->packageLangPath() => $this->app->langPath('vendor/module-loader'),
        ], 'module-loader-translations');

        if ($this->app->runningInConsole()) {
            $this->commands([
                ModulesOptimizeCommand::class,
                ModulesOptimizeClearCommand::class,
                ModulesEnableCommand::class,
                ModulesDisableCommand::class,
                ModulesListCommand::class,
                MakeModuleCommand::class,
                ModulesInstallCommand::class,
                ModulesUpdateCommand::class,
                ModulesRemoveCommand::class,
                ModulesAiInstallCommand::class,
            ]);

            $this->app->register(ModuleGeneratorCommandsServiceProvider::class);
            $this->registerArchitecturalGenerators();

            $this->optimizes(
                optimize: 'modules:optimize',
                clear: 'modules:optimize-clear',
            );
        }

        $this->bootMoonShineIntegration();
        $this->pipeline()->boot();
    }

    private function registerDiagnosticsBindings(): void
    {
        $this->app->singleton(
            ModuleDiagnosticsInterface::class,
            fn(): ModuleDiagnosticsInterface => $this->makeDiagnostics(),
        );
    }

    /**
     * Compose the diagnostics sink at the composition root: when logging is on,
     * a ModuleLogger over the host-configured channel; otherwise the null
     * object. Config is read through the typed Repository contract (the project
     * idiom) and passed to the logger as primitives, so ModuleLogger stays
     * decoupled from the framework config.
     */
    private function makeDiagnostics(): ModuleDiagnosticsInterface
    {
        $config = $this->app->make(Repository::class);

        if ($config->get('modules.logging.enabled', false) !== true) {
            return new NullModuleDiagnostics();
        }

        $channel = $config->get('modules.logging.channel');
        $level = $config->get('modules.logging.level', 'debug');

        return new ModuleLogger(
            logger: $this->app->make('log')->channel(\is_string($channel) ? $channel : null),
            level: \is_string($level) ? $level : 'debug',
            events: $this->normalizeEventToggles($config->get('modules.logging.events', [])),
        );
    }

    /**
     * @return array<string, bool>
     */
    private function normalizeEventToggles(mixed $events): array
    {
        if (! \is_array($events)) {
            return [];
        }

        $normalized = [];

        foreach ($events as $category => $enabled) {
            if (\is_string($category)) {
                $normalized[$category] = $enabled === true;
            }
        }

        return $normalized;
    }

    /**
     * Bind `modules.paths.*` as one shared, validated resolver so every path
     * service is built from the same scalars resolved once, rather than each
     * re-reading the config repository. {@see ModulePathsConfig} owns reading and
     * structural validation of these keys; it is forced eagerly in boot() so a
     * broken config fails on worker boot.
     */
    private function registerPathsConfig(): void
    {
        $this->app->singleton(
            ModulePathsConfig::class,
            fn(): ModulePathsConfig => ModulePathsConfig::fromRepository($this->app->make(Repository::class)),
        );
    }

    private function registerManifestBindings(): void
    {
        $this->app->singleton(LocalFilesystem::class);
        $this->app->singleton(ModuleLayout::class);
        $this->app->singleton(AtomicJsonWriter::class, fn(): AtomicJsonWriter => new AtomicJsonWriter($this->app->make(AtomicFileWriter::class)));
        $this->app->singleton(ContainerLifecycleHooks::class);
        $this->app->singleton(ManifestDocumentReader::class);
        $this->app->singleton(ManifestSettingsValidator::class);
        $this->app->singleton(ManifestValidator::class);
        $this->app->singleton(
            ManifestValidatorInterface::class,
            fn(): ManifestValidator => $this->app->make(ManifestValidator::class),
        );

        $this->app->singleton(ApplicationNamespaceResolver::class);
        $this->app->singleton(
            NamespaceResolverInterface::class,
            fn(): ApplicationNamespaceResolver => $this->app->make(ApplicationNamespaceResolver::class),
        );

        $this->app->singleton(ModuleManifestRepository::class, fn(): ModuleManifestRepository => new ModuleManifestRepository(
            layout: $this->app->make(ModuleLayout::class),
            writer: $this->app->make(AtomicJsonWriter::class),
            validator: $this->app->make(ManifestValidatorInterface::class),
            namespaceResolver: $this->app->make(NamespaceResolverInterface::class),
            documentReader: $this->app->make(ManifestDocumentReader::class),
            stateRepository: $this->app->make(ModuleStateRepositoryInterface::class),
            filesystem: $this->app->make(LocalFilesystem::class),
        ));
        $this->app->singleton(
            ModuleManifestRepositoryInterface::class,
            fn(): ModuleManifestRepository => $this->app->make(ModuleManifestRepository::class),
        );
    }

    private function registerStateBindings(): void
    {
        $this->app->singleton(ModuleStatePaths::class, fn(): ModuleStatePaths => new ModuleStatePaths(
            configuredStateRoot: $this->app->make(ModulePathsConfig::class)->stateRoot(),
            basePath: $this->app->basePath(),
        ));
        $this->app->singleton(FileLock::class, fn(): FileLock => new FileLock(
            $this->app->make(ModuleStatePaths::class)->lockRoot(),
        ));
        $this->app->singleton(AtomicFileWriter::class, fn(): AtomicFileWriter => new AtomicFileWriter(
            $this->app->make(FileLock::class),
        ));

        $this->app->singleton(ModuleStateRepository::class, fn(): ModuleStateRepository => new ModuleStateRepository(
            paths: $this->app->make(ModuleStatePaths::class),
            writer: $this->app->make(AtomicJsonWriter::class),
            filesystem: $this->app->make(LocalFilesystem::class),
            locks: $this->app->make(FileLock::class),
        ));
        $this->app->singleton(
            ModuleStateRepositoryInterface::class,
            fn(): ModuleStateRepository => $this->app->make(ModuleStateRepository::class),
        );
    }

    private function registerRegistryBindings(): void
    {
        $this->app->singleton(TopologicalSorter::class);

        $this->app->singleton(ModuleDirectoryScanner::class, fn(): ModuleDirectoryScanner => new ModuleDirectoryScanner(
            directories: $this->app->make(ModulePathsConfig::class)->directories(),
            filesystem: $this->app->make(LocalFilesystem::class),
            layout: $this->app->make(ModuleLayout::class),
            basePath: $this->app->basePath(),
            appPath: $this->app->path(),
            diagnostics: $this->app->make(ModuleDiagnosticsInterface::class),
        ));

        $this->app->singleton(ModuleRegistryCache::class, fn(): ModuleRegistryCache => new ModuleRegistryCache(
            validator: $this->app->make(ManifestValidatorInterface::class),
            layout: $this->app->make(ModuleLayout::class),
            stateRepository: $this->app->make(ModuleStateRepositoryInterface::class),
            basePath: $this->app->basePath(),
            exceptionHandler: $this->app->make(ExceptionHandler::class),
            fileWriter: $this->app->make(AtomicFileWriter::class),
            diagnostics: $this->app->make(ModuleDiagnosticsInterface::class),
        ));

        $this->app->singleton(
            ModuleRegistryCacheInterface::class,
            fn(): ModuleRegistryCache => $this->app->make(ModuleRegistryCache::class),
        );

        $this->app->singleton(ModuleRegistrySnapshotBuilder::class, fn(): ModuleRegistrySnapshotBuilder => new ModuleRegistrySnapshotBuilder(
            scanner: $this->app->make(ModuleDirectoryScanner::class),
            manifests: $this->app->make(ModuleManifestRepositoryInterface::class),
            sorter: $this->app->make(TopologicalSorter::class),
            exceptionHandler: $this->app->make(ExceptionHandler::class),
            diagnostics: $this->app->make(ModuleDiagnosticsInterface::class),
        ));

        $this->app->singleton(ModuleRegistry::class, fn(): ModuleRegistry => new ModuleRegistry(
            builder: $this->app->make(ModuleRegistrySnapshotBuilder::class),
            cache: $this->app->make(ModuleRegistryCacheInterface::class),
            diagnostics: $this->app->make(ModuleDiagnosticsInterface::class),
        ));
        $this->app->singleton(
            ModuleRegistryInterface::class,
            fn(): ModuleRegistry => $this->app->make(ModuleRegistry::class),
        );
    }

    private function registerFeatureBindings(): void
    {
        $this->app->scoped(FeatureRepositoryInterface::class, FeatureRepository::class);
    }

    private function registerLifecycleBindings(): void
    {
        $this->app->singleton(ArchiveExtractionLimits::class, function (): ArchiveExtractionLimits {
            $archive = $this->app->make(Repository::class)->get(ModuleConfigKeys::ARCHIVE, []);

            if (! \is_array($archive)) {
                throw InvalidConfigurationException::forKey(ModuleConfigKeys::ARCHIVE, 'must be an array.');
            }

            return ArchiveExtractionLimits::fromArray(StringKeyedObject::toStringKeyedObject(
                $archive,
                static fn(): InvalidConfigurationException => InvalidConfigurationException::forKey(
                    ModuleConfigKeys::ARCHIVE,
                    'must use string keys.',
                ),
            ));
        });
        $this->app->singleton(ZipExtractor::class, fn(): ZipExtractor => new ZipExtractor(
            $this->app->make(LocalFilesystem::class),
            $this->app->make(ArchiveExtractionLimits::class),
        ));
        $this->app->singleton(ModuleSourcePreparer::class);

        $this->app->singleton(ModuleDirectoryPaths::class, fn(): ModuleDirectoryPaths => new ModuleDirectoryPaths(
            directories: $this->app->make(ModulePathsConfig::class)->directories(),
            basePath: $this->app->basePath(),
            appPath: $this->app->path(),
            configuredBackupRoot: $this->app->make(ModulePathsConfig::class)->backupRoot(),
        ));

        $this->app->singleton(LifecycleRegistryInvalidator::class);
        $this->app->singleton(ModuleMutationLock::class, fn(): ModuleMutationLock => new ModuleMutationLock(
            $this->app->make(FileLock::class),
        ));
        $this->app->singleton(ModuleDependencyGuard::class);
        $this->app->singleton(ModuleDirectoryOperations::class);
        $this->app->singleton(ModuleSkeletonBuilder::class, fn(): ModuleSkeletonBuilder => new ModuleSkeletonBuilder(
            $this->app->make(LocalFilesystem::class),
            $this->app->make(AtomicFileWriter::class),
            stubsPath: $this->packageStubsPath(),
        ));

        $this->app->singleton(InstallAgentSkillsUseCase::class, fn(): InstallAgentSkillsUseCase => new InstallAgentSkillsUseCase(
            $this->app->make(ModuleDirectoryOperations::class),
            skillsSourcePath: $this->packageAgentSkillsPath(),
            basePath: $this->app->basePath(),
        ));
    }

    private function registerDefaultLoaders(): void
    {
        foreach (self::DEFAULT_LOADERS as $loader) {
            $this->app->singleton($loader);
        }

        $this->app->tag(self::DEFAULT_LOADERS, self::LOADER_TAG);
    }

    private function registerMoonShineBindings(): void
    {
        if (! interface_exists(self::MOONSHINE_CORE_CONTRACT)) {
            return;
        }

        $this->app->singleton(ModuleResourceDiscovery::class);
        $this->app->singleton(MoonShineModuleAutoloader::class);
    }

    private function bootMoonShineIntegration(): void
    {
        if (! interface_exists(self::MOONSHINE_CORE_CONTRACT)) {
            return;
        }

        $this->app->make(ContainerLifecycleHooks::class)->callAfterResolving(
            self::MOONSHINE_CORE_CONTRACT,
            function (object $core): void {
                if (! $core instanceof CoreContract) {
                    return;
                }

                // Module resource/page registration: always runs when MoonShine
                // core is present, independent of the admin-UI flag.
                $this->app->make(MoonShineModuleAutoloader::class)->autoload($core);

                // Admin UI registration is gated separately on the full CRUD/UI
                // stack plus the config flag.
                $this->registerMoonShineAdminResource($core);
            },
        );
    }

    /**
     * Register the admin {@see ModulesResource} and its pages on the MoonShine
     * core, but only when the full CRUD/UI stack is installed and
     * `modules.moonshine.enabled` is true. The flag is read through the typed
     * config Repository, never the `config()` helper (arch rule).
     */
    private function registerMoonShineAdminResource(CoreContract $core): void
    {
        if (! $this->moonShineAdminStackAvailable()) {
            return;
        }

        if ($this->app->make(Repository::class)->get('modules.moonshine.enabled', true) !== true) {
            return;
        }

        $core
            ->resources([ModulesResource::class])
            ->pages([
                ModuleIndexPage::class,
                ModuleFormPage::class,
                ModuleDetailPage::class,
            ]);
    }

    private function moonShineAdminStackAvailable(): bool
    {
        foreach (self::MOONSHINE_ADMIN_STACK as $class) {
            if (! class_exists($class)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<int, LoaderInterface>
     */
    private function resolveTaggedLoaders(): array
    {
        $loaders = [];
        foreach ($this->app->tagged(self::LOADER_TAG) as $tagged) {
            if (! $tagged instanceof LoaderInterface) {
                throw InvalidConfigurationException::forKey(
                    self::LOADER_TAG,
                    \sprintf(
                        'tagged service [%s] must implement [%s].',
                        get_debug_type($tagged),
                        LoaderInterface::class,
                    ),
                );
            }

            $loaders[] = $tagged;
        }

        return $loaders;
    }

    private function pipeline(): ModuleLoaderPipeline
    {
        return new ModuleLoaderPipeline(
            registry: $this->app->make(ModuleRegistryInterface::class),
            loaders: $this->resolveTaggedLoaders(),
            exceptionHandler: $this->app->make(ExceptionHandler::class),
            diagnostics: $this->app->make(ModuleDiagnosticsInterface::class),
        );
    }

    /**
     * Register the package's architectural generators. They extend Laravel's
     * GeneratorCommand (which only takes a Filesystem), so the package stub path
     * is injected here at the composition root — keeping `file_exists()`-style
     * stub resolution, a forbidden filesystem token, out of `src/`.
     */
    private function registerArchitecturalGenerators(): void
    {
        $stubsPath = $this->packageStubsPath();

        foreach (self::ARCHITECTURAL_GENERATORS as $generator) {
            $this->app->singleton(
                $generator,
                static fn(Application $app): object => new $generator($app->make(Filesystem::class), $stubsPath),
            );
        }

        $this->commands(self::ARCHITECTURAL_GENERATORS);
    }

    private function packageConfigPath(): string
    {
        return __DIR__ . '/../../config/modules.php';
    }

    private function packageStubsPath(): string
    {
        return \dirname(__DIR__, 2) . '/stubs';
    }

    private function packageLangPath(): string
    {
        return \dirname(__DIR__, 2) . '/lang';
    }

    private function packageAgentSkillsPath(): string
    {
        return \dirname(__DIR__, 2) . '/resources/ai/skills';
    }
}
