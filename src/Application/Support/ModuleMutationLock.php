<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Application\Support;

use Ewk\LaravelModules\Exceptions\FileLockException;
use Ewk\LaravelModules\Exceptions\ModuleMutationLockedException;
use Ewk\LaravelModules\Support\FileLock;

final readonly class ModuleMutationLock
{
    private const string REGISTRY_KEY = 'module-operation:registry';

    public function __construct(private FileLock $locks = new FileLock()) {}

    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function runLifecycle(string $moduleName, callable $callback): mixed
    {
        return $this->runLocked(
            "lifecycle:{$moduleName}",
            fn(): mixed => $this->locks->trySynchronized("module-operation:{$moduleName}", $callback),
        );
    }

    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function runFeatureWrite(string $moduleName, callable $callback): mixed
    {
        return $this->runLocked(
            "feature-write:{$moduleName}",
            fn(): mixed => $this->locks->trySynchronized("module-operation:{$moduleName}", $callback),
            registry: false,
        );
    }

    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function runRegistryOperation(callable $callback): mixed
    {
        return $this->runLocked('registry', $callback);
    }

    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    private function runLocked(string $operation, callable $callback, bool $registry = true): mixed
    {
        try {
            if (! $registry) {
                return $callback();
            }

            return $this->locks->trySynchronized(self::REGISTRY_KEY, $callback);
        } catch (FileLockException $exception) {
            if (! $exception->isContention()) {
                throw $exception;
            }

            throw ModuleMutationLockedException::forOperation($operation, $exception);
        }
    }
}
