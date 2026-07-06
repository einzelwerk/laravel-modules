<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Application\Support;

use Ewk\LaravelModules\Exceptions\DirectoryOperationException;
use Ewk\LaravelModules\Support\LocalFilesystem;
use Ewk\LaravelModules\Support\ModulePermissions;
use Throwable;

final readonly class ModuleDirectoryOperations
{
    public function __construct(
        private LocalFilesystem $filesystem,
        private ModuleDirectoryPaths $paths,
    ) {}

    public function exists(string $path): bool
    {
        return $this->filesystem->isDirectory($path);
    }

    /**
     * Direct child directories of the given path, as absolute paths.
     *
     * @return list<string>
     */
    public function childDirectories(string $path): array
    {
        return $this->filesystem->directories($path);
    }

    public function copyDirectory(string $source, string $target): void
    {
        if (! $this->filesystem->copyDirectory($source, $target)) {
            throw DirectoryOperationException::forPath($source, "failed to copy directory to [{$target}].");
        }
    }

    public function replaceDirectoryWithBackup(string $existingPath, string $replacementPath, string $moduleName): string
    {
        $backupPath = $this->paths->backupPath($moduleName);
        $this->ensureBackupRootExists($backupPath);

        if (! $this->filesystem->moveDirectory($existingPath, $backupPath)) {
            throw DirectoryOperationException::forPath($existingPath, "failed to move target to backup [{$backupPath}].");
        }

        if (! $this->filesystem->copyDirectory($replacementPath, $existingPath)) {
            $this->restoreBackup($backupPath, $existingPath);

            throw DirectoryOperationException::forPath($replacementPath, "failed to copy source to target [{$existingPath}], restored from backup.");
        }

        return $backupPath;
    }

    public function restoreBackup(string $backupPath, string $targetPath): void
    {
        if ($this->filesystem->isDirectory($targetPath)) {
            try {
                $this->filesystem->deleteDirectory($targetPath);
            } catch (Throwable $e) {
                throw DirectoryOperationException::forPath(
                    $targetPath,
                    "failed to remove target before restore. Backup remains at [{$backupPath}].",
                    $e,
                );
            }
        }

        if (! $this->filesystem->moveDirectory($backupPath, $targetPath)) {
            throw DirectoryOperationException::forPath(
                $backupPath,
                "CRITICAL: failed to restore backup to [{$targetPath}]. Backup remains at [{$backupPath}].",
            );
        }
    }

    public function moveToBackup(string $target, string $moduleName): string
    {
        $backupPath = $this->paths->backupPath($moduleName);
        $this->ensureBackupRootExists($backupPath);

        if (! $this->filesystem->moveDirectory($target, $backupPath)) {
            throw DirectoryOperationException::forPath($target, "failed to move directory to backup [{$backupPath}].");
        }

        return $backupPath;
    }

    public function deleteDirectory(string $target): void
    {
        if (! $this->filesystem->deleteDirectory($target)) {
            throw DirectoryOperationException::forPath($target, 'failed to delete directory.');
        }
    }

    /**
     * Try-then-verify: the framework's deleteDirectory() returns true even when
     * the underlying rmdir fails, so the only trustworthy signal is whether the
     * directory is actually gone afterwards.
     */
    public function tryDeleteDirectory(string $path): bool
    {
        $this->filesystem->deleteDirectory($path);

        return ! $this->filesystem->isDirectory($path);
    }

    private function ensureBackupRootExists(string $backupPath): void
    {
        $backupRoot = \dirname($backupPath);

        if (! $this->filesystem->isDirectory($backupRoot) && ! $this->filesystem->makeDirectory($backupRoot, ModulePermissions::DIRECTORY, true)) {
            throw DirectoryOperationException::forPath($backupRoot, 'backup directory could not be created.');
        }
    }
}
