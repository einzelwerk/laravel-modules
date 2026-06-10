<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Exceptions;

use Ewk\LaravelModules\Contracts\ModuleExceptionInterface;
use RuntimeException;
use Throwable;

final class ModuleUpdateException extends RuntimeException implements ModuleExceptionInterface
{
    public static function forModule(string $moduleName, string $reason, ?Throwable $previous = null): self
    {
        return new self("Failed to update module [{$moduleName}]: {$reason}", previous: $previous);
    }

    public static function nameMismatch(string $expected, string $actual): self
    {
        return new self("Module name mismatch: expected [{$expected}], source contains [{$actual}].");
    }
}
