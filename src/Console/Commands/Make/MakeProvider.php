<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Console\Commands\Make;

use Ewk\LaravelModules\Console\Concerns\ModuleAwareGenerator;
use Illuminate\Foundation\Console\ProviderMakeCommand;

final class MakeProvider extends ProviderMakeCommand
{
    use ModuleAwareGenerator;

    protected function moduleSubNamespace(): string
    {
        return 'Providers';
    }
}
