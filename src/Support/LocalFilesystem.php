<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Support;

use Illuminate\Filesystem\Filesystem;

final readonly class LocalFilesystem
{
    public function __construct(
        private Filesystem $filesystem,
    ) {}

    public function exists(string $path): bool
    {
        return $this->filesystem->exists($path);
    }

    public function isFile(string $path): bool
    {
        return $this->filesystem->isFile($path);
    }

    public function isDirectory(string $path): bool
    {
        return $this->filesystem->isDirectory($path);
    }

    /**
     * @return list<string>
     */
    public function directories(string $directory): array
    {
        return array_values(array_filter(
            $this->filesystem->directories($directory),
            is_string(...),
        ));
    }

    public function get(string $path): string
    {
        return $this->filesystem->get($path);
    }

    public function hashFile(string $path, string $algorithm): string|false
    {
        return $this->filesystem->hash($path, $algorithm);
    }

    public function ensureDirectoryExists(string $path, int $mode = 0755): void
    {
        $this->filesystem->ensureDirectoryExists($path, $mode);
    }

    public function makeDirectory(string $path, int $mode = 0755, bool $recursive = false): bool
    {
        return $this->filesystem->makeDirectory($path, $mode, $recursive);
    }

    public function copyFile(string $source, string $target): bool
    {
        return $this->filesystem->copy($source, $target);
    }

    public function copyDirectory(string $source, string $target): bool
    {
        return $this->filesystem->copyDirectory($source, $target);
    }

    public function moveDirectory(string $source, string $target): bool
    {
        return $this->filesystem->moveDirectory($source, $target);
    }

    public function delete(string $path): bool
    {
        return $this->filesystem->delete($path);
    }

    public function deleteFileIfExists(string $path): bool
    {
        if ($this->filesystem->delete($path)) {
            return true;
        }

        return ! $this->filesystem->isFile($path);
    }

    public function deleteDirectory(string $path): bool
    {
        return $this->filesystem->deleteDirectory($path);
    }
}
