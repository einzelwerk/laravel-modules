<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Console\Commands\Make;

use Ewk\LaravelModules\Console\Concerns\ArchitecturalGenerator;
use Ewk\LaravelModules\Console\Concerns\ModuleAwareGenerator;
use Ewk\LaravelModules\Support\ModuleLayer;
use Illuminate\Console\GeneratorCommand;

final class MakeQuery extends GeneratorCommand
{
    use ModuleAwareGenerator;
    use ArchitecturalGenerator {
        ArchitecturalGenerator::getDefaultNamespace insteadof ModuleAwareGenerator;
    }

    protected $name = 'make:query';

    protected $description = 'Create a new query class';

    protected $type = 'Query';

    protected function moduleSubNamespace(): string
    {
        return ModuleLayer::Queries->namespaceSegment();
    }

    protected function classSuffix(): string
    {
        return 'Query';
    }

    protected function stubName(): string
    {
        return 'query.stub';
    }
}
