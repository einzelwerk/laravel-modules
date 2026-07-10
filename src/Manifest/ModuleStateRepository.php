<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Manifest;

use Ewk\LaravelModules\Contracts\ModuleStateRepositoryInterface;
use Ewk\LaravelModules\Exceptions\InvalidManifestException;
use Ewk\LaravelModules\Exceptions\InvalidModuleStateException;
use Ewk\LaravelModules\Exceptions\ManifestWriteException;
use Ewk\LaravelModules\Exceptions\ModuleStateWriteException;
use Ewk\LaravelModules\Manifest\VO\FeatureValues;
use Ewk\LaravelModules\Manifest\VO\Module;
use Ewk\LaravelModules\Manifest\VO\ModuleOrigin;
use Ewk\LaravelModules\Manifest\VO\ModuleState;
use Ewk\LaravelModules\Manifest\VO\ModuleStateDocument;
use Ewk\LaravelModules\Support\AtomicJsonWriter;
use Ewk\LaravelModules\Support\FileLock;
use Ewk\LaravelModules\Support\LocalFilesystem;
use Ewk\LaravelModules\Support\ModuleFileNames;
use Ewk\LaravelModules\Support\ModulePermissions;
use Ewk\LaravelModules\Support\ModuleStatePaths;
use Ewk\LaravelModules\Support\StringKeyedObject;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use JsonException;

final readonly class ModuleStateRepository implements ModuleStateRepositoryInterface
{
    private const array ALLOWED_TOP_LEVEL_KEYS = [
        'enabled' => true,
        'installed_at' => true,
        'updated_at' => true,
        'settings' => true,
        'source' => true,
    ];

    private const array ALLOWED_SETTINGS_KEYS = ['values' => true];

    public function __construct(
        private ModuleStatePaths $paths,
        private AtomicJsonWriter $writer,
        private LocalFilesystem $filesystem,
        private FileLock $locks = new FileLock(),
    ) {}

    public function read(string $moduleName, Module $module): ModuleStateDocument
    {
        $statePath = $this->paths->file($moduleName);

        if (! $this->filesystem->isFile($statePath)) {
            return new ModuleStateDocument(
                ModuleState::defaultDisabled(),
                new FeatureValues($module->features, []),
            );
        }

        $raw = $this->readStateFile($statePath);
        $this->validateTopLevelKeys($raw, $statePath);

        $stateArray = $this->extractStateFields($raw);
        $valuesArray = $this->extractValues($raw, $statePath);

        $source = $this->extractSource($raw, $statePath);

        try {
            $state = ModuleState::fromArray($stateArray, $statePath);
            $values = FeatureValues::fromArray($valuesArray, $module->features, $moduleName, $statePath);
        } catch (InvalidManifestException $e) {
            throw InvalidModuleStateException::forPath($statePath, $e->getMessage(), $e);
        }

        return new ModuleStateDocument($state, $values, source: $source);
    }

    public function readState(string $moduleName, Module $module): ModuleState
    {
        return $this->read($moduleName, $module)->state;
    }

    public function readValues(Module $module): FeatureValues
    {
        return $this->read($module->name, $module)->values;
    }

    public function writeDocument(string $moduleName, ModuleStateDocument $document): void
    {
        $this->locks->synchronized(
            $this->lockKey($moduleName),
            fn(): null => $this->writeDocumentUnlocked($moduleName, $document),
        );
    }

    private function writeDocumentUnlocked(string $moduleName, ModuleStateDocument $document): null
    {
        $statePath = $this->paths->file($moduleName);

        try {
            $this->writer->write($statePath, $document->toArray());
        } catch (ManifestWriteException $e) {
            throw ModuleStateWriteException::forPath($statePath, $e->getMessage(), $e);
        }

        return null;
    }

    public function writeState(Module $module, ModuleState $state): Module
    {
        return $this->locks->synchronized($this->lockKey($module->name), function () use ($module, $state): Module {
            $current = $this->read($module->name, $module);
            $updated = $module->withState($state);
            $this->writeDocumentUnlocked($module->name, new ModuleStateDocument($state, $current->values, source: $current->source));

            return $updated;
        });
    }

    public function writeValues(Module $module, FeatureValues $values): void
    {
        $this->locks->synchronized($this->lockKey($module->name), function () use ($module, $values): void {
            if ($this->exists($module->name)) {
                $current = $this->read($module->name, $module);
                $this->writeDocumentUnlocked($module->name, new ModuleStateDocument($current->state, $values, source: $current->source));

                return;
            }

            // No state file yet: persist the passed module's own state instead of
            // defaultDisabled(), so writing values never silently flips enabled or
            // resets timestamps for an in-memory module that was never written.
            $this->writeDocumentUnlocked($module->name, new ModuleStateDocument($module->state, $values));
        });
    }

    public function delete(string $moduleName): void
    {
        $this->locks->synchronized(
            $this->lockKey($moduleName),
            fn(): null => $this->deleteUnlocked($moduleName),
        );
    }

    private function deleteUnlocked(string $moduleName): null
    {
        $stateDir = $this->paths->directory($moduleName);

        if (! $this->filesystem->isDirectory($stateDir)) {
            return null;
        }

        $stateFile = $this->paths->file($moduleName);

        if (! $this->filesystem->deleteFileIfExists($stateFile)) {
            throw ModuleStateWriteException::forPath(
                $stateFile,
                'state file could not be deleted.',
            );
        }

        if (! $this->filesystem->deleteDirectory($stateDir)) {
            throw ModuleStateWriteException::forPath(
                $stateDir,
                'state directory could not be removed.',
            );
        }

        return null;
    }

    public function moveToBackup(string $moduleName, string $backupPath): ?string
    {
        return $this->locks->synchronized(
            $this->lockKey($moduleName),
            fn(): ?string => $this->moveToBackupUnlocked($moduleName, $backupPath),
        );
    }

    private function moveToBackupUnlocked(string $moduleName, string $backupPath): ?string
    {
        $statePath = $this->paths->file($moduleName);

        if (! $this->filesystem->isFile($statePath)) {
            return null;
        }

        $backupStatePath = $backupPath . '/' . ModuleFileNames::STATE;
        $backupDir = \dirname($backupStatePath);

        if (! $this->filesystem->isDirectory($backupDir) && ! $this->filesystem->makeDirectory($backupDir, ModulePermissions::DIRECTORY, true)) {
            throw ModuleStateWriteException::forPath(
                $backupStatePath,
                "backup directory [{$backupDir}] could not be created.",
            );
        }

        if (! $this->filesystem->copyFile($statePath, $backupStatePath)) {
            throw ModuleStateWriteException::forPath(
                $backupStatePath,
                'state file could not be copied to backup.',
            );
        }

        $this->deleteUnlocked($moduleName);

        return $backupStatePath;
    }

    public function exists(string $moduleName): bool
    {
        return $this->filesystem->isFile($this->paths->file($moduleName));
    }

    private function lockKey(string $moduleName): string
    {
        return "module-state:{$moduleName}";
    }

    /**
     * @return array<string, mixed>
     */
    private function readStateFile(string $statePath): array
    {
        try {
            $content = $this->filesystem->get($statePath);
        } catch (FileNotFoundException $e) {
            throw InvalidModuleStateException::forPath($statePath, 'state file could not be read.', $e);
        }

        try {
            $raw = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw InvalidModuleStateException::forPath($statePath, 'state file contains invalid JSON: ' . $e->getMessage(), $e);
        }

        if (! \is_array($raw) || ($raw !== [] && array_is_list($raw))) {
            throw InvalidModuleStateException::forPath($statePath, 'state file must contain a JSON object.');
        }

        return $this->objectOrFail($raw, 'state file must be a JSON object.', $statePath);
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function validateTopLevelKeys(array $raw, string $statePath): void
    {
        foreach (array_keys($raw) as $key) {
            if (! isset(self::ALLOWED_TOP_LEVEL_KEYS[$key])) {
                throw InvalidModuleStateException::forPath(
                    $statePath,
                    "state file contains unknown top-level key [{$key}].",
                );
            }
        }
    }

    /**
     * @param array<string, mixed> $raw
     *
     * @return array<string, mixed>
     */
    private function extractStateFields(array $raw): array
    {
        return array_intersect_key($raw, ModuleState::ALLOWED_KEYS);
    }

    /**
     * @param array<string, mixed> $raw
     *
     * @return array<string, mixed>
     */
    private function extractValues(array $raw, string $statePath): array
    {
        if (! \array_key_exists('settings', $raw)) {
            return [];
        }

        $settings = $this->assertJsonObject($raw['settings'], 'settings', $statePath);
        if ($settings === null) {
            return [];
        }

        foreach (array_keys($settings) as $key) {
            if (! isset(self::ALLOWED_SETTINGS_KEYS[$key])) {
                throw InvalidModuleStateException::forPath(
                    $statePath,
                    "settings contains unknown key [{$key}], only 'values' is allowed.",
                );
            }
        }

        if (! \array_key_exists('values', $settings)) {
            return [];
        }

        return $this->assertJsonObject($settings['values'], 'settings.values', $statePath) ?? [];
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function extractSource(array $raw, string $statePath): ?ModuleOrigin
    {
        if (! \array_key_exists('source', $raw)) {
            return null;
        }

        $source = $raw['source'];

        if (! \is_array($source) || ($source !== [] && array_is_list($source))) {
            throw InvalidModuleStateException::forPath($statePath, 'source must be a JSON object.');
        }

        $sourceObject = $this->objectOrFail($source, 'source must be a JSON object.', $statePath);

        return ModuleOrigin::fromArray($sourceObject, $statePath);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function assertJsonObject(mixed $value, string $fieldName, string $statePath): ?array
    {
        if ($value === null || $value === []) {
            return null;
        }

        $isJsonObject = \is_array($value) && ! array_is_list($value);

        if (! $isJsonObject) {
            throw InvalidModuleStateException::forPath($statePath, "{$fieldName} must be a JSON object.");
        }

        return $this->objectOrFail($value, "{$fieldName} must be a JSON object.", $statePath);
    }

    /**
     * Coerce a decoded JSON object into a guaranteed string-keyed array, failing
     * with a state-path error built from {@see $message} when an integer key is
     * present. Single owner of the `$onError` closure shared by every state
     * object that needs string keys.
     *
     * @param array<array-key, mixed> $value
     *
     * @return array<string, mixed>
     */
    private function objectOrFail(array $value, string $message, string $statePath): array
    {
        return StringKeyedObject::toStringKeyedObject(
            $value,
            static fn(): InvalidModuleStateException => InvalidModuleStateException::forPath($statePath, $message),
        );
    }
}
