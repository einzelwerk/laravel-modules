<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Unit\Support;

use Ewk\LaravelModules\Exceptions\ModuleArchiveException;
use Ewk\LaravelModules\Support\ArchiveExtractionLimits;
use Ewk\LaravelModules\Support\LocalFilesystem;
use Ewk\LaravelModules\Support\ZipExtractor;
use Ewk\LaravelModules\Tests\Support\UsesTempDirectory;
use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ZipArchive;

#[CoversClass(ZipExtractor::class)]
#[Group('support')]
final class ZipExtractorTest extends TestCase
{
    use UsesTempDirectory;

    private ZipExtractor $extractor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTempDirectory('zip_extractor');
        $this->extractor = new ZipExtractor(new LocalFilesystem(new Filesystem()));
    }

    protected function tearDown(): void
    {
        $this->deleteTempDirectory();
        parent::tearDown();
    }

    #[Test]
    public function extractSuccessfully(): void
    {
        $zipPath = $this->createValidZip();
        $target = $this->tempDir . '/extracted';

        $this->extractor->extract($zipPath, $target);

        $this->assertFileExists($target . '/module.json');
        $this->assertStringContainsString('blog', file_get_contents($target . '/module.json'));
    }

    #[Test]
    public function extractToTempReturnsPathWithContents(): void
    {
        $zipPath = $this->createValidZip();

        $tempDir = $this->extractor->extractToTemp($zipPath);

        try {
            $this->assertDirectoryExists($tempDir);
            $this->assertFileExists($tempDir . '/module.json');
        } finally {
            $this->deleteDirectory($tempDir);
        }
    }

    #[Test]
    public function extractThrowsOnMissingFile(): void
    {
        $this->expectException(ModuleArchiveException::class);

        $this->extractor->extract($this->tempDir . '/nonexistent.zip', $this->tempDir . '/target');
    }

    #[Test]
    public function extractThrowsOnCorruptedZip(): void
    {
        $corruptPath = $this->tempDir . '/corrupt.zip';
        file_put_contents($corruptPath, 'not a zip file');

        $this->expectException(ModuleArchiveException::class);

        $this->extractor->extract($corruptPath, $this->tempDir . '/target');
    }

    #[Test]
    public function extractThrowsOnPathTraversal(): void
    {
        $zipPath = $this->createZipWithTraversal();

        $this->expectException(ModuleArchiveException::class);
        $this->expectExceptionMessageMatches('/traversal/');

        $this->extractor->extract($zipPath, $this->tempDir . '/target');
    }

    #[Test]
    public function extractThrowsOnSymlinkEntryAndExtractsNothing(): void
    {
        $zipPath = $this->createZipWithSymlink();
        $target = $this->tempDir . '/target';

        try {
            $this->extractor->extract($zipPath, $target);
            $this->fail('Expected ModuleArchiveException');
        } catch (ModuleArchiveException $exception) {
            $this->assertMatchesRegularExpression('/symlink/', $exception->getMessage());
        }

        // Entries are validated before extraction starts, so nothing may have
        // been written.
        $this->assertDirectoryDoesNotExist($target);
    }

    #[Test]
    public function extractToTempCleansUpOnError(): void
    {
        $corruptPath = $this->tempDir . '/corrupt.zip';
        file_put_contents($corruptPath, 'not a zip');

        try {
            $this->extractor->extractToTemp($corruptPath);
            $this->fail('Expected ModuleArchiveException');
        } catch (ModuleArchiveException) {
            $tempDirs = glob(sys_get_temp_dir() . '/module_zip_*');
            foreach ($tempDirs as $dir) {
                if (is_dir($dir) && filemtime($dir) > time() - 5) {
                    $this->fail("Temporary directory [{$dir}] was not cleaned up.");
                }
            }
            $this->addToAssertionCount(1);
        }
    }

    #[Test]
    public function rejectsTooManyEntriesBeforeCreatingTarget(): void
    {
        $zipPath = $this->createZipWithEntries(['one' => '1', 'two' => '2']);
        $target = $this->tempDir . '/target';
        $extractor = new ZipExtractor(
            new LocalFilesystem(new Filesystem()),
            new ArchiveExtractionLimits(maxEntries: 1),
        );

        try {
            $extractor->extract($zipPath, $target);
            self::fail('Expected ModuleArchiveException');
        } catch (ModuleArchiveException $exception) {
            self::assertStringContainsString('entry count', $exception->getMessage());
        }

        self::assertDirectoryDoesNotExist($target);
    }

    #[Test]
    public function rejectsOversizedEntryBeforeCreatingTarget(): void
    {
        $zipPath = $this->createZipWithEntries(['large.txt' => '12345']);
        $target = $this->tempDir . '/target';
        $extractor = new ZipExtractor(
            new LocalFilesystem(new Filesystem()),
            new ArchiveExtractionLimits(maxEntryUncompressedBytes: 4),
        );

        $this->expectException(ModuleArchiveException::class);
        $this->expectExceptionMessage('entry uncompressed bytes');

        try {
            $extractor->extract($zipPath, $target);
        } finally {
            self::assertDirectoryDoesNotExist($target);
        }
    }

    #[Test]
    public function rejectsExcessiveTotalSizeBeforeCreatingTarget(): void
    {
        $zipPath = $this->createZipWithEntries(['one' => '123', 'two' => '456']);
        $target = $this->tempDir . '/target';
        $extractor = new ZipExtractor(
            new LocalFilesystem(new Filesystem()),
            new ArchiveExtractionLimits(maxEntryUncompressedBytes: 10, maxTotalUncompressedBytes: 5),
        );

        $this->expectException(ModuleArchiveException::class);
        $this->expectExceptionMessage('total uncompressed bytes');

        try {
            $extractor->extract($zipPath, $target);
        } finally {
            self::assertDirectoryDoesNotExist($target);
        }
    }

    #[Test]
    public function rejectsExcessiveCompressionRatioBeforeCreatingTarget(): void
    {
        $zipPath = $this->createZipWithEntries(['compressed.txt' => str_repeat('a', 10_000)]);
        $target = $this->tempDir . '/target';
        $extractor = new ZipExtractor(
            new LocalFilesystem(new Filesystem()),
            new ArchiveExtractionLimits(maxCompressionRatio: 2),
        );

        $this->expectException(ModuleArchiveException::class);
        $this->expectExceptionMessage('compression ratio');

        try {
            $extractor->extract($zipPath, $target);
        } finally {
            self::assertDirectoryDoesNotExist($target);
        }
    }

    private function createValidZip(): string
    {
        $zipPath = $this->tempDir . '/valid.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE);
        $zip->addFromString('module.json', json_encode(['meta' => ['name' => 'blog']]));
        $zip->close();

        return $zipPath;
    }

    private function createZipWithTraversal(): string
    {
        $zipPath = $this->tempDir . '/evil.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE);
        $zip->addFromString('../../../etc/passwd', 'evil');
        $zip->close();

        return $zipPath;
    }

    private function createZipWithSymlink(): string
    {
        $zipPath = $this->tempDir . '/symlink.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE);
        $zip->addFromString('module.json', '{}');
        // A symlink pointing at the filesystem root plus a file under it: the
        // classic escape that clean entry names do not catch. The Unix mode
        // (0120777 = symlink) sits in the high 16 bits of the external attributes.
        $zip->addFromString('evil', '/');
        $zip->setExternalAttributesName('evil', ZipArchive::OPSYS_UNIX, 0120777 << 16);
        $zip->addFromString('evil/escape.txt', 'outside');
        $zip->close();

        return $zipPath;
    }

    /**
     * @param array<string, string> $entries
     */
    private function createZipWithEntries(array $entries): string
    {
        $zipPath = $this->tempDir . '/limited-' . \count($entries) . '-' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE);

        foreach ($entries as $name => $contents) {
            $zip->addFromString($name, $contents);
        }

        $zip->close();

        return $zipPath;
    }

}
