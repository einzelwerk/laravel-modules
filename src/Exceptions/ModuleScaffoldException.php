<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Exceptions;

use Ewk\LaravelModules\Contracts\ModuleExceptionInterface;
use RuntimeException;
use Throwable;

final class ModuleScaffoldException extends RuntimeException implements ModuleExceptionInterface
{
    public static function forModule(string $moduleName, string $reason, ?Throwable $previous = null): self
    {
        return new self("Failed to scaffold module [{$moduleName}]: {$reason}", previous: $previous);
    }
}
