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
            $this->assertSafeEntries($zip, $zipPath);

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

    private function assertSafeEntries(ZipArchive $zip, string $zipPath): void
    {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = $zip->getNameIndex($i);

            if ($entryName === false) {
                continue;
            }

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
