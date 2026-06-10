<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Exceptions;

use Ewk\LaravelModules\Contracts\ModuleExceptionInterface;
use RuntimeException;
use Throwable;

final class AgentSkillsSourceException extends RuntimeException implements ModuleExceptionInterface
{
    public static function missingSource(string $path, ?Throwable $previous = null): self
    {
        return new self("Agent skills source directory [{$path}] does not exist.", previous: $previous);
    }

    public static function emptySource(string $path, ?Throwable $previous = null): self
    {
        return new self("Agent skills source directory [{$path}] contains no skills.", previous: $previous);
    }
}
