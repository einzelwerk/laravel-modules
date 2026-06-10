<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Feature\Commands;

use Ewk\LaravelModules\Application\Support\ModuleDirectoryOperations;
use Ewk\LaravelModules\Application\Support\ModuleDirectoryPaths;
use Ewk\LaravelModules\Application\UseCases\InstallAgentSkillsUseCase;
use Ewk\LaravelModules\Console\Commands\Modules\ModulesAiInstallCommand;
use Ewk\LaravelModules\Support\LocalFilesystem;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Testing\PendingCommand;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

#[Group('feature')]
final class ModulesAiInstallCommandTest extends TestCase
{
    private Filesystem $filesystem;

    private string $tempDir;

    private string $sourcePath;

    private string $hostDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->filesystem = new Filesystem();
        $this->tempDir = sys_get_temp_dir() . '/ai_install_cmd_' . bin2hex(random_bytes(6));
        $this->sourcePath = $this->tempDir . '/package/resources/ai/skills';
        $this->hostDir = $this->tempDir . '/host';
        $this->filesystem->makeDirectory($this->hostDir, 0755, true);

        $this->createBundledSkill('laravel-modules-architecture');
        $this->createBundledSkill('laravel-modules-lifecycle');

        $this->app->instance(InstallAgentSkillsUseCase::class, $this->makeUseCase());
        $this->app->make(Kernel::class)->registerCommand($this->app->make(ModulesAiInstallCommand::class));
    }

    protected function tearDown(): void
    {
        $this->filesystem->deleteDirectory($this->tempDir);
        parent::tearDown();
    }

    #[Test]
    public function installsForAllAgentsWhenRunNonInteractively(): void
    {
        $this->artisanCommand('modules:ai-install --no-interaction')
            ->assertSuccessful()
            ->expectsOutputToContain('Installed 2 agent skill(s) for 3 target(s).');

        foreach (['.claude/skills', '.codex/skills', '.agents/skills'] as $directory) {
            self::assertFileExists("{$this->hostDir}/{$directory}/laravel-modules-architecture/SKILL.md");
            self::assertFileExists("{$this->hostDir}/{$directory}/laravel-modules-lifecycle/SKILL.md");
        }
    }

    #[Test]
    public function agentOptionLimitsInstallationToSelectedTarget(): void
    {
        $this->artisanCommand('modules:ai-install --agent=claude')
            ->assertSuccessful()
            ->expectsOutputToContain('Installed 2 agent skill(s) for 1 target(s).');

        self::assertFileExists("{$this->hostDir}/.claude/skills/laravel-modules-architecture/SKILL.md");
        self::assertDirectoryDoesNotExist("{$this->hostDir}/.codex/skills");
        self::assertDirectoryDoesNotExist("{$this->hostDir}/.agents/skills");
    }

    #[Test]
    public function invalidAgentFailsWithExplicitError(): void
    {
        $this->artisanCommand('modules:ai-install --agent=cursor')
            ->assertFailed()
            ->expectsOutputToContain('Unknown agent target [cursor]');

        self::assertDirectoryDoesNotExist("{$this->hostDir}/.claude/skills");
    }

    #[Test]
    public function rerunIsIdempotent(): void
    {
        $this->artisanCommand('modules:ai-install --agent=agents')->assertSuccessful();

        $skillFile = "{$this->hostDir}/.agents/skills/laravel-modules-architecture/SKILL.md";
        self::assertFileExists($skillFile);

        $this->artisanCommand('modules:ai-install --agent=agents')
            ->assertSuccessful()
            ->expectsOutputToContain('Installed 2 agent skill(s) for 1 target(s).');

        self::assertFileExists($skillFile);
    }

    private function makeUseCase(): InstallAgentSkillsUseCase
    {
        $paths = new ModuleDirectoryPaths(
            directories: ['app/Modules'],
            basePath: $this->hostDir,
            appPath: $this->hostDir . '/app',
            configuredBackupRoot: $this->hostDir . '/storage/app/module-backups',
        );

        return new InstallAgentSkillsUseCase(
            new ModuleDirectoryOperations(new LocalFilesystem($this->filesystem), $paths),
            skillsSourcePath: $this->sourcePath,
            basePath: $this->hostDir,
        );
    }

    private function createBundledSkill(string $name): void
    {
        $this->filesystem->makeDirectory("{$this->sourcePath}/{$name}", 0755, true);
        $this->filesystem->put("{$this->sourcePath}/{$name}/SKILL.md", "---\nname: {$name}\ndescription: test\n---\n");
    }

    private function artisanCommand(string $command): PendingCommand
    {
        $result = $this->artisan($command);
        \assert($result instanceof PendingCommand);

        return $result;
    }
}
