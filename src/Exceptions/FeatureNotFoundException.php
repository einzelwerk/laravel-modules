<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Exceptions;

use Ewk\LaravelModules\Contracts\ModuleExceptionInterface;
use RuntimeException;

final class FeatureNotFoundException extends RuntimeException implements ModuleExceptionInterface
{
    public static function forKey(string $moduleName, string $key): self
    {
        return new self("Feature [{$key}] is not defined for module [{$moduleName}].");
    }
}
