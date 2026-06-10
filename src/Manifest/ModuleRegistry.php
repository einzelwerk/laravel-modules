<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Manifest;

use Ewk\LaravelModules\Contracts\ModuleDiagnosticsInterface;
use Ewk\LaravelModules\Contracts\ModuleRegistryCacheInterface;
use Ewk\LaravelModules\Contracts\ModuleRegistryInterface;
use Ewk\LaravelModules\Manifest\VO\Module;
use Ewk\LaravelModules\Registry\ModuleRegistrySnapshotBuilder;
use Ewk\LaravelModules\Registry\VO\ModuleRegistrySnapshot;
use Ewk\LaravelModules\Support\Logging\NullModuleDiagnostics;

final class ModuleRegistry implements ModuleRegistryInterface
{
    private ?ModuleRegistrySnapshot $snapshot = null;

    public function __construct(
        private readonly ModuleRegistrySnapshotBuilder $builder,
        private readonly ModuleRegistryCacheInterface $cache,
        private readonly ModuleDiagnosticsInterface $diagnostics = new NullModuleDiagnostics(),
    ) {}

    public function all(): array
    {
        return $this->ensureLoaded()->all();
    }

    public function find(string $name): Module
    {
        return $this->ensureLoaded()->find($name);
    }

    public function has(string $name): bool
    {
        return $this->ensureLoaded()->has($name);
    }

    public function reset(): void
    {
        $this->snapshot = null;
    }

    private function ensureLoaded(): ModuleRegistrySnapshot
    {
        if ($this->snapshot instanceof ModuleRegistrySnapshot) {
            return $this->snapshot;
        }

        if ($this->cache->exists()) {
            $this->snapshot = $this->loadFromCache();
            $this->diagnostics->cacheHit(\count($this->snapshot->all()));

            return $this->snapshot;
        }

        $this->diagnostics->cacheMiss();
        $this->snapshot = $this->builder->build();

        return $this->snapshot;
    }

    private function loadFromCache(): ModuleRegistrySnapshot
    {
        $loaded = $this->cache->load();

        return new ModuleRegistrySnapshot($loaded['loadOrder']);
    }
}
