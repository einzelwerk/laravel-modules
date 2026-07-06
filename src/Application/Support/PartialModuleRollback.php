<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Application\Support;

use Ewk\LaravelModules\Contracts\ModuleStateRepositoryInterface;
use Throwable;

final readonly class PartialModuleRollback
{
    public function __construct(
        private ModuleDirectoryOperations $directoryOps,
        private ModuleStateRepositoryInterface $stateRepository,
    ) {}

    /**
     * @return string Human-readable rollback outcome, appended to the failure
     *                message by the calling use case. Never claims success it
     *                cannot verify: a target directory that survived deletion
     *                is reported as such, so the operator knows a retry will
     *                hit ModuleAlreadyExistsException until it is removed.
     */
    public function rollback(string $moduleName, string $targetPath): string
    {
        $note = $this->directoryOps->tryDeleteDirectory($targetPath)
            ? ' Rolled back target directory.'
            : " Target directory [{$targetPath}] could not be removed — remove it manually before retrying.";

        try {
            $this->stateRepository->delete($moduleName);
        } catch (Throwable $cleanupError) {
            $note .= ' State cleanup also failed: ' . $cleanupError->getMessage();
        }

        return $note;
    }
}
