<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Application\DTOs;

final readonly class OptimizeModulesResult
{
    public function __construct(
        public string $path,
        public int $count,
        public int $enabledCount,
        public int $disabledCount,
        public string $stateRoot,
        public bool $stateRootExists,
    ) {}
}
