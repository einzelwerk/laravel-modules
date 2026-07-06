<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Exceptions;

use Ewk\LaravelModules\Contracts\ModuleExceptionInterface;
use RuntimeException;
use Throwable;

/**
 * Report-side wrapper for registry fail-open isolation: it is handed to the
 * host ExceptionHandler (in addition to the diagnostics event — never instead
 * of it) when a broken module is skipped or the whole registry resolution
 * fails at pipeline boot.
 */
final class ModuleRegistryException extends RuntimeException implements ModuleExceptionInterface
{
    private function __construct(
        public readonly ?string $moduleName,
        string $message,
        Throwable $previous,
    ) {
        parent::__construct($message, previous: $previous);
    }

    public static function forSkippedModule(string $moduleName, Throwable $previous): self
    {
        return new self(
            $moduleName,
            "Module [{$moduleName}] was skipped during registry load: " . $previous->getMessage(),
            $previous,
        );
    }

    public static function forPipelineBoot(Throwable $previous): self
    {
        return new self(
            null,
            'Module registry could not be resolved during loader pipeline boot; no modules were loaded: '
                . $previous->getMessage(),
            $previous,
        );
    }
}
