<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Loaders;

use Ewk\LaravelModules\Contracts\LoaderInterface;
use Ewk\LaravelModules\Loaders\VO\LoadReport;
use Ewk\LaravelModules\Loaders\VO\SkipReason;
use Ewk\LaravelModules\Manifest\VO\Module;
use Ewk\LaravelModules\Support\ClassName;
use Ewk\LaravelModules\Support\ModuleLayout;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Filesystem\Filesystem;
use ReflectionException;
use ReflectionProperty;
use Throwable;

final class FactoryLoader implements LoaderInterface
{
    /**
     * @var array<string, string>
     */
    private array $factoryNamespacesByModelNamespace = [];

    private mixed $previousFactoryNameResolver = null;

    private bool $registered = false;

    public function __construct(
        private readonly Application $app,
        private readonly Filesystem $filesystem,
        private readonly ModuleLayout $layout,
    ) {}

    public function load(Module $module): LoadReport
    {
        $factoriesDir = $this->layout->factoriesDir($module);

        if (! $this->filesystem->isDirectory($factoriesDir)) {
            return LoadReport::skipped(SkipReason::NoDirectory);
        }

        $this->factoryNamespacesByModelNamespace[$this->layout->modelNamespace($module) . '\\']
            = $this->layout->factoriesNamespace($module) . '\\';

        // The global resolver is registered once, but the namespace mapping is
        // recorded for every module with a Factories directory — so an
        // already-registered loader still applied (it just reused the resolver).
        if (! $this->registered) {
            $this->previousFactoryNameResolver = $this->currentFactoryNameResolver();
            Factory::guessFactoryNamesUsing($this->factoryClassForModel(...));
            $this->registered = true;
        }

        return LoadReport::applied(['factories' => [$this->layout->relativeToModule($module, $factoriesDir)]]);
    }

    public function priority(): int
    {
        return 31;
    }

    public function factoryClassFor(string $modelClass): string
    {
        foreach ($this->factoryNamespacesByModelNamespace as $modelNamespace => $factoryNamespace) {
            if (! str_starts_with($modelClass, $modelNamespace)) {
                continue;
            }

            $modelBaseName = ClassName::short($modelClass);
            /** @var class-string<Factory<Model>> $factoryClass */
            $factoryClass = $factoryNamespace . $modelBaseName . 'Factory';

            return $factoryClass;
        }

        if (\is_callable($this->previousFactoryNameResolver)) {
            $resolved = ($this->previousFactoryNameResolver)($modelClass);

            // guessFactoryNamesUsing's contract is to return a class-string. A
            // non-string result from a previously registered resolver is
            // intentionally discarded — we fall through to the package default
            // rather than honour a value that cannot name a factory class. This
            // swallow is deliberate, not a missing else branch.
            if (\is_string($resolved)) {
                return $resolved;
            }
        }

        return $this->defaultFactoryClassFor($modelClass);
    }

    /**
     * @param class-string<Model> $modelClass
     *
     * @return class-string<Factory<Model>>
     */
    private function factoryClassForModel(string $modelClass): string
    {
        /** @var class-string<Factory<Model>> $factoryClass */
        $factoryClass = $this->factoryClassFor($modelClass);

        return $factoryClass;
    }

    private function currentFactoryNameResolver(): mixed
    {
        try {
            $property = new ReflectionProperty(Factory::class, 'factoryNameResolver');

            return $property->getValue();
        } catch (ReflectionException) {
            return null;
        }
    }

    private function defaultFactoryClassFor(string $modelClass): string
    {
        $appNamespace = $this->applicationNamespace();
        $modelsNamespace = $appNamespace . 'Models\\';

        if (str_starts_with($modelClass, $modelsNamespace)) {
            $modelName = substr($modelClass, \strlen($modelsNamespace));
        } elseif (str_starts_with($modelClass, $appNamespace)) {
            $modelName = substr($modelClass, \strlen($appNamespace));
        } else {
            $modelName = $modelClass;
        }

        return Factory::$namespace . $modelName . 'Factory';
    }

    private function applicationNamespace(): string
    {
        try {
            if (! is_file($this->app->basePath('composer.json'))) {
                return 'App\\';
            }

            return $this->app->getNamespace();
        } catch (Throwable) {
            return 'App\\';
        }
    }
}
