<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Console\Commands\Make;

use Override;
use Ewk\LaravelModules\Console\Concerns\ModuleAwareGenerator;
use Ewk\LaravelModules\Manifest\VO\Module;
use Illuminate\Foundation\Console\TestMakeCommand;
use Illuminate\Support\Str;

/**
 * Module-aware `make:test`.
 *
 * Tests live with their module under `Tests/Feature` or `Tests/Unit`. The
 * native `--pest` and `--phpunit` options select the generated test format and
 * therefore remain valid here, unlike matching-test options on other make
 * commands.
 */
final class MakeTest extends TestMakeCommand
{
    use ModuleAwareGenerator;

    protected function moduleSubNamespace(): string
    {
        return (bool) $this->option('unit') ? 'Unit' : 'Feature';
    }

    protected function moduleNamespace(Module $module): string
    {
        return $this->moduleLayout()->testsNamespace($module) . '\\' . $this->moduleSubNamespace();
    }

    protected function rejectsMatchingTestOptions(): bool
    {
        return false;
    }

    #[Override]
    protected function rootNamespace(): string
    {
        $module = $this->module();

        return $module instanceof Module
            ? $this->moduleLayout()->testsNamespace($module) . '\\'
            : parent::rootNamespace();
    }

    #[Override]
    protected function getPath($name): string
    {
        $module = $this->module();

        if (! $module instanceof Module) {
            return parent::getPath($name);
        }

        $testsNamespace = $this->moduleLayout()->testsNamespace($module) . '\\';
        $relativeClass = Str::replaceFirst($testsNamespace, '', $name);

        return $this->moduleLayout()->classFilePath($this->moduleLayout()->testsDir($module), $relativeClass);
    }
}
