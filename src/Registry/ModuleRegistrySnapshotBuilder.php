<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Registry;

use Ewk\LaravelModules\Contracts\ModuleDiagnosticsInterface;
use Ewk\LaravelModules\Contracts\ModuleManifestRepositoryInterface;
use Ewk\LaravelModules\Exceptions\InvalidManifestException;
use Ewk\LaravelModules\Exceptions\InvalidModuleStateException;
use Ewk\LaravelModules\Exceptions\ModuleNotFoundException;
use Ewk\LaravelModules\Exceptions\ModuleRegistryException;
use Ewk\LaravelModules\Manifest\VO\Module;
use Ewk\LaravelModules\Registry\VO\ModuleRegistrySnapshot;
use Ewk\LaravelModules\Support\Logging\NullModuleDiagnostics;
use Ewk\LaravelModules\Support\TopologicalSorter;
use Illuminate\Contracts\Debug\ExceptionHandler;

final readonly class ModuleRegistrySnapshotBuilder
{
    public function __construct(
        private ModuleDirectoryScanner $scanner,
        private ModuleManifestRepositoryInterface $manifests,
        private TopologicalSorter $sorter,
        private ExceptionHandler $exceptionHandler,
        private ModuleDiagnosticsInterface $diagnostics = new NullModuleDiagnostics(),
    ) {}

    public function build(): ModuleRegistrySnapshot
    {
        $modules = [];

        foreach ($this->scanner->scan() as $modulePath) {
            $module = $this->loadIsolated($modulePath);

            if (! $module instanceof Module) {
                continue;
            }

            $modules[] = $module;
            $this->diagnostics->discoveryModuleFound($module->name, $module->path);
        }

        $sorted = $this->sorter->sort($modules);

        $enabled = \count(array_filter($modules, static fn(Module $module): bool => $module->isEnabled()));
        $this->diagnostics->discoveryCompleted(\count($modules), $enabled, \count($modules) - $enabled);

        return new ModuleRegistrySnapshot($sorted);
    }

    /**
     * Load one module fail-open: an invalid manifest or broken state.json
     * skips THIS module (dual-channel report) instead of failing the whole
     * scan. Validation stays strict inside {@see ModuleManifestRepositoryInterface} —
     * isolation lives only here, at the builder level.
     */
    private function loadIsolated(string $modulePath): ?Module
    {
        try {
            return $this->manifests->load($modulePath);
        } catch (InvalidManifestException|InvalidModuleStateException|ModuleNotFoundException $exception) {
            // The manifest may be unreadable, so the directory basename is the
            // only reliable module identifier at this point.
            $name = basename($modulePath);

            // In addition to — never instead of — the host exception handler.
            $this->diagnostics->moduleSkipped($name, $exception->getMessage(), $exception);
            $this->exceptionHandler->report(ModuleRegistryException::forSkippedModule($name, $exception));

            return null;
        }
    }
}
