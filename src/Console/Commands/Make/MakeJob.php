<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Console\Commands\Make;

use Ewk\LaravelModules\Console\Concerns\ModuleAwareGenerator;
use Illuminate\Foundation\Console\JobMakeCommand;

final class MakeJob extends JobMakeCommand
{
    use ModuleAwareGenerator;

    protected function moduleSubNamespace(): string
    {
        return 'Jobs';
    }
}
