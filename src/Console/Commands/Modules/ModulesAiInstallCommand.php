<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Console\Commands\Modules;

use Ewk\LaravelModules\Application\Enums\AgentSkillTarget;
use Ewk\LaravelModules\Application\UseCases\InstallAgentSkillsUseCase;
use Ewk\LaravelModules\Contracts\ModuleExceptionInterface;
use Illuminate\Console\Command;
use InvalidArgumentException;

use function Laravel\Prompts\multiselect;

final class ModulesAiInstallCommand extends Command
{
    protected $signature = 'modules:ai-install
        {--agent=* : Target agents (claude, codex, agents)}';

    protected $description = 'Install bundled AI agent skills into the host application';

    public function handle(InstallAgentSkillsUseCase $useCase): int
    {
        try {
            $targets = $this->resolveTargets();
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        try {
            $result = $useCase->execute($targets);
        } catch (ModuleExceptionInterface $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info(\sprintf(
            'Installed %d agent skill(s) for %d target(s).',
            \count($result->skills),
            \count($result->targets),
        ));

        foreach ($result->targets as $target) {
            $this->components->twoColumnDetail($target->label(), $target->directory());
        }

        $this->components->bulletList($result->skills);

        return self::SUCCESS;
    }

    /**
     * Resolve the target selection.
     *
     * `--agent` values are validated fail-fast. Without `--agent`, an
     * interactive run prompts via a multiselect with every agent preselected,
     * while a non-interactive run installs for all agents. An invalid `--agent`
     * value raises an {@see InvalidArgumentException}, which `handle()` turns
     * into a clean failure.
     *
     * @return array<int, AgentSkillTarget>
     *
     * @throws InvalidArgumentException on an invalid `--agent` value
     */
    private function resolveTargets(): array
    {
        /** @var array<int, string> $agents */
        $agents = $this->option('agent');

        if ($agents !== []) {
            return AgentSkillTarget::fromValues($agents);
        }

        if ($this->input->isInteractive()) {
            return $this->promptForTargets();
        }

        return AgentSkillTarget::cases();
    }

    /**
     * @return array<int, AgentSkillTarget>
     */
    private function promptForTargets(): array
    {
        $options = [];

        foreach (AgentSkillTarget::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        /** @var array<int, int|string> $selected */
        $selected = multiselect(
            label: 'Which agents should receive the skills?',
            options: $options,
            default: array_keys($options),
            required: true,
        );

        return AgentSkillTarget::fromValues(array_map(static fn(int|string $value): string => (string) $value, $selected));
    }
}
