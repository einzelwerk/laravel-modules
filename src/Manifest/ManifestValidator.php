<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Manifest;

use Ewk\LaravelModules\Contracts\ManifestValidatorInterface;
use Ewk\LaravelModules\Exceptions\InvalidManifestException;
use Ewk\LaravelModules\Manifest\Parsing\ManifestFieldReader;
use Ewk\LaravelModules\Manifest\VO\ManifestMeta;

final readonly class ManifestValidator implements ManifestValidatorInterface
{
    public const int CURRENT_SCHEMA_VERSION = 1;

    private const array ALLOWED_TOP_LEVEL_KEYS = [
        'schema_version' => true,
        'meta' => true,
        'settings' => true,
    ];

    public function __construct(
        private ManifestSettingsValidator $settingsValidator,
    ) {}

    public function validate(array $manifest, string $manifestPath): void
    {
        $this->assertTopLevelKeys($manifest, $manifestPath);

        $schemaVersion = ManifestFieldReader::requiredInt($manifest, 'schema_version', 'manifest', $manifestPath);

        if ($schemaVersion !== self::CURRENT_SCHEMA_VERSION) {
            throw InvalidManifestException::forPath(
                $manifestPath,
                "schema_version {$schemaVersion} is not supported; expected " . self::CURRENT_SCHEMA_VERSION . '.',
            );
        }

        $metaRaw = ManifestFieldReader::requiredObject($manifest, 'meta', $manifestPath);
        $meta = ManifestMeta::fromArray($metaRaw, $manifestPath);

        $settings = ManifestFieldReader::requiredObject($manifest, 'settings', $manifestPath);
        $this->settingsValidator->validate($settings, $meta->name, $manifestPath);
    }

    /**
     * @param array<string, mixed> $manifest
     */
    private function assertTopLevelKeys(array $manifest, string $manifestPath): void
    {
        foreach (array_keys($manifest) as $key) {
            if ($key === 'autoload') {
                throw InvalidManifestException::forPath(
                    $manifestPath,
                    'autoload section is not supported; loaders use ModuleLayout conventions.',
                );
            }

            if (! isset(self::ALLOWED_TOP_LEVEL_KEYS[$key])) {
                throw InvalidManifestException::forPath(
                    $manifestPath,
                    "manifest contains unknown top-level key [{$key}].",
                );
            }
        }
    }
}
