<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Console\Commands\Make;

use Override;
use Ewk\LaravelModules\Console\Concerns\ModuleAwareGenerator;
use Ewk\LaravelModules\Manifest\VO\Module;
use Ewk\LaravelModules\Support\ClassName;
use Ewk\LaravelModules\Support\ModuleSegment;
use Illuminate\Database\Console\Factories\FactoryMakeCommand;
use Illuminate\Support\Str;

/**
 * Module-aware `make:factory`.
 *
 * The parent always writes factories to `database/factories` and stamps a
 * `Database\Factories\…` namespace into the stub. Both are repointed at the
 * module (`Database/Factories` dir, module factory namespace) while the related
 * model is qualified into the module's `Domain\Models` by the trait.
 */
final class MakeFactory extends FactoryMakeCommand
{
    use ModuleAwareGenerator;

    protected function moduleSubNamespace(): string
    {
        return ModuleSegment::Factories->namespaceSegment();
    }

    #[Override]
    protected function getPath($name): string
    {
        $module = $this->module();

        if (! $module instanceof Module) {
            return parent::getPath($name);
        }

        $relative = Str::finish(
            Str::replaceFirst($this->moduleLayout()->factoriesNamespace($module) . '\\', '', $name),
            'Factory',
        );

        return $this->moduleLayout()->classFilePath($this->moduleLayout()->factoriesDir($module), $relative);
    }

    #[Override]
    protected function buildClass($name): string
    {
        $module = $this->module();

        if (! $module instanceof Module) {
            return parent::buildClass($name);
        }

        $modelOption = $this->option('model');
        $rawModel = \is_string($modelOption) && $modelOption !== ''
            ? $modelOption
            : $this->guessModelName($name);

        $namespaceModel = $this->qualifyModel($rawModel);
        $model = ClassName::short($namespaceModel);
        $factory = ClassName::short(Str::ucfirst(str_replace('Factory', '', $name)));

        // Each model/factory value is emitted in both the spaced (`{{ x }}`) and
        // unspaced (`{{x}}`) Blade-token notations, plus the legacy `Dummy*`
        // placeholders, so the substitution covers every published stub variant.
        $replace = [
            '{{ factoryNamespace }}' => $this->moduleLayout()->factoriesNamespace($module),

            'NamespacedDummyModel' => $namespaceModel,
            '{{ namespacedModel }}' => $namespaceModel,
            '{{namespacedModel}}' => $namespaceModel,

            'DummyModel' => $model,
            '{{ model }}' => $model,
            '{{model}}' => $model,

            '{{ factory }}' => $factory,
            '{{factory}}' => $factory,
        ];

        $stub = $this->files->get($this->getStub());
        $this->replaceNamespace($stub, $name);
        $stub = $this->replaceClass($stub, $name);

        return str_replace(array_keys($replace), array_values($replace), $stub);
    }
}
