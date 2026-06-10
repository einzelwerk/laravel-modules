<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Contracts;

use Ewk\LaravelModules\Loaders\VO\LoadReport;
use Ewk\LaravelModules\Manifest\VO\Module;

interface LoaderInterface
{
    public function load(Module $module): LoadReport;

    public function priority(): int;
}
