<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Exceptions;

use Ewk\LaravelModules\Contracts\ModuleExceptionInterface;
use RuntimeException;

final class ModuleAlreadyExistsException extends RuntimeException implements ModuleExceptionInterface
{
    public static function forName(string $moduleName): self
    {
        return new self("Module [{$moduleName}] already exists in the registry.");
    }

    public static function forPath(string $moduleName, string $path): self
    {
        return new self("Module [{$moduleName}] target path [{$path}] already exists.");
    }
}
