<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Application\UseCases;

use Ewk\LaravelModules\Application\DTOs\ListModulesResult;
use Ewk\LaravelModules\Contracts\ModuleRegistryInterface;
use Ewk\LaravelModules\Manifest\Enums\ModuleKind;
use Ewk\LaravelModules\Manifest\VO\Module;
use Ewk\LaravelModules\Manifest\VO\ModuleGroup;

final readonly class ListModulesUseCase
{
    public function __construct(
        private ModuleRegistryInterface $registry,
    ) {}

    public function execute(?bool $enabledFilter = null, ?ModuleKind $kindFilter = null, ?ModuleGroup $groupFilter = null): ListModulesResult
    {
        $modules = $this->registry->all();

        if ($enabledFilter !== null) {
            $modules = array_filter(
                $modules,
                static fn(Module $m): bool => $m->isEnabled() === $enabledFilter,
            );
        }

        if ($kindFilter instanceof ModuleKind) {
            $modules = array_filter(
                $modules,
                static fn(Module $m): bool => $m->meta->kind === $kindFilter,
            );
        }

        if ($groupFilter instanceof ModuleGroup) {
            $modules = array_filter(
                $modules,
                static fn(Module $m): bool => $groupFilter->equals($m->meta->group),
            );
        }

        return new ListModulesResult(array_values($modules));
    }
}
