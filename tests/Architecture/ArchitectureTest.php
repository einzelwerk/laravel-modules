<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Ewk\LaravelModules\Loaders\VO\LoadReport;
use Ewk\LaravelModules\Loaders\VO\PipelineRunSummary;
use Ewk\LaravelModules\Loaders\VO\LoadStatus;
use Ewk\LaravelModules\Loaders\VO\SkipReason;
use Ewk\LaravelModules\Contracts\ModuleDiagnosticsInterface;
use Ewk\LaravelModules\Support\Logging\LogEvent;
use Ewk\LaravelModules\Support\Logging\LifecyclePhase;
use Ewk\LaravelModules\Manifest\Enums\ModuleKind;
use Ewk\LaravelModules\Support\ZipExtractor;
use Ewk\LaravelModules\Console\Commands\Modules\ModulesOptimizeCommand;
use Ewk\LaravelModules\Manifest\ModuleRegistry;
use Ewk\LaravelModules\Registry\ModuleRegistryCache;
use Ewk\LaravelModules\Console\Commands\Modules\ModulesOptimizeClearCommand;
use Ewk\LaravelModules\Console\Commands\Modules\ModulesListCommand;
use Ewk\LaravelModules\Contracts\ModuleRegistryInterface;
use Ewk\LaravelModules\Console\Commands\Modules\MakeModuleCommand;
use Ewk\LaravelModules\Console\Commands\Modules\ModulesInstallCommand;
use Ewk\LaravelModules\Console\Commands\Modules\ModulesUpdateCommand;
use Ewk\LaravelModules\Console\Commands\Modules\ModulesRemoveCommand;
use Ewk\LaravelModules\Console\Commands\Modules\ModulesEnableCommand;
use Ewk\LaravelModules\Console\Commands\Modules\ModulesDisableCommand;
use Ewk\LaravelModules\Console\Commands\Modules\ModulesAiInstallCommand;
use Ewk\LaravelModules\Application\Support\ModuleDirectoryOperations;
use Ewk\LaravelModules\Manifest\ModuleManifestRepository;
use Ewk\LaravelModules\Manifest\ModuleStateRepository;
use Ewk\LaravelModules\Support\LocalFilesystem;
use Ewk\LaravelModules\Support\AtomicFileWriter;
use Ewk\LaravelModules\Support\AtomicJsonWriter;
use Ewk\LaravelModules\Contracts\ModuleExceptionInterface;
use Ewk\LaravelModules\Manifest\FeatureRepository;
use Ewk\LaravelModules\Contracts\ModuleManifestRepositoryInterface;
use Ewk\LaravelModules\Contracts\ModuleStateRepositoryInterface;
use Ewk\LaravelModules\Contracts\FeatureRepositoryInterface;
use Ewk\LaravelModules\Contracts\LoaderInterface;
use Ewk\LaravelModules\Loaders\Pipeline\ModuleLoaderPipeline;
use Illuminate\Console\Command;
use Illuminate\Support\ServiceProvider;

arch('package classes use strict types')
    ->expect('Ewk\LaravelModules')
    ->toUseStrictTypes();

test('php files under src tests and stubs declare strict types', function (): void {
    $directories = [
        realpath(__DIR__ . '/../../src'),
        realpath(__DIR__ . '/../../tests'),
    ];

    $stubsDir = realpath(__DIR__ . '/../../stubs');
    if ($stubsDir !== false) {
        $directories[] = $stubsDir;
    }

    $directories = array_filter($directories);

    foreach ($directories as $directory) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $path = $file->getPathname();

            if (str_contains((string) $path, '/Fixtures/')) {
                continue;
            }

            $contents = (string) file_get_contents($path);
            expect($contents)
                ->toContain('declare(strict_types=1)')
                ->and($path)->not->toBeEmpty();
        }
    }
});

arch('all concrete src classes are final')
    ->expect('Ewk\LaravelModules')
    ->classes()
    ->toBeFinal();

arch('value objects are final readonly')
    ->expect('Ewk\LaravelModules\Manifest\VO')
    ->classes()
    ->toBeReadonly()
    ->toBeFinal();

arch('loader value objects are final readonly')
    ->expect([
        LoadReport::class,
        PipelineRunSummary::class,
    ])
    ->toBeReadonly()
    ->toBeFinal();

arch('loader value object enums are string backed')
    ->expect([
        LoadStatus::class,
        SkipReason::class,
    ])
    ->toBeStringBackedEnums();

arch('diagnostics implementations are final and implement the contract')
    ->expect('Ewk\LaravelModules\Support\Logging')
    ->classes()
    ->toBeFinal()
    ->toImplement(ModuleDiagnosticsInterface::class)
    ->ignoring([
        LogEvent::class,
        LifecyclePhase::class,
    ]);

arch('logging event enums are string backed')
    ->expect([
        LogEvent::class,
        LifecyclePhase::class,
    ])
    ->toBeStringBackedEnums();

arch('loaders are final and implement LoaderInterface')
    ->expect('Ewk\LaravelModules\Loaders')
    ->classes()
    ->toBeFinal()
    ->toImplement(LoaderInterface::class)
    ->ignoring([ModuleLoaderPipeline::class, 'Ewk\LaravelModules\Loaders\VO']);

test('src does not contain debug or termination calls', function (): void {
    $srcDir = realpath(__DIR__ . '/../../src');
    expect($srcDir)->not->toBeFalse();

    $forbidden = ['dd(', 'dump(', 'var_dump(', 'print_r(', 'exit(', 'die('];

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($srcDir, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $contents = (string) file_get_contents($file->getPathname());
        foreach ($forbidden as $call) {
            expect($contents)->not->toContain($call, "Found {$call} in {$file->getPathname()}");
        }
    }
});

arch('src does not use Laravel facades')
    ->expect('Ewk\LaravelModules')
    ->not->toUse('Illuminate\Support\Facades');

arch('src does not inject the HTTP request')
    ->expect('Ewk\LaravelModules')
    ->not->toUse(Request::class);

test('src does not define mutable static properties', function (): void {
    $srcDir = realpath(__DIR__ . '/../../src');
    expect($srcDir)->not->toBeFalse();

    $pattern = '/(?:public|protected|private)\s+static\s+(?!function\b)/';

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($srcDir, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $contents = (string) file_get_contents($file->getPathname());
        expect((bool) preg_match($pattern, $contents))
            ->toBeFalse("Mutable static property in {$file->getPathname()}");
    }
});

arch('exceptions are final')
    ->expect('Ewk\LaravelModules\Exceptions')
    ->classes()
    ->toBeFinal()
    ->toExtend(RuntimeException::class);

arch('contracts are interfaces')
    ->expect('Ewk\LaravelModules\Contracts')
    ->toBeInterfaces();

arch('providers extend Laravel ServiceProvider')
    ->expect('Ewk\LaravelModules\Providers')
    ->classes()
    ->toExtend(ServiceProvider::class);

arch('artisan commands extend Laravel Command')
    ->expect('Ewk\LaravelModules\Console\Commands')
    ->classes()
    ->toExtend(Command::class);

arch('manifest enums are string backed enums')
    ->expect('Ewk\LaravelModules\Manifest\Enums')
    ->toBeStringBackedEnums();

arch('use cases are final readonly')
    ->expect('Ewk\LaravelModules\Application\UseCases')
    ->classes()
    ->toBeFinal()
    ->toBeReadonly();

arch('application support classes are final readonly')
    ->expect('Ewk\LaravelModules\Application\Support')
    ->classes()
    ->toBeFinal()
    ->toBeReadonly();

arch('application DTOs are final readonly')
    ->expect('Ewk\LaravelModules\Application\DTOs')
    ->classes()
    ->toBeFinal()
    ->toBeReadonly();

arch('loaders do not depend on ModuleKind')
    ->expect('Ewk\LaravelModules\Loaders')
    ->not->toUse(ModuleKind::class);

arch('application layer does not depend on loaders or moonshine')
    ->expect('Ewk\LaravelModules\Application')
    ->not->toUse([
        'Ewk\LaravelModules\Loaders',
        'Ewk\LaravelModules\MoonShine',
    ]);

arch('ZipExtractor is final readonly')
    ->expect(ZipExtractor::class)
    ->toBeFinal()
    ->toBeReadonly();

arch('application enums are string backed enums')
    ->expect('Ewk\LaravelModules\Application\Enums')
    ->toBeStringBackedEnums();

arch('optimize commands do not depend on concrete registry or cache classes')
    ->expect(ModulesOptimizeCommand::class)
    ->not->toUse([
        ModuleRegistry::class,
        ModuleRegistryCache::class,
    ]);

arch('optimize clear command does not depend on concrete registry or cache classes')
    ->expect(ModulesOptimizeClearCommand::class)
    ->not->toUse([
        ModuleRegistry::class,
        ModuleRegistryCache::class,
    ]);

arch('list command does not depend on concrete registry')
    ->expect(ModulesListCommand::class)
    ->not->toUse([
        ModuleRegistryInterface::class,
        ModuleRegistry::class,
    ]);

arch('lifecycle commands do not depend on concrete infrastructure classes')
    ->expect([
        MakeModuleCommand::class,
        ModulesInstallCommand::class,
        ModulesUpdateCommand::class,
        ModulesRemoveCommand::class,
        ModulesEnableCommand::class,
        ModulesDisableCommand::class,
        ModulesAiInstallCommand::class,
    ])
    ->not->toUse([
        ModuleRegistry::class,
        ModuleRegistryCache::class,
        ModuleManifestRepository::class,
        ModuleStateRepository::class,
        LocalFilesystem::class,
        AtomicFileWriter::class,
        AtomicJsonWriter::class,
    ]);

arch('ai-install command goes through its use case, not filesystem services')
    ->expect(ModulesAiInstallCommand::class)
    ->not->toUse([
        ModuleDirectoryOperations::class,
        LocalFilesystem::class,
        Filesystem::class,
    ]);

arch('exceptions implement ModuleExceptionInterface')
    ->expect('Ewk\LaravelModules\Exceptions')
    ->classes()
    ->toImplement(ModuleExceptionInterface::class);

arch('application layer does not depend on providers')
    ->expect('Ewk\LaravelModules\Application')
    ->not->toUse([
        'Ewk\LaravelModules\Providers',
    ]);

test('direct filesystem I/O is only allowed in specialized infrastructure classes', function (): void {
    $srcDir = realpath(__DIR__ . '/../../src');
    expect($srcDir)->not->toBeFalse();

    $forbiddenFunctions = [
        'file_get_contents(',
        'file_put_contents(',
        'fopen(',
        'fwrite(',
        'unlink(',
        'rmdir(',
        'mkdir(',
        'copy(',
        'rename(',
        'is_file(',
        'is_dir(',
        'file_exists(',
    ];

    $allowedClasses = [
        'AtomicFileWriter.php',
        'ManifestDocumentReader.php',
        'LocalFilesystem.php',
        'ModuleRegistryCache.php',
        'FactoryLoader.php',
        'FileLock.php',
    ];

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($srcDir, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $basename = $file->getBasename();

        if (\in_array($basename, $allowedClasses, true)) {
            continue;
        }

        $contents = (string) file_get_contents($file->getPathname());
        foreach ($forbiddenFunctions as $fn) {
            expect($contents)->not->toContain(
                $fn,
                "Direct filesystem I/O [{$fn}] found in {$file->getPathname()} — use a specialized infrastructure class instead.",
            );
        }
    }
});

arch('use cases use the UseCase suffix')
    ->expect('Ewk\LaravelModules\Application\UseCases')
    ->toHaveSuffix('UseCase');

arch('loaders use the Loader suffix')
    ->expect('Ewk\LaravelModules\Loaders')
    ->classes()
    ->toHaveSuffix('Loader')
    ->ignoring([ModuleLoaderPipeline::class, 'Ewk\LaravelModules\Loaders\VO']);

arch('console commands do not depend on concrete persistence or registry internals')
    ->expect('Ewk\LaravelModules\Console\Commands')
    ->not->toUse([
        ModuleRegistry::class,
        ModuleRegistryCache::class,
        ModuleManifestRepository::class,
        ModuleStateRepository::class,
        FeatureRepository::class,
        LocalFilesystem::class,
        AtomicFileWriter::class,
        AtomicJsonWriter::class,
    ]);

arch('loaders do not depend on optional UI integrations')
    ->expect('Ewk\LaravelModules\Loaders')
    ->not->toUse([
        'Ewk\LaravelModules\MoonShine',
        'MoonShine',
        'Inertia',
    ]);

arch('application layer does not depend on optional UI integrations')
    ->expect('Ewk\LaravelModules\Application')
    ->not->toUse([
        'MoonShine',
        'Inertia',
    ]);

arch('moonshine admin classes are final')
    ->expect('Ewk\LaravelModules\MoonShine')
    ->classes()
    ->toBeFinal();

arch('moonshine data and support objects are final readonly')
    ->expect([
        'Ewk\LaravelModules\MoonShine\Data',
        'Ewk\LaravelModules\MoonShine\Support',
    ])
    ->classes()
    ->toBeFinal()
    ->toBeReadonly();

arch('manifest repository implements its published contract')
    ->expect(ModuleManifestRepository::class)
    ->toImplement(ModuleManifestRepositoryInterface::class);

arch('state repository implements its published contract')
    ->expect(ModuleStateRepository::class)
    ->toImplement(ModuleStateRepositoryInterface::class);

arch('feature repository implements its published contract')
    ->expect(FeatureRepository::class)
    ->toImplement(FeatureRepositoryInterface::class);

arch('module-aware generators are final')
    ->expect('Ewk\LaravelModules\Console\Commands\Make')
    ->classes()
    ->toBeFinal();

arch('module-aware generators do not depend on concrete registry or persistence')
    ->expect('Ewk\LaravelModules\Console\Commands\Make')
    ->not->toUse([
        ModuleRegistry::class,
        ModuleRegistryCache::class,
        ModuleManifestRepository::class,
        ModuleStateRepository::class,
    ]);

arch('generator concerns resolve modules through the registry contract only')
    ->expect('Ewk\LaravelModules\Console\Concerns')
    ->not->toUse([
        ModuleRegistry::class,
        ModuleRegistryCache::class,
        ModuleManifestRepository::class,
        ModuleStateRepository::class,
    ]);

test('src does not use global logging or service-location helpers', function (): void {
    $srcDir = realpath(__DIR__ . '/../../src');
    expect($srcDir)->not->toBeFalse();

    // Global helpers that bypass constructor DI / introduce runtime logging.
    // `base_path()` in the service provider (composition root) is sanctioned
    // and intentionally excluded from this list.
    $forbiddenHelpers = [
        'logger', 'logs', 'info', 'app', 'config',
        'resolve', 'value', 'report', 'dispatch', 'event',
    ];

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($srcDir, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $lines = preg_split('/\R/', (string) file_get_contents($file->getPathname())) ?: [];

        foreach ($lines as $line) {
            $trimmed = ltrim($line);
            // Skip comment lines so prose like "malformed config (...)" never trips the scan.
            if ($trimmed === '') {
                continue;
            }
            if (str_starts_with($trimmed, '*')) {
                continue;
            }
            if (str_starts_with($trimmed, '//')) {
                continue;
            }
            if (str_starts_with($trimmed, '/*')) {
                continue;
            }
            if (str_starts_with($trimmed, '#')) {
                continue;
            }

            foreach ($forbiddenHelpers as $helper) {
                // Bare global call only: not a method (`->info(`), static (`::value(`),
                // variable (`$app(`), namespaced symbol, or a method definition.
                $isGlobalCall = (bool) preg_match('/(?<![\w$>:\\\\])(?<!function\s)' . $helper . '\s*\(/', $line);
                expect($isGlobalCall)->toBeFalse(
                    "Global helper {$helper}() found in {$file->getPathname()} — use constructor DI instead.",
                );
            }
        }
    }
});
