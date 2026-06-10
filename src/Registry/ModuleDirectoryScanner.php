<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Registry;

use Ewk\LaravelModules\Contracts\ModuleDiagnosticsInterface;
use Ewk\LaravelModules\Exceptions\InvalidConfigurationException;
use Ewk\LaravelModules\Support\LocalFilesystem;
use Ewk\LaravelModules\Support\Logging\NullModuleDiagnostics;
use Ewk\LaravelModules\Support\ModuleConfigKeys;
use Ewk\LaravelModules\Support\ModuleLayout;
use Ewk\LaravelModules\Support\PathNormalizer;

final readonly class ModuleDirectoryScanner
{
    /**
     * @param list<string> $directories Module discovery roots, structurally
     *                                  validated by {@see \Ewk\LaravelModules\Support\ModulePathsConfig}.
     */
    public function __construct(
        private array $directories,
        private LocalFilesystem $filesystem,
        private ModuleLayout $layout,
        private string $basePath,
        private string $appPath,
        private ModuleDiagnosticsInterface $diagnostics = new NullModuleDiagnostics(),
    ) {}

    /**
     * Discover module directories under the configured roots. This class owns the
     * scan-time `app_path()` containment guard, resolving roots via `realpath`
     * (it reads the filesystem and skips missing roots) — distinct from
     * {@see \Ewk\LaravelModules\Application\Support\ModuleDirectoryPaths},
     * which resolves the same roots as pure strings for target computation.
     *
     * @return array<int, string>
     */
    public function scan(): array
    {
        $normalizedAppPath = PathNormalizer::normalize($this->appPath);
        $moduleDirectories = [];

        foreach ($this->directories as $directory) {
            $relativeDirectory = trim($directory, '/\\');
            $root = $this->basePath . '/' . $relativeDirectory;
            $realRoot = realpath($root);

            if ($realRoot === false) {
                $this->diagnostics->discoveryRootMissing($relativeDirectory);

                continue;
            }

            $normalizedRoot = PathNormalizer::normalize($realRoot);

            if (! str_starts_with($normalizedRoot, $normalizedAppPath)) {
                $this->diagnostics->discoveryRootRejected($relativeDirectory, 'resolves outside app_path()');

                throw InvalidConfigurationException::forKey(
                    ModuleConfigKeys::DIRECTORIES,
                    "directory [{$directory}] resolves outside app_path().",
                );
            }

            foreach ($this->filesystem->directories($realRoot) as $modulePath) {
                if ($this->filesystem->isFile($this->layout->manifestFilePath($modulePath))) {
                    $moduleDirectories[] = $modulePath;
                }
            }
        }

        sort($moduleDirectories);

        return $moduleDirectories;
    }

}
