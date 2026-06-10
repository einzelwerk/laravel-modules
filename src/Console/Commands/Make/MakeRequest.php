<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Console\Commands\Make;

use Ewk\LaravelModules\Console\Concerns\ModuleAwareGenerator;
use Ewk\LaravelModules\Support\ModuleSegment;
use Illuminate\Foundation\Console\RequestMakeCommand;

final class MakeRequest extends RequestMakeCommand
{
    use ModuleAwareGenerator;

    protected function moduleSubNamespace(): string
    {
        return ModuleSegment::Requests->namespaceSegment();
    }
}
