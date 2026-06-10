<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Exceptions;

use Ewk\LaravelModules\Contracts\ModuleExceptionInterface;
use RuntimeException;
use Throwable;

final class AtomicWriteException extends RuntimeException implements ModuleExceptionInterface
{
    public static function forPath(string $path, string $reason, ?Throwable $previous = null): self
    {
        return new self("Atomic write failed [{$path}]: {$reason}", previous: $previous);
    }
}
