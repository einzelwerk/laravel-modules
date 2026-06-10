<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Console\Commands\Make;

use Ewk\LaravelModules\Console\Concerns\ModuleAwareGenerator;
use Ewk\LaravelModules\Support\ModuleSegment;
use Illuminate\Foundation\Console\ConsoleMakeCommand;

final class MakeConsoleCommand extends ConsoleMakeCommand
{
    use ModuleAwareGenerator;

    protected function moduleSubNamespace(): string
    {
        return ModuleSegment::Commands->namespaceSegment();
    }
}
