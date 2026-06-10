<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Exceptions;

use Ewk\LaravelModules\Contracts\ModuleExceptionInterface;
use RuntimeException;

final class ModuleAlreadyEnabledException extends RuntimeException implements ModuleExceptionInterface
{
    public static function forModule(string $moduleName): self
    {
        return new self("Module [{$moduleName}] is already enabled.");
    }
}
