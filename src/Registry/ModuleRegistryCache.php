<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Registry;

use Ewk\LaravelModules\Contracts\ManifestValidatorInterface;
use Ewk\LaravelModules\Contracts\ModuleDiagnosticsInterface;
use Ewk\LaravelModules\Contracts\ModuleRegistryCacheInterface;
use Ewk\LaravelModules\Contracts\ModuleStateRepositoryInterface;
use Ewk\LaravelModules\Exceptions\AtomicWriteException;
use Ewk\LaravelModules\Exceptions\InvalidManifestException;
use Ewk\LaravelModules\Exceptions\InvalidModuleCacheException;
use Ewk\LaravelModules\Exceptions\InvalidModuleStateException;
use Ewk\LaravelModules\Exceptions\ModuleCacheWriteException;
use Ewk\LaravelModules\Exceptions\ModuleRegistryException;
use Ewk\LaravelModules\Manifest\VO\Module;
use Ewk\LaravelModules\Manifest\VO\ModuleState;
use Ewk\LaravelModules\Registry\VO\ModuleRegistryCachePayload;
use Ewk\LaravelModules\Support\AtomicFileWriter;
use Ewk\LaravelModules\Support\Logging\NullModuleDiagnostics;
use Ewk\LaravelModules\Support\ModuleLayout;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Throwable;

final readonly class ModuleRegistryCache implements ModuleRegistryCacheInterface
{
    private const string CACHE_FILE = 'bootstrap/cache/modules.php';

    public function __construct(
        private ManifestValidatorInterface $validator,
        private ModuleLayout $layout,
        private ModuleStateRepositoryInterface $stateRepository,
        private string $basePath,
        private ExceptionHandler $exceptionHandler,
        private AtomicFileWriter $fileWriter = new AtomicFileWriter(),
        private ModuleDiagnosticsInterface $diagnostics = new NullModuleDiagnostics(),
    ) {}

    public function cachePath(): string
    {
        return $this->basePath . '/' . self::CACHE_FILE;
    }

    public function exists(): bool
    {
        return is_file($this->cachePath());
    }

    /**
     * @param array<int, Module> $loadOrder
     */
    public function buildPayload(array $loadOrder): ModuleRegistryCachePayload
    {
        return ModuleRegistryCachePayload::fromModules($loadOrder);
    }

    public function load(): array
    {
        try {
            return $this->loadValidated();
        } catch (InvalidModuleCacheException $exception) {
            $this->diagnostics->cacheInvalid($exception->getMessage(), $exception);

            throw $exception;
        }
    }

    public function write(array $loadOrder): string
    {
        $payload = $this->buildPayload($loadOrder);
        $cachePath = $this->cachePath();
        $content = '<?php return ' . var_export($payload->toArray(), true) . ';' . PHP_EOL;

        try {
            $this->fileWriter->write($cachePath, $content);
        } catch (AtomicWriteException $exception) {
            throw ModuleCacheWriteException::forPath($cachePath, $exception->getMessage(), $exception);
        }

        $this->diagnostics->cacheWritten(\count($loadOrder), self::CACHE_FILE);

        return $cachePath;
    }

    public function forget(): void
    {
        $path = $this->cachePath();
        if (! is_file($path)) {
            return;
        }

        @unlink($path);

        if (is_file($path)) {
            throw ModuleCacheWriteException::forPath($path, 'cache file could not be deleted.');
        }

        $this->diagnostics->cacheCleared();
    }

    /**
     * @return array{modules: array<string, Module>, loadOrder: array<int, Module>}
     */
    private function loadValidated(): array
    {
        $cachePath = $this->cachePath();

        try {
            $raw = require $cachePath;
        } catch (Throwable $exception) {
            throw InvalidModuleCacheException::forPath(
                $cachePath,
                'cache file could not be loaded: ' . $exception->getMessage(),
                $exception,
            );
        }

        if (! \is_array($raw)) {
            throw InvalidModuleCacheException::forPath($cachePath, 'module cache must return an array.');
        }

        $payload = ModuleRegistryCachePayload::fromCachedArray($raw, $cachePath);

        $modules = [];
        foreach ($payload->modules as $name => $descriptor) {
            // A directory removed behind the cache's back would otherwise keep
            // "existing" in the registry — enabled, in load order — while every
            // loader silently finds nothing.
            if (! is_dir($descriptor->path)) {
                $this->diagnostics->moduleSkipped($name, "module directory [{$descriptor->path}] no longer exists");

                continue;
            }

            $module = $this->rebuildModule($name, $descriptor->path, $descriptor->namespace, $descriptor->manifest);

            if ($module instanceof Module) {
                $modules[$name] = $module;
            }
        }

        $loadOrder = [];
        foreach ($payload->loadOrder as $name) {
            if (isset($modules[$name])) {
                $loadOrder[] = $modules[$name];
            }
        }

        return [
            'modules' => $modules,
            'loadOrder' => $loadOrder,
        ];
    }

    /**
     * Rebuild one module from its cached descriptor, fail-open: a manifest that
     * no longer passes revalidation or a broken state.json skips THIS module
     * (dual-channel report) instead of failing the whole cache load. Validation
     * itself stays strict — only the blast radius changes.
     *
     * @param array<string, mixed> $manifest
     */
    private function rebuildModule(string $name, string $path, string $namespace, array $manifest): ?Module
    {
        try {
            $manifestPath = $this->layout->manifestFilePath($path);
            $this->validator->validate($manifest, $manifestPath);

            $manifestModule = Module::fromManifest(
                path: $path,
                namespace: $namespace,
                manifest: $manifest,
                manifestPath: $manifestPath,
                state: ModuleState::defaultDisabled(),
            );

            return $manifestModule->withState($this->stateRepository->readState($name, $manifestModule));
        } catch (InvalidManifestException|InvalidModuleStateException $exception) {
            // In addition to — never instead of — the host exception handler.
            $this->diagnostics->moduleSkipped($name, $exception->getMessage(), $exception);
            $this->exceptionHandler->report(ModuleRegistryException::forSkippedModule($name, $exception));

            return null;
        }
    }
}
