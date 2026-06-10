<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Application\Support;

use Ewk\LaravelModules\Application\Enums\ModuleSourceKind;
use Ewk\LaravelModules\Exceptions\ModuleSourceException;
use Ewk\LaravelModules\Manifest\VO\Checksum;

final readonly class PreparedSource
{
    /**
     * @param array<string, mixed> $manifest
     */
    public function __construct(
        public string $path,
        public string $manifestPath,
        public array $manifest,
        public ?string $temporaryRoot,
        public ModuleSourceKind $sourceKind,
        public Checksum $checksum,
    ) {}

    public function moduleName(): string
    {
        if (
            ! \is_array($this->manifest['meta'] ?? null)
            || ! \is_string($this->manifest['meta']['name'] ?? null)
            || trim($this->manifest['meta']['name']) === ''
        ) {
            throw ModuleSourceException::forPath(
                $this->manifestPath,
                'manifest is missing a valid meta.name string.',
            );
        }

        return $this->manifest['meta']['name'];
    }
}
