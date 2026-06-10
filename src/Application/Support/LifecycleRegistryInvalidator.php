<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Application\Support;

use Ewk\LaravelModules\Contracts\ModuleRegistryCacheInterface;
use Ewk\LaravelModules\Contracts\ModuleRegistryInterface;

final readonly class LifecycleRegistryInvalidator
{
    public function __construct(
        private ModuleRegistryCacheInterface $cache,
        private ModuleRegistryInterface $registry,
    ) {}

    public function flushAndReset(): void
    {
        try {
            $this->cache->forget();
        } finally {
            $this->registry->reset();
        }
    }
}
