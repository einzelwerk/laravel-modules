<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Unit\Support;

use Ewk\LaravelModules\Exceptions\InvalidConfigurationException;
use Ewk\LaravelModules\Support\ArchiveExtractionLimits;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ArchiveExtractionLimits::class)]
#[Group('support')]
final class ArchiveExtractionLimitsTest extends TestCase
{
    #[Test]
    public function exposesSafeDefaults(): void
    {
        $limits = new ArchiveExtractionLimits();

        self::assertSame(10_000, $limits->maxEntries);
        self::assertSame(67_108_864, $limits->maxEntryUncompressedBytes);
        self::assertSame(268_435_456, $limits->maxTotalUncompressedBytes);
        self::assertSame(100, $limits->maxCompressionRatio);
    }

    #[Test]
    public function rejectsNonPositiveValues(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('positive integer');

        new ArchiveExtractionLimits(maxEntries: 0);
    }

    #[Test]
    public function rejectsStringConfigurationInsteadOfCoercingIt(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        ArchiveExtractionLimits::fromArray(['max_entries' => '100']);
    }
}
