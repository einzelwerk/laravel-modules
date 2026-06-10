<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Contracts;

use Ewk\LaravelModules\Manifest\VO\Module;

interface ModuleRegistryInterface
{
    /**
     * @return array<int, Module>
     */
    public function all(): array;

    public function find(string $name): Module;

    public function has(string $name): bool;

    public function reset(): void;
}
