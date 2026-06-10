<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Unit\Application\Enums;

use Ewk\LaravelModules\Application\Enums\AgentSkillTarget;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AgentSkillTarget::class)]
#[Group('application')]
final class AgentSkillTargetTest extends TestCase
{
    #[Test]
    public function parsesValidCommaSeparatedValues(): void
    {
        $targets = AgentSkillTarget::fromOptionValue('claude,codex,agents');

        self::assertSame(
            [AgentSkillTarget::Claude, AgentSkillTarget::Codex, AgentSkillTarget::Agents],
            $targets,
        );
    }

    #[Test]
    public function trimsWhitespaceAroundTokens(): void
    {
        $targets = AgentSkillTarget::fromOptionValue(' claude ,  agents ');

        self::assertSame([AgentSkillTarget::Claude, AgentSkillTarget::Agents], $targets);
    }

    #[Test]
    public function emptyStringYieldsEmptySelection(): void
    {
        self::assertSame([], AgentSkillTarget::fromOptionValue(''));
        self::assertSame([], AgentSkillTarget::fromOptionValue('   '));
        self::assertSame([], AgentSkillTarget::fromOptionValue(', ,'));
    }

    #[Test]
    public function unknownValueFailsFast(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown agent target [cursor]');

        AgentSkillTarget::fromOptionValue('claude,cursor');
    }

    #[Test]
    public function duplicateValueFailsFast(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Duplicate agent target [claude]');

        AgentSkillTarget::fromOptionValue('claude,codex,claude');
    }

    #[Test]
    public function fromValuesValidatesInteractiveSelection(): void
    {
        $targets = AgentSkillTarget::fromValues(['codex', 'agents']);

        self::assertSame([AgentSkillTarget::Codex, AgentSkillTarget::Agents], $targets);
    }

    #[Test]
    public function everyCaseMapsToItsSkillsDirectory(): void
    {
        self::assertSame('.claude/skills', AgentSkillTarget::Claude->directory());
        self::assertSame('.codex/skills', AgentSkillTarget::Codex->directory());
        self::assertSame('.agents/skills', AgentSkillTarget::Agents->directory());
    }

    #[Test]
    public function everyCaseHasANonEmptyLabel(): void
    {
        foreach (AgentSkillTarget::cases() as $case) {
            self::assertNotSame('', $case->label());
        }
    }

    #[Test]
    public function allowedValuesListContainsEveryCase(): void
    {
        $list = AgentSkillTarget::allowedValuesList();

        foreach (AgentSkillTarget::cases() as $case) {
            self::assertStringContainsString($case->value, $list);
        }
    }
}
