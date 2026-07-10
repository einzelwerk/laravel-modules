<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Feature\Commands\Make;

use Ewk\LaravelModules\Console\Commands\Make\MakeTest;
use Ewk\LaravelModules\Tests\Support\InteractsWithModuleGenerators;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Console\TestMakeCommand;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

#[Group('feature')]
final class MakeTestGeneratorTest extends TestCase
{
    use InteractsWithModuleGenerators;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootModuleGeneratorEnvironment();
        $this->registerModuleForGenerators('blog');
        $this->registerGeneratorCommand(MakeTest::class);
    }

    protected function tearDown(): void
    {
        $this->cleanModuleGeneratorEnvironment();

        parent::tearDown();
    }

    #[Test]
    public function phpunitFeatureTestWithModuleLandsInsideTheModule(): void
    {
        $this->artisan('make:test', [
            'name' => 'CreatePostTest',
            '--module' => 'blog',
            '--phpunit' => true,
        ])->assertSuccessful();

        $file = $this->modulePath('Tests/Feature/CreatePostTest.php');
        $this->assertFileExists($file);
        $this->assertStringContainsString(
            'namespace App\\Modules\\Blog\\Tests\\Feature;',
            (string) file_get_contents($file),
        );
        $this->assertDirectoryDoesNotExist($this->generatorTempDir . '/tests');
    }

    #[Test]
    public function phpunitUnitTestWithModuleLandsInsideTheModule(): void
    {
        $this->artisan('make:test', [
            'name' => 'PostRepositoryTest',
            '--module' => 'blog',
            '--unit' => true,
            '--phpunit' => true,
        ])->assertSuccessful();

        $file = $this->modulePath('Tests/Unit/PostRepositoryTest.php');
        $this->assertFileExists($file);
        $this->assertStringContainsString(
            'namespace App\\Modules\\Blog\\Tests\\Unit;',
            (string) file_get_contents($file),
        );
    }

    #[Test]
    public function pestTestWithModuleUsesNativePestStubInsideTheModule(): void
    {
        $this->artisan('make:test', [
            'name' => 'ListPostsTest',
            '--module' => 'blog',
            '--pest' => true,
        ])->assertSuccessful();

        $file = $this->modulePath('Tests/Feature/ListPostsTest.php');
        $this->assertFileExists($file);
        $contents = (string) file_get_contents($file);
        $this->assertStringContainsString("test('example'", $contents);
        $this->assertStringNotContainsString('namespace ', $contents);
    }

    #[Test]
    public function unknownModuleFailsWithoutWritingTestFiles(): void
    {
        $this->artisan('make:test', [
            'name' => 'GhostTest',
            '--module' => 'ghost',
            '--phpunit' => true,
        ])
            ->assertFailed()
            ->expectsOutputToContain('Module [ghost] was not found');

        $this->assertDirectoryDoesNotExist($this->modulePath('', 'ghost'));
        $this->assertDirectoryDoesNotExist($this->generatorTempDir . '/tests');
    }

    #[Test]
    public function hostModeMakeTestIsByteForByteIdenticalToNative(): void
    {
        $this->artisan('make:test', ['name' => 'HealthTest', '--phpunit' => true])
            ->assertSuccessful();

        $path = $this->generatorTempDir . '/tests/Feature/HealthTest.php';
        $shadowed = (string) file_get_contents($path);
        unlink($path);

        $this->app->make(Kernel::class)->registerCommand(new TestMakeCommand(new Filesystem()));
        $this->artisan('make:test', ['name' => 'HealthTest', '--phpunit' => true])
            ->assertSuccessful();

        self::assertSame($shadowed, (string) file_get_contents($path));
    }
}
