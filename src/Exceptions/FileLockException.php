<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Exceptions;

use Ewk\LaravelModules\Contracts\ModuleExceptionInterface;
use RuntimeException;
use Throwable;

final class FileLockException extends RuntimeException implements ModuleExceptionInterface
{
    private function __construct(
        string $message,
        private readonly bool $contention = false,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, previous: $previous);
    }

    public static function directory(string $path, ?Throwable $previous = null): self
    {
        return new self("Lock directory could not be created [{$path}].", previous: $previous);
    }

    public static function open(string $path, ?Throwable $previous = null): self
    {
        return new self("Lock file could not be opened [{$path}].", previous: $previous);
    }

    public static function acquire(string $key, ?Throwable $previous = null): self
    {
        return new self("File lock could not be acquired [{$key}].", previous: $previous);
    }

    public static function contended(string $key): self
    {
        return new self("File lock is already held [{$key}].", contention: true);
    }

    public function isContention(): bool
    {
        return $this->contention;
    }
}
