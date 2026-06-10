<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Unit\Loaders;

use Ewk\LaravelModules\Loaders\ConfigLoader;
use Ewk\LaravelModules\Loaders\VO\LoadStatus;
use Ewk\LaravelModules\Loaders\VO\SkipReason;
use Ewk\LaravelModules\Support\ModuleLayout;
use Ewk\LaravelModules\Tests\Support\ModuleFactory;
use Illuminate\Config\Repository;
use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConfigLoader::class)]
#[Group('loaders')]
final class ConfigLoaderTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = sys_get_temp_dir() . '/laravel-modules-config-loader-' . bin2hex(random_bytes(6));
        mkdir($this->tempDir, 0755, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->tempDir);

        parent::tearDown();
    }

    #[Test]
    public function mergesModuleConfigFilesUnderScopedKey(): void
    {
        $modulePath = $this->tempDir . '/Blog';
        mkdir($modulePath . '/Config', 0755, true);
        file_put_contents($modulePath . '/Config/settings.php', '<?php return ["enabled" => true, "nested" => ["new" => true]];');
        $config = new Repository([
            'blog' => [
                'settings' => [
                    'nested' => [
                        'old' => true,
                    ],
                ],
            ],
        ]);

        $report = (new ConfigLoader($config, new Filesystem(), new ModuleLayout()))
            ->load(ModuleFactory::make(name: 'blog', path: $modulePath));

        self::assertSame([
            'nested' => [
                'old' => true,
                'new' => true,
            ],
            'enabled' => true,
        ], $config->get('blog.settings'));
        self::assertTrue($report->wasApplied());
        self::assertSame(['config' => ['settings.php']], $report->artifacts);
    }

    #[Test]
    public function doesNotPolluteGlobalConfigKey(): void
    {
        $modulePath = $this->tempDir . '/Blog';
        mkdir($modulePath . '/Config', 0755, true);
        file_put_contents($modulePath . '/Config/cache.php', '<?php return ["driver" => "redis"];');
        $config = new Repository(['cache' => ['driver' => 'file']]);

        (new ConfigLoader($config, new Filesystem(), new ModuleLayout()))
            ->load(ModuleFactory::make(name: 'blog', path: $modulePath));

        self::assertSame('file', $config->get('cache.driver'));
        self::assertSame('redis', $config->get('blog.cache.driver'));
    }

    #[Test]
    public function repeatedLoadLeavesMergedConfigUnchanged(): void
    {
        $modulePath = $this->tempDir . '/Blog';
        mkdir($modulePath . '/Config', 0755, true);
        file_put_contents($modulePath . '/Config/settings.php', '<?php return ["enabled" => true, "nested" => ["limit" => 5]];');
        $config = new Repository();
        $loader = new ConfigLoader($config, new Filesystem(), new ModuleLayout());
        $module = ModuleFactory::make(name: 'blog', path: $modulePath);
        $loader->load($module);
        $firstPass = $config->get('blog.settings');

        $report = $loader->load($module);

        self::assertSame($firstPass, $config->get('blog.settings'));
        self::assertTrue($report->wasApplied());
    }

    #[Test]
    public function returnsEarlyWhenConfigDirectoryIsMissing(): void
    {
        $config = new Repository();

        $report = (new ConfigLoader($config, new Filesystem(), new ModuleLayout()))
            ->load(ModuleFactory::make(path: $this->tempDir . '/Missing'));

        self::assertNull($config->get('blog'));
        self::assertSame(LoadStatus::Skipped, $report->status);
        self::assertSame(SkipReason::NoDirectory, $report->reason);
    }

    #[Test]
    public function skipsWithEmptyDirectoryReasonWhenConfigDirectoryHasNoPhpFiles(): void
    {
        $modulePath = $this->tempDir . '/Blog';
        mkdir($modulePath . '/Config', 0755, true);
        $config = new Repository();

        $report = (new ConfigLoader($config, new Filesystem(), new ModuleLayout()))
            ->load(ModuleFactory::make(name: 'blog', path: $modulePath));

        self::assertSame(LoadStatus::Skipped, $report->status);
        self::assertSame(SkipReason::EmptyDirectory, $report->reason);
    }

}
