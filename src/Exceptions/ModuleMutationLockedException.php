<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Exceptions;

use Ewk\LaravelModules\Contracts\ModuleExceptionInterface;
use RuntimeException;
use Throwable;

final class ModuleMutationLockedException extends RuntimeException implements ModuleExceptionInterface
{
    public static function forOperation(string $operation, ?Throwable $previous = null): self
    {
        return new self("Module mutation is already in progress [{$operation}].", previous: $previous);
    }
}
