<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Exceptions;

use Ewk\LaravelModules\Contracts\ModuleExceptionInterface;
use RuntimeException;
use Throwable;

final class ModuleArchiveException extends RuntimeException implements ModuleExceptionInterface
{
    public static function forPath(string $archivePath, string $reason, ?Throwable $previous = null): self
    {
        return new self("Archive operation failed [{$archivePath}]: {$reason}", previous: $previous);
    }

    public static function extensionMissing(): self
    {
        return new self('ext-zip is required for archive operations.');
    }

    public static function zipSlip(string $archivePath, string $entryName): self
    {
        return new self("Archive [{$archivePath}] contains unsafe entry [{$entryName}]: path traversal detected.");
    }

    public static function symlinkEntry(string $archivePath, string $entryName): self
    {
        return new self("Archive [{$archivePath}] contains unsafe entry [{$entryName}]: symlink entries are not allowed.");
    }

    public static function invalidEntryMetadata(string $archivePath, int $index, ?Throwable $previous = null): self
    {
        return new self("Archive [{$archivePath}] has invalid metadata for entry index [{$index}].", previous: $previous);
    }

    public static function limitExceeded(
        string $archivePath,
        string $metric,
        int $actual,
        int $allowed,
        ?string $entryName = null,
        ?Throwable $previous = null,
    ): self {
        $entry = $entryName === null ? '' : " for entry [{$entryName}]";

        return new self(
            "Archive [{$archivePath}] exceeds {$metric}{$entry}: actual [{$actual}], allowed [{$allowed}].",
            previous: $previous,
        );
    }
}
