<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Application\Enums;

use InvalidArgumentException;

/**
 * A target AI agent the bundled skills can be installed for.
 *
 * Selected through `modules:ai-install --agent=` or the interactive
 * multiselect, each case maps to the host-application directory the agent
 * reads its skills from. The `agents` case covers the cross-agent
 * `.agents/skills/` convention adopted by Codex and a growing list of agents.
 */
enum AgentSkillTarget: string
{
    case Claude = 'claude';
    case Codex = 'codex';
    case Agents = 'agents';

    /**
     * Base-relative skills directory for this agent.
     */
    public function directory(): string
    {
        return match ($this) {
            self::Claude => '.claude/skills',
            self::Codex => '.codex/skills',
            self::Agents => '.agents/skills',
        };
    }

    /**
     * Human-readable label for the interactive multiselect prompt.
     */
    public function label(): string
    {
        return match ($this) {
            self::Claude => 'Claude Code (.claude/skills)',
            self::Codex => 'Codex (.codex/skills)',
            self::Agents => 'Universal agents directory (.agents/skills)',
        };
    }

    /**
     * Build a validated target list from a raw comma-separated option value.
     *
     * Unknown or duplicated tokens fail fast before any filesystem work begins;
     * an empty (or whitespace-only) string yields an empty selection.
     *
     * @return array<int, self>
     */
    public static function fromOptionValue(string $raw): array
    {
        $tokens = array_filter(
            array_map(trim(...), explode(',', $raw)),
            static fn(string $token): bool => $token !== '',
        );

        return self::fromValues(array_values($tokens));
    }

    /**
     * Validate an already-tokenised list of target values (CLI tokens or the
     * values returned by the interactive multiselect).
     *
     * @param array<int, string> $values
     *
     * @return array<int, self>
     */
    public static function fromValues(array $values): array
    {
        $targets = [];

        foreach ($values as $value) {
            $target = self::tryFrom($value);

            if ($target === null) {
                throw new InvalidArgumentException(\sprintf(
                    'Unknown agent target [%s]; allowed values: %s.',
                    $value,
                    self::allowedValuesList(),
                ));
            }

            if (\in_array($target, $targets, true)) {
                throw new InvalidArgumentException(\sprintf('Duplicate agent target [%s].', $value));
            }

            $targets[] = $target;
        }

        return $targets;
    }

    public static function allowedValuesList(): string
    {
        return implode(', ', array_map(static fn(self $case): string => $case->value, self::cases()));
    }
}
