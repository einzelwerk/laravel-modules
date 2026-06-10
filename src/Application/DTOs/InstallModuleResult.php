<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Application\DTOs;

use Ewk\LaravelModules\Application\Enums\ModuleSourceKind;

final readonly class InstallModuleResult
{
    public function __construct(
        public string $name,
        public string $path,
        public bool $enabled,
        public ModuleSourceKind $sourceKind,
    ) {}
}
