<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Unit\Support;

use Ewk\LaravelModules\Exceptions\ManifestWriteException;
use Ewk\LaravelModules\Support\AtomicJsonWriter;
use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AtomicJsonWriter::class)]
#[Group('support')]
final class AtomicJsonWriterTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = sys_get_temp_dir() . '/laravel-modules-writer-' . bin2hex(random_bytes(6));
        mkdir($this->tempDir, 0755, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->tempDir);

        parent::tearDown();
    }

    #[Test]
    public function writesPrettyJsonAtomically(): void
    {
        $path = $this->tempDir . '/module.json';

        (new AtomicJsonWriter())->write($path, [
            'meta' => [
                'name' => 'blog',
            ],
        ]);

        $contents = (string) file_get_contents($path);

        self::assertStringContainsString(PHP_EOL, $contents);
        self::assertSame([
            'meta' => [
                'name' => 'blog',
            ],
        ], json_decode($contents, true, flags: JSON_THROW_ON_ERROR));
        self::assertFileDoesNotExist($path . '.lock');
    }

    #[Test]
    public function throwsWhenTargetPathCannotBeReplaced(): void
    {
        $this->expectException(ManifestWriteException::class);
        $this->expectExceptionMessage('temporary file could not be renamed atomically');

        (new AtomicJsonWriter())->write($this->tempDir, ['meta' => ['name' => 'blog']]);
    }

    #[Test]
    public function cleansUpTemporaryAndLockFilesAfterFailedWrite(): void
    {
        $path = $this->tempDir . '/target';
        mkdir($path, 0755, true);

        try {
            (new AtomicJsonWriter())->write($path, ['meta' => ['name' => 'blog']]);
            self::fail('ManifestWriteException was not thrown.');
        } catch (ManifestWriteException) {
            // The write must fail: the target path is a directory.
        }

        self::assertSame([$path], glob($this->tempDir . '/*'));
    }

    #[Test]
    public function overwritesExistingFile(): void
    {
        $path = $this->tempDir . '/module.json';
        $writer = new AtomicJsonWriter();

        $writer->write($path, ['meta' => ['name' => 'blog']]);
        $writer->write($path, ['meta' => ['name' => 'shop']]);

        $contents = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(['meta' => ['name' => 'shop']], $contents);
    }

    #[Test]
    public function preservesUnicodeCharacters(): void
    {
        $path = $this->tempDir . '/module.json';
        (new AtomicJsonWriter())->write($path, ['meta' => ['description' => 'Блог с комментариями 🔥']]);

        $contents = (string) file_get_contents($path);

        self::assertStringContainsString('Блог с комментариями 🔥', $contents);
        self::assertStringNotContainsString('\u', $contents);
    }

    #[Test]
    public function reportsTargetPathWhenJsonEncodeFails(): void
    {
        $path = $this->tempDir . '/module.json';
        $handle = fopen($this->tempDir . '/resource.txt', 'wb');

        self::assertIsResource($handle);

        try {
            $this->expectException(ManifestWriteException::class);
            $this->expectExceptionMessage("Unable to write module manifest [{$path}]");

            (new AtomicJsonWriter())->write($path, ['invalid' => $handle]);
        } finally {
            fclose($handle);
        }
    }

}
