<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Application\DTOs;

use Ewk\LaravelModules\Application\Enums\AgentSkillTarget;

final readonly class InstallAgentSkillsResult
{
    /**
     * @param array<int, string>           $skills  installed skill names, e.g. "laravel-modules-create-module"
     * @param array<int, AgentSkillTarget> $targets agent targets the skills were installed for
     */
    public function __construct(
        public array $skills,
        public array $targets,
    ) {}
}
