---
name: laravel-modules-extend-loader-pipeline
description: Build, register, test, or debug a custom loader for ewk/laravel-modules. Use when adding a new filesystem convention or Laravel artifact through LoaderInterface, LoadReport, SkipReason, loader priorities, the laravel-modules.loaders container tag, and fail-open pipeline diagnostics.
---

# Extend the Loader Pipeline

Create a custom loader when a host application needs a repeatable module
convention that the default loaders do not support. Do not add a manifest flag;
loader applicability comes from module contents.

## Implement the contract

```php
<?php

declare(strict_types=1);

namespace App\Modules\Support;

use Ewk\LaravelModules\Contracts\LoaderInterface;
use Ewk\LaravelModules\Loaders\VO\LoadReport;
use Ewk\LaravelModules\Loaders\VO\SkipReason;
use Ewk\LaravelModules\Manifest\VO\Module;
use Illuminate\Filesystem\Filesystem;

final readonly class GraphQlSchemaLoader implements LoaderInterface
{
    public function __construct(
        private Filesystem $filesystem,
    ) {}

    public function load(Module $module): LoadReport
    {
        $directory = $module->path . '/GraphQL';

        if (! $this->filesystem->isDirectory($directory)) {
            return LoadReport::skipped(SkipReason::NoDirectory);
        }

        $files = $this->filesystem->glob($directory . '/*.graphql');

        if ($files === []) {
            return LoadReport::skipped(SkipReason::EmptyDirectory);
        }

        sort($files);

        // Register schemas with the host GraphQL runtime.

        return LoadReport::applied([
            'graphql' => array_map(basename(...), $files),
        ]);
    }

    public function priority(): int
    {
        return 15;
    }
}
```

`LoaderInterface::load()` runs once for each enabled module in dependency order. Return:

- `LoadReport::applied()` when the precondition exists, including a harmless no-op;
- `LoadReport::skipped($reason)` only for an absent precondition;
- an exception for an actual registration failure.

The pipeline catches loader exceptions, reports the attempt as failed, and
continues with other loaders and modules. Do not convert failures into skipped
reports.

Available skip reasons are `NoDirectory`, `EmptyDirectory`, `FileNotFound`,
`RoutesCached`, and `NotRunningInConsole`. Applied reports may list deterministic,
non-sensitive artifact basenames or relative paths for diagnostics.

## Choose priority

Lower priorities run first. Default priorities occupy `10`, `20`, `30`-`37`,
`40`, `45`, and `50`-`52`; use a free gap that matches required ordering. Equal
priorities preserve registration order.

## Register the loader

Register the loader as a singleton and apply the package tag in a host provider:

```php
use App\Modules\Support\GraphQlSchemaLoader;
use Ewk\LaravelModules\Providers\ModuleLoaderServiceProvider;

public function register(): void
{
    $this->app->singleton(GraphQlSchemaLoader::class);
    $this->app->tag(
        [GraphQlSchemaLoader::class],
        ModuleLoaderServiceProvider::LOADER_TAG,
    );
}
```

Use injected Laravel contracts and `ModuleLayout` for standard paths and
namespaces. Keep ordering deterministic and avoid mutable cross-module state
unless the loader deliberately aggregates it as a singleton.

## Verify behavior

Test at least missing, empty, applied, and exception paths as applicable. Assert
the returned `LoadReport`, artifacts, priority ordering, and that one failing
module does not prevent later loader attempts.
