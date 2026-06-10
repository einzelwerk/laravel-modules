<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Application\UseCases;

use Ewk\LaravelModules\Application\DTOs\InstallAgentSkillsResult;
use Ewk\LaravelModules\Application\Enums\AgentSkillTarget;
use Ewk\LaravelModules\Application\Support\ModuleDirectoryOperations;
use Ewk\LaravelModules\Exceptions\AgentSkillsSourceException;

/**
 * Copies the package's bundled Agent Skills into the per-agent skill
 * directories of the host application (`.claude/skills`, `.codex/skills`,
 * `.agents/skills`).
 *
 * A re-run replaces previously installed skill directories — bundled skills
 * are namespaced (`laravel-modules-*`) package artifacts, not user data.
 * Anything else inside the target directories is left untouched.
 */
final readonly class InstallAgentSkillsUseCase
{
    public function __construct(
        private ModuleDirectoryOperations $directories,
        private string $skillsSourcePath,
        private string $basePath,
    ) {}

    /**
     * @param array<int, AgentSkillTarget> $targets
     */
    public function execute(array $targets): InstallAgentSkillsResult
    {
        $skillPaths = $this->skillSourceDirectories();

        foreach ($targets as $target) {
            foreach ($skillPaths as $skillPath) {
                $this->installSkill($skillPath, $target);
            }
        }

        return new InstallAgentSkillsResult(
            skills: array_map(basename(...), $skillPaths),
            targets: $targets,
        );
    }

    /**
     * Bundled skill directories in deterministic (sorted) order.
     *
     * @return list<string>
     */
    private function skillSourceDirectories(): array
    {
        if (! $this->directories->exists($this->skillsSourcePath)) {
            throw AgentSkillsSourceException::missingSource($this->skillsSourcePath);
        }

        $paths = $this->directories->childDirectories($this->skillsSourcePath);

        if ($paths === []) {
            throw AgentSkillsSourceException::emptySource($this->skillsSourcePath);
        }

        sort($paths);

        return $paths;
    }

    private function installSkill(string $skillPath, AgentSkillTarget $target): void
    {
        $targetPath = $this->basePath . '/' . $target->directory() . '/' . basename($skillPath);

        // Delete-then-copy keeps the installed skill an exact mirror of the
        // bundled one; plain copy would leave files removed upstream behind.
        if ($this->directories->exists($targetPath)) {
            $this->directories->deleteDirectory($targetPath);
        }

        $this->directories->copyDirectory($skillPath, $targetPath);
    }
}
