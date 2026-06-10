<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Unit\Application\UseCases;

use Ewk\LaravelModules\Application\Enums\AgentSkillTarget;
use Ewk\LaravelModules\Application\Support\ModuleDirectoryOperations;
use Ewk\LaravelModules\Application\Support\ModuleDirectoryPaths;
use Ewk\LaravelModules\Application\UseCases\InstallAgentSkillsUseCase;
use Ewk\LaravelModules\Exceptions\AgentSkillsSourceException;
use Ewk\LaravelModules\Support\LocalFilesystem;
use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(InstallAgentSkillsUseCase::class)]
#[Group('lifecycle')]
final class InstallAgentSkillsUseCaseTest extends TestCase
{
    private Filesystem $filesystem;

    private string $tempDir;

    private string $sourcePath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->filesystem = new Filesystem();
        $this->tempDir = sys_get_temp_dir() . '/agent_skills_test_' . uniqid();
        $this->sourcePath = $this->tempDir . '/package/resources/ai/skills';
        $this->filesystem->makeDirectory($this->tempDir . '/host', 0755, true);
    }

    protected function tearDown(): void
    {
        $this->filesystem->deleteDirectory($this->tempDir);
        parent::tearDown();
    }

    #[Test]
    public function installsAllBundledSkillsIntoEveryRequestedTarget(): void
    {
        $this->createBundledSkill('laravel-modules-architecture');
        $this->createBundledSkill('laravel-modules-create-module');
        $useCase = $this->makeUseCase();

        $result = $useCase->execute([AgentSkillTarget::Claude, AgentSkillTarget::Agents]);

        self::assertSame(['laravel-modules-architecture', 'laravel-modules-create-module'], $result->skills);
        self::assertSame([AgentSkillTarget::Claude, AgentSkillTarget::Agents], $result->targets);

        foreach (['.claude/skills', '.agents/skills'] as $directory) {
            self::assertFileExists($this->hostPath("{$directory}/laravel-modules-architecture/SKILL.md"));
            self::assertFileExists($this->hostPath("{$directory}/laravel-modules-create-module/SKILL.md"));
        }

        self::assertDirectoryDoesNotExist($this->hostPath('.codex/skills'));
    }

    #[Test]
    public function throwsWhenSourceDirectoryIsMissing(): void
    {
        $useCase = $this->makeUseCase();

        $this->expectException(AgentSkillsSourceException::class);
        $this->expectExceptionMessage('does not exist');

        $useCase->execute([AgentSkillTarget::Claude]);
    }

    #[Test]
    public function throwsWhenSourceDirectoryContainsNoSkills(): void
    {
        $this->filesystem->makeDirectory($this->sourcePath, 0755, true);
        $useCase = $this->makeUseCase();

        $this->expectException(AgentSkillsSourceException::class);
        $this->expectExceptionMessage('contains no skills');

        $useCase->execute([AgentSkillTarget::Claude]);
    }

    #[Test]
    public function rerunReplacesPreviouslyInstalledSkillExactly(): void
    {
        $this->createBundledSkill('laravel-modules-lifecycle', content: '# v2');
        $installedDir = $this->hostPath('.claude/skills/laravel-modules-lifecycle');
        $this->filesystem->makeDirectory($installedDir, 0755, true);
        $this->filesystem->put($installedDir . '/SKILL.md', '# v1');
        $this->filesystem->put($installedDir . '/stale-reference.md', 'removed upstream');

        $this->makeUseCase()->execute([AgentSkillTarget::Claude]);

        self::assertSame('# v2', file_get_contents($installedDir . '/SKILL.md'));
        self::assertFileDoesNotExist($installedDir . '/stale-reference.md');
    }

    private function makeUseCase(): InstallAgentSkillsUseCase
    {
        $paths = new ModuleDirectoryPaths(
            directories: ['app/Modules'],
            basePath: $this->tempDir . '/host',
            appPath: $this->tempDir . '/host/app',
            configuredBackupRoot: $this->tempDir . '/host/storage/app/module-backups',
        );

        return new InstallAgentSkillsUseCase(
            new ModuleDirectoryOperations(new LocalFilesystem($this->filesystem), $paths),
            skillsSourcePath: $this->sourcePath,
            basePath: $this->tempDir . '/host',
        );
    }

    private function createBundledSkill(string $name, string $content = '# Skill'): void
    {
        $this->filesystem->makeDirectory("{$this->sourcePath}/{$name}", 0755, true);
        $this->filesystem->put("{$this->sourcePath}/{$name}/SKILL.md", $content);
    }

    private function hostPath(string $relative): string
    {
        return $this->tempDir . '/host/' . $relative;
    }
}
