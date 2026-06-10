<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Manifest;

use Ewk\LaravelModules\Contracts\ManifestValidatorInterface;
use Ewk\LaravelModules\Contracts\ModuleManifestRepositoryInterface;
use Ewk\LaravelModules\Contracts\ModuleStateRepositoryInterface;
use Ewk\LaravelModules\Contracts\NamespaceResolverInterface;
use Ewk\LaravelModules\Exceptions\ModuleNotFoundException;
use Ewk\LaravelModules\Manifest\VO\Module;
use Ewk\LaravelModules\Manifest\VO\ModuleState;
use Ewk\LaravelModules\Support\AtomicJsonWriter;
use Ewk\LaravelModules\Support\LocalFilesystem;
use Ewk\LaravelModules\Support\ModuleLayout;

final readonly class ModuleManifestRepository implements ModuleManifestRepositoryInterface
{
    public function __construct(
        private ModuleLayout $layout,
        private AtomicJsonWriter $writer,
        private ManifestValidatorInterface $validator,
        private NamespaceResolverInterface $namespaceResolver,
        private ManifestDocumentReader $documentReader,
        private ModuleStateRepositoryInterface $stateRepository,
        private LocalFilesystem $filesystem,
    ) {}

    public function load(string $modulePath): Module
    {
        $normalizedModulePath = rtrim($modulePath, '/\\');
        $manifestPath = $this->layout->manifestFilePath($normalizedModulePath);

        if (! $this->filesystem->isFile($manifestPath)) {
            throw ModuleNotFoundException::forPath($normalizedModulePath);
        }

        $manifest = $this->documentReader->read($manifestPath);
        $this->validator->validate($manifest, $manifestPath);

        $namespace = $this->namespaceResolver->resolve($normalizedModulePath);

        $manifestModule = Module::fromManifest(
            path: $normalizedModulePath,
            namespace: $namespace,
            manifest: $manifest,
            manifestPath: $manifestPath,
            state: ModuleState::defaultDisabled(),
        );

        $state = $this->stateRepository->readState($manifestModule->name, $manifestModule);

        return $manifestModule->withState($state);
    }

    public function writeManifest(Module $module): void
    {
        $manifestPath = $this->layout->manifestFile($module);
        $manifest = $module->toDescriptorArray();

        $this->validator->validate($manifest, $manifestPath);
        $this->writer->write($manifestPath, $manifest);
    }
}
