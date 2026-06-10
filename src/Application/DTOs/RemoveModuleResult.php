<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Application\DTOs;

final readonly class RemoveModuleResult
{
    public function __construct(
        public string $name,
        public string $removedPath,
        public ?string $backupPath,
    ) {}
}
