<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Support;

use Ewk\LaravelModules\Exceptions\ModuleArchiveException;
use Throwable;
use ZipArchive;

final readonly class ZipExtractor
{
    private const int UNIX_FILE_TYPE_MASK = 0170000;

    private const int UNIX_SYMLINK_TYPE = 0120000;

    public function __construct(
        private LocalFilesystem $filesystem,
        private ArchiveExtractionLimits $limits = new ArchiveExtractionLimits(),
    ) {}

    public function extract(string $zipPath, string $targetDir): void
    {
        $this->assertExtensionLoaded();

        $zip = new ZipArchive();
        $result = $zip->open($zipPath);

        if ($result !== true) {
            throw ModuleArchiveException::forPath($zipPath, "failed to open archive (error code: {$result}).");
        }

        try {
            $this->assertSafeEntriesAndLimits($zip, $zipPath);

            if (! $this->filesystem->isDirectory($targetDir) && ! $this->filesystem->makeDirectory($targetDir, ModulePermissions::DIRECTORY, true)) {
                throw ModuleArchiveException::forPath($zipPath, "failed to create target directory [{$targetDir}].");
            }

            if (! $zip->extractTo($targetDir)) {
                throw ModuleArchiveException::forPath($zipPath, "failed to extract archive to [{$targetDir}].");
            }
        } finally {
            $zip->close();
        }
    }

    public function extractToTemp(string $zipPath): string
    {
        $tempDir = sys_get_temp_dir() . '/module_zip_' . bin2hex(random_bytes(8));

        try {
            $this->extract($zipPath, $tempDir);
        } catch (Throwable $e) {
            try {
                $this->filesystem->deleteDirectory($tempDir);
            } catch (Throwable) {
            }

            throw $e;
        }

        return $tempDir;
    }

    private function assertExtensionLoaded(): void
    {
        if (! \extension_loaded('zip')) {
            throw ModuleArchiveException::extensionMissing();
        }
    }

    private function assertSafeEntriesAndLimits(ZipArchive $zip, string $zipPath): void
    {
        if ($zip->numFiles > $this->limits->maxEntries) {
            throw ModuleArchiveException::limitExceeded(
                $zipPath,
                'entry count',
                $zip->numFiles,
                $this->limits->maxEntries,
            );
        }

        $totalSize = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            [$entryName, $size, $compressedSize] = $this->entryStatistics(
                $zip->statIndex($i),
                $zipPath,
                $i,
            );

            $this->assertEntryLimits($zipPath, $entryName, $size, $compressedSize, $totalSize);
            $totalSize += $size;

            $normalized = str_replace('\\', '/', $entryName);

            if (
                str_contains($entryName, "\0")
                || str_contains($normalized, '../')
                || str_starts_with($normalized, '/')
                || preg_match('/^[A-Za-z]:/', $normalized) === 1
            ) {
                throw ModuleArchiveException::zipSlip($zipPath, $entryName);
            }

            if ($this->isSymlinkEntry($zip, $i)) {
                throw ModuleArchiveException::symlinkEntry($zipPath, $entryName);
            }
        }
    }

    /**
     * @return array{string, int, int}
     */
    private function entryStatistics(mixed $statistics, string $zipPath, int $index): array
    {
        if (! \is_array($statistics)) {
            throw ModuleArchiveException::invalidEntryMetadata($zipPath, $index);
        }

        $entryName = $statistics['name'] ?? null;
        $size = $statistics['size'] ?? null;
        $compressedSize = $statistics['comp_size'] ?? null;

        if (! \is_string($entryName) || ! \is_int($size) || $size < 0 || ! \is_int($compressedSize) || $compressedSize < 0) {
            throw ModuleArchiveException::invalidEntryMetadata($zipPath, $index);
        }

        return [$entryName, $size, $compressedSize];
    }

    private function assertEntryLimits(
        string $zipPath,
        string $entryName,
        int $size,
        int $compressedSize,
        int $totalSize,
    ): void {
        if ($size > $this->limits->maxEntryUncompressedBytes) {
            throw ModuleArchiveException::limitExceeded(
                $zipPath,
                'entry uncompressed bytes',
                $size,
                $this->limits->maxEntryUncompressedBytes,
                $entryName,
            );
        }

        if ($totalSize > $this->limits->maxTotalUncompressedBytes - $size) {
            throw ModuleArchiveException::limitExceeded(
                $zipPath,
                'total uncompressed bytes',
                $this->saturatedSum($totalSize, $size),
                $this->limits->maxTotalUncompressedBytes,
                $entryName,
            );
        }

        if ($size === 0) {
            return;
        }

        if ($compressedSize === 0 || $this->compressionRatioExceeded($size, $compressedSize)) {
            throw ModuleArchiveException::limitExceeded(
                $zipPath,
                'compression ratio',
                $compressedSize === 0 ? PHP_INT_MAX : intdiv($size - 1, $compressedSize) + 1,
                $this->limits->maxCompressionRatio,
                $entryName,
            );
        }
    }

    private function compressionRatioExceeded(int $size, int $compressedSize): bool
    {
        if ($compressedSize > intdiv(PHP_INT_MAX, $this->limits->maxCompressionRatio)) {
            return false;
        }

        return $size > $compressedSize * $this->limits->maxCompressionRatio;
    }

    private function saturatedSum(int $left, int $right): int
    {
        if ($left > PHP_INT_MAX - $right) {
            return PHP_INT_MAX;
        }

        return $left + $right;
    }

    /**
     * A symlink entry escapes the target directory even when every entry NAME
     * is clean: `evil -> /` followed by a file entry `evil/x` writes outside
     * the extraction root. The Unix file mode lives in the high 16 bits of the
     * entry's external attributes.
     */
    private function isSymlinkEntry(ZipArchive $zip, int $index): bool
    {
        $opsys = 0;
        $attributes = 0;

        if (! $zip->getExternalAttributesIndex($index, $opsys, $attributes)) {
            return false;
        }

        // The by-ref out params are untyped for static analysis; only a Unix
        // integer attribute word carries a file mode worth inspecting.
        if ($opsys !== ZipArchive::OPSYS_UNIX || ! \is_int($attributes)) {
            return false;
        }

        return (($attributes >> 16) & self::UNIX_FILE_TYPE_MASK) === self::UNIX_SYMLINK_TYPE;
    }
}
