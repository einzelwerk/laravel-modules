<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Support;

use Ewk\LaravelModules\Exceptions\AtomicWriteException;
use Throwable;

final readonly class AtomicFileWriter
{
    public function __construct(private FileLock $locks = new FileLock()) {}

    public function write(string $path, string $contents): void
    {
        try {
            $this->locks->synchronized(
                'atomic-write:' . PathNormalizer::normalize($path),
                fn(): null => $this->writeUnlocked($path, $contents),
            );
        } catch (AtomicWriteException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw AtomicWriteException::forPath($path, $exception->getMessage(), $exception);
        }
    }

    private function writeUnlocked(string $path, string $contents): null
    {
        $directory = \dirname($path);

        if (! is_dir($directory) && ! mkdir($directory, ModulePermissions::DIRECTORY, true) && ! is_dir($directory)) {
            throw AtomicWriteException::forPath($path, "directory [{$directory}] could not be created.");
        }

        $temporaryPath = null;

        try {
            $temporaryPath = $this->temporaryPath($directory, $path);
            $this->writeTemporaryFile($temporaryPath, $contents, $path);

            if (is_file($path)) {
                $permissions = fileperms($path);
                if ($permissions !== false) {
                    chmod($temporaryPath, $permissions & 0777);
                }
            }

            if (is_dir($path) || ! rename($temporaryPath, $path)) {
                throw AtomicWriteException::forPath($path, 'temporary file could not be renamed atomically.');
            }

            $temporaryPath = null;

            return null;
        } catch (AtomicWriteException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw AtomicWriteException::forPath($path, $exception->getMessage(), $exception);
        } finally {
            if ($temporaryPath !== null && is_file($temporaryPath)) {
                @unlink($temporaryPath);
            }
        }
    }

    private function temporaryPath(string $directory, string $path): string
    {
        $temporaryPath = tempnam($directory, basename($path) . '.tmp.');

        if ($temporaryPath === false) {
            throw AtomicWriteException::forPath($path, 'temporary file could not be created.');
        }

        return $temporaryPath;
    }

    private function writeTemporaryFile(string $temporaryPath, string $contents, string $targetPath): void
    {
        $handle = fopen($temporaryPath, 'wb');

        if ($handle === false) {
            throw AtomicWriteException::forPath($targetPath, 'temporary file could not be opened.');
        }

        try {
            $bytesWritten = fwrite($handle, $contents);
            if ($bytesWritten === false || $bytesWritten !== \strlen($contents)) {
                throw AtomicWriteException::forPath($targetPath, 'temporary file write was incomplete.');
            }

            if (! fflush($handle)) {
                throw AtomicWriteException::forPath($targetPath, 'temporary file could not be flushed.');
            }
        } finally {
            fclose($handle);
        }
    }
}
