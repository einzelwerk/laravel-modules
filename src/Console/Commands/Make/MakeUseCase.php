<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Console\Commands\Make;

use Ewk\LaravelModules\Console\Concerns\ArchitecturalGenerator;
use Ewk\LaravelModules\Console\Concerns\ModuleAwareGenerator;
use Ewk\LaravelModules\Support\ModuleLayer;
use Illuminate\Console\GeneratorCommand;

final class MakeUseCase extends GeneratorCommand
{
    use ModuleAwareGenerator;
    use ArchitecturalGenerator {
        ArchitecturalGenerator::getDefaultNamespace insteadof ModuleAwareGenerator;
    }

    protected $name = 'make:use-case';

    protected $description = 'Create a new use case class';

    protected $type = 'Use case';

    protected function moduleSubNamespace(): string
    {
        return ModuleLayer::UseCases->namespaceSegment();
    }

    protected function classSuffix(): string
    {
        return 'UseCase';
    }

    protected function stubName(): string
    {
        return 'use-case.stub';
    }
}
