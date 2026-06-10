<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Console\Commands\Make;

use Ewk\LaravelModules\Console\Concerns\ModuleAwareGenerator;
use Illuminate\Foundation\Console\ResourceMakeCommand;

final class MakeResource extends ResourceMakeCommand
{
    use ModuleAwareGenerator;

    protected function moduleSubNamespace(): string
    {
        return 'Http\\Resources';
    }
}
