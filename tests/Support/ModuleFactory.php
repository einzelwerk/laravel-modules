<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Support;

use Ewk\LaravelModules\Manifest\Enums\ModuleKind;
use Ewk\LaravelModules\Manifest\ManifestValidator;
use Ewk\LaravelModules\Manifest\VO\FeatureSchema;
use Ewk\LaravelModules\Manifest\VO\ManifestMeta;
use Ewk\LaravelModules\Manifest\VO\Module;
use Ewk\LaravelModules\Manifest\VO\ModuleDependencies;
use Ewk\LaravelModules\Manifest\VO\ModuleDependency;
use Ewk\LaravelModules\Manifest\VO\ModuleGroup;
use Ewk\LaravelModules\Manifest\VO\ModuleState;
use Ewk\LaravelModules\Manifest\VO\Version;

final readonly class ModuleFactory
{
    /**
     * @param array<string, string> $dependencies
     */
    public static function make(
        string $name = 'blog',
        string $version = '1.0.0',
        bool $enabled = true,
        array $dependencies = [],
        ?string $path = null,
        ?string $namespace = null,
        ModuleKind $kind = ModuleKind::Module,
        ?string $group = null,
        ?FeatureSchema $features = null,
        int $schemaVersion = ManifestValidator::CURRENT_SCHEMA_VERSION,
    ): Module {
        $path ??= sys_get_temp_dir() . '/laravel-modules/' . $name;
        $namespace ??= 'App\\Modules\\' . ucfirst($name);

        return new Module(
            name: $name,
            displayName: ucfirst($name),
            namespace: $namespace,
            path: $path,
            schemaVersion: $schemaVersion,
            meta: new ManifestMeta(
                name: $name,
                displayName: ucfirst($name),
                kind: $kind,
                version: new Version($version),
                author: null,
                description: null,
                license: null,
                dependencies: new ModuleDependencies(
                    array_combine(
                        array_keys($dependencies),
                        array_map(
                            static fn(string $constraint, string $name): ModuleDependency => new ModuleDependency($name, $constraint),
                            $dependencies,
                            array_keys($dependencies),
                        ),
                    ),
                ),
                group: $group === null ? null : new ModuleGroup($group),
            ),
            state: new ModuleState($enabled, null),
            features: $features ?? new FeatureSchema([]),
        );
    }
}
