<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Console\Commands\Make;

use Ewk\LaravelModules\Console\Concerns\ModuleAwareGenerator;
use Ewk\LaravelModules\Support\ModuleSegment;
use Illuminate\Foundation\Console\ObserverMakeCommand;

final class MakeObserver extends ObserverMakeCommand
{
    use ModuleAwareGenerator;

    protected function moduleSubNamespace(): string
    {
        return ModuleSegment::Observers->namespaceSegment();
    }
}
