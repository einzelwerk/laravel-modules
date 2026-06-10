<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Exceptions;

use Ewk\LaravelModules\Contracts\ModuleExceptionInterface;
use RuntimeException;
use Throwable;

final class InvalidModuleStateException extends RuntimeException implements ModuleExceptionInterface
{
    public static function forPath(string $statePath, string $reason, ?Throwable $previous = null): self
    {
        return new self("Invalid module state [{$statePath}]: {$reason}", previous: $previous);
    }

    public static function forModule(string $moduleName, string $reason, ?Throwable $previous = null): self
    {
        return new self("Invalid state for module [{$moduleName}]: {$reason}", previous: $previous);
    }
}
