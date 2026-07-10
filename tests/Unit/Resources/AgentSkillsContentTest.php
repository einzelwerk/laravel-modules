<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Unit\Resources;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Guards the contract of the bundled Agent Skills: every directory under
 * resources/ai/skills/ is a namespaced skill whose SKILL.md carries valid
 * YAML frontmatter with `name` matching the directory. The installer copies
 * these directories verbatim, so a malformed skill would ship to every host.
 */
#[Group('resources')]
final class AgentSkillsContentTest extends TestCase
{
    private const string SKILL_PREFIX = 'laravel-modules-';

    #[Test]
    public function bundledSkillsDirectoryIsNotEmpty(): void
    {
        self::assertNotEmpty($this->skillDirectories());
    }

    #[Test]
    public function everySkillDirectoryIsNamespacedAndContainsSkillFile(): void
    {
        foreach ($this->skillDirectories() as $directory) {
            $name = basename($directory);

            self::assertStringStartsWith(
                self::SKILL_PREFIX,
                $name,
                "Skill directory [{$name}] must use the [" . self::SKILL_PREFIX . '] namespace prefix.',
            );
            self::assertFileExists("{$directory}/SKILL.md", "Skill [{$name}] must contain a SKILL.md file.");
        }
    }

    #[Test]
    public function everySkillFileCarriesValidFrontmatterMatchingItsDirectory(): void
    {
        foreach ($this->skillDirectories() as $directory) {
            $name = basename($directory);
            $frontmatter = $this->parseFrontmatter("{$directory}/SKILL.md", $name);

            self::assertArrayHasKey('name', $frontmatter, "Skill [{$name}] frontmatter must define [name].");
            self::assertSame(
                $name,
                $frontmatter['name'],
                "Skill [{$name}] frontmatter [name] must match its directory name.",
            );

            self::assertArrayHasKey('description', $frontmatter, "Skill [{$name}] frontmatter must define [description].");
            self::assertNotSame('', trim($frontmatter['description']), "Skill [{$name}] description must not be empty.");
        }
    }

    #[Test]
    public function bundledSkillsTrackCriticalRuntimeBoundaries(): void
    {
        $expectations = [
            'laravel-modules-create-module' => [
                '`MoonShine/Resources/`, `MoonShine/Pages/`',
                'enabled modules',
            ],
            'laravel-modules-architecture' => [
                'it does not require every host application',
                'recommended house style, not a loader requirement',
            ],
            'laravel-modules-feature-toggles' => [
                'If neither exists, `FeatureNotFoundException` is thrown.',
                'neither cache rebuild nor `octane:reload`',
            ],
            'laravel-modules-lifecycle' => [
                'optional MoonShine UI delegates enable, disable, and',
                'Under Octane, always run `php artisan octane:reload`',
            ],
            'laravel-modules-extend-loader-pipeline' => [
                '`LoaderInterface::load()`',
                'ModuleLoaderServiceProvider::LOADER_TAG',
                'continues with other loaders and modules',
            ],
        ];

        foreach ($expectations as $skill => $needles) {
            $path = $this->skillPath($skill);
            $content = file_get_contents($path);
            self::assertNotFalse($content);
            $normalized = preg_replace('/\s+/', ' ', $content);
            self::assertNotNull($normalized);

            foreach ($needles as $needle) {
                self::assertStringContainsString(
                    $needle,
                    $normalized,
                    "Bundled skill [{$skill}] must document the runtime boundary [{$needle}].",
                );
            }
        }
    }

    /**
     * @return list<string>
     */
    private function skillDirectories(): array
    {
        $skillsRoot = \dirname(__DIR__, 3) . '/resources/ai/skills';
        self::assertDirectoryExists($skillsRoot);

        $entries = glob($skillsRoot . '/*', GLOB_ONLYDIR);
        self::assertNotFalse($entries);

        sort($entries);

        return $entries;
    }

    private function skillPath(string $skill): string
    {
        return \dirname(__DIR__, 3) . "/resources/ai/skills/{$skill}/SKILL.md";
    }

    /**
     * Minimal YAML frontmatter parser: a leading `---` block of flat
     * `key: value` pairs, as defined by the Agent Skills format.
     *
     * @return array<string, string>
     */
    private function parseFrontmatter(string $path, string $skillName): array
    {
        $content = file_get_contents($path);
        self::assertNotFalse($content);

        $matched = preg_match('/\A---\R(.*?)\R---\R/s', $content, $matches);
        self::assertSame(1, $matched, "Skill [{$skillName}] SKILL.md must start with a YAML frontmatter block.");

        $frontmatter = [];

        foreach (preg_split('/\R/', $matches[1]) ?: [] as $line) {
            if (preg_match('/^([a-z][a-z0-9_-]*):\s*(.*)$/', $line, $pair) === 1) {
                $frontmatter[$pair[1]] = trim($pair[2]);
            }
        }

        return $frontmatter;
    }
}
