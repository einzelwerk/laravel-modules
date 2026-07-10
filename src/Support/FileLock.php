<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Support;

use Ewk\LaravelModules\Exceptions\FileLockException;
use Throwable;

final readonly class FileLock
{
    private string $root;

    public function __construct(?string $root = null)
    {
        $this->root = $root ?? sys_get_temp_dir() . '/ewk-laravel-modules-locks';
    }

    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function synchronized(string $key, callable $callback): mixed
    {
        return $this->withLock($key, LOCK_EX, $callback);
    }

    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function trySynchronized(string $key, callable $callback): mixed
    {
        return $this->withLock($key, LOCK_EX | LOCK_NB, $callback);
    }

    public function path(string $key): string
    {
        return $this->root . '/' . hash('sha256', $key) . '.lock';
    }

    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    /**
     * @param int<0, 7> $operation
     */
    private function withLock(string $key, int $operation, callable $callback): mixed
    {
        $this->ensureRoot();

        $path = $this->path($key);
        $handle = @fopen($path, 'c');

        if ($handle === false) {
            throw FileLockException::open($path);
        }

        try {
            if (! @flock($handle, $operation)) {
                if (($operation & LOCK_NB) === LOCK_NB) {
                    throw FileLockException::contended($key);
                }

                throw FileLockException::acquire($key);
            }

            try {
                return $callback();
            } finally {
                @flock($handle, LOCK_UN);
            }
        } finally {
            fclose($handle);
        }
    }

    private function ensureRoot(): void
    {
        if (is_dir($this->root)) {
            return;
        }

        try {
            $created = @mkdir($this->root, ModulePermissions::DIRECTORY, true);
        } catch (Throwable $exception) {
            throw FileLockException::directory($this->root, $exception);
        }

        if (! $created && ! is_dir($this->root)) {
            throw FileLockException::directory($this->root);
        }
    }
}
