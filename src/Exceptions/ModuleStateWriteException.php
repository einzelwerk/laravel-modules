<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Exceptions;

use Ewk\LaravelModules\Contracts\ModuleExceptionInterface;
use RuntimeException;
use Throwable;

final class ModuleStateWriteException extends RuntimeException implements ModuleExceptionInterface
{
    public static function forPath(string $statePath, string $reason, ?Throwable $previous = null): self
    {
        return new self("Failed to write module state [{$statePath}]: {$reason}", previous: $previous);
    }
}
