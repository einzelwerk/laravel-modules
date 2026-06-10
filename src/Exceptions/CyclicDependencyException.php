<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Exceptions;

use Ewk\LaravelModules\Contracts\ModuleExceptionInterface;
use RuntimeException;

final class CyclicDependencyException extends RuntimeException implements ModuleExceptionInterface
{
    /**
     * @param array<int, string> $cycle
     */
    public static function forCycle(array $cycle): self
    {
        return new self('Module dependency cycle detected: ' . implode(' -> ', $cycle));
    }
}
