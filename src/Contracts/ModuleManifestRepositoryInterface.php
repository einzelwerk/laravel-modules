<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Contracts;

use Ewk\LaravelModules\Manifest\VO\Module;

interface ModuleManifestRepositoryInterface
{
    public function load(string $modulePath): Module;

    public function writeManifest(Module $module): void;
}
