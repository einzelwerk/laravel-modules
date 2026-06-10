<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Console\Commands\Make;

use Ewk\LaravelModules\Console\Concerns\ModuleAwareGenerator;
use Ewk\LaravelModules\Support\ModuleSegment;
use Illuminate\Routing\Console\MiddlewareMakeCommand;

final class MakeMiddleware extends MiddlewareMakeCommand
{
    use ModuleAwareGenerator;

    protected function moduleSubNamespace(): string
    {
        return ModuleSegment::Middleware->namespaceSegment();
    }
}
