<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Console\Commands\Make;

use Ewk\LaravelModules\Console\Concerns\ArchitecturalGenerator;
use Ewk\LaravelModules\Console\Concerns\ModuleAwareGenerator;
use Ewk\LaravelModules\Support\ModuleLayer;
use Illuminate\Console\GeneratorCommand;

final class MakeAction extends GeneratorCommand
{
    use ModuleAwareGenerator;
    use ArchitecturalGenerator {
        ArchitecturalGenerator::getDefaultNamespace insteadof ModuleAwareGenerator;
    }

    protected $name = 'make:action';

    protected $description = 'Create a new action class';

    protected $type = 'Action';

    protected function moduleSubNamespace(): string
    {
        return ModuleLayer::Actions->namespaceSegment();
    }

    protected function classSuffix(): string
    {
        return 'Action';
    }

    protected function stubName(): string
    {
        return 'action.stub';
    }
}
