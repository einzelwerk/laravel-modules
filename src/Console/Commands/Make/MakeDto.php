<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Console\Commands\Make;

use Ewk\LaravelModules\Console\Concerns\ArchitecturalGenerator;
use Ewk\LaravelModules\Console\Concerns\ModuleAwareGenerator;
use Ewk\LaravelModules\Support\ModuleLayer;
use Illuminate\Console\GeneratorCommand;

final class MakeDto extends GeneratorCommand
{
    use ModuleAwareGenerator;
    use ArchitecturalGenerator {
        ArchitecturalGenerator::getDefaultNamespace insteadof ModuleAwareGenerator;
    }

    protected $name = 'make:dto';

    protected $description = 'Create a new data transfer object';

    protected $type = 'DTO';

    protected function moduleSubNamespace(): string
    {
        return ModuleLayer::Dtos->namespaceSegment();
    }

    protected function classSuffix(): string
    {
        return 'Dto';
    }

    protected function stubName(): string
    {
        return 'dto.stub';
    }
}
