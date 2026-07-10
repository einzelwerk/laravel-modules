<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Support;

use Ewk\LaravelModules\Exceptions\InvalidConfigurationException;

final readonly class ArchiveExtractionLimits
{
    public const int DEFAULT_MAX_ENTRIES = 10_000;

    public const int DEFAULT_MAX_ENTRY_UNCOMPRESSED_BYTES = 67_108_864;

    public const int DEFAULT_MAX_TOTAL_UNCOMPRESSED_BYTES = 268_435_456;

    public const int DEFAULT_MAX_COMPRESSION_RATIO = 100;

    public function __construct(
        public int $maxEntries = self::DEFAULT_MAX_ENTRIES,
        public int $maxEntryUncompressedBytes = self::DEFAULT_MAX_ENTRY_UNCOMPRESSED_BYTES,
        public int $maxTotalUncompressedBytes = self::DEFAULT_MAX_TOTAL_UNCOMPRESSED_BYTES,
        public int $maxCompressionRatio = self::DEFAULT_MAX_COMPRESSION_RATIO,
    ) {
        $this->assertPositive('modules.archive.max_entries', $maxEntries);
        $this->assertPositive('modules.archive.max_entry_uncompressed_bytes', $maxEntryUncompressedBytes);
        $this->assertPositive('modules.archive.max_total_uncompressed_bytes', $maxTotalUncompressedBytes);
        $this->assertPositive('modules.archive.max_compression_ratio', $maxCompressionRatio);
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function fromArray(array $config): self
    {
        return new self(
            maxEntries: self::integer($config, 'max_entries', self::DEFAULT_MAX_ENTRIES),
            maxEntryUncompressedBytes: self::integer($config, 'max_entry_uncompressed_bytes', self::DEFAULT_MAX_ENTRY_UNCOMPRESSED_BYTES),
            maxTotalUncompressedBytes: self::integer($config, 'max_total_uncompressed_bytes', self::DEFAULT_MAX_TOTAL_UNCOMPRESSED_BYTES),
            maxCompressionRatio: self::integer($config, 'max_compression_ratio', self::DEFAULT_MAX_COMPRESSION_RATIO),
        );
    }

    private function assertPositive(string $key, int $value): void
    {
        if ($value <= 0) {
            throw InvalidConfigurationException::forKey($key, 'must be a positive integer.');
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function integer(array $config, string $key, int $default): int
    {
        $value = $config[$key] ?? $default;

        if (! \is_int($value)) {
            throw InvalidConfigurationException::forKey("modules.archive.{$key}", 'must be a positive integer.');
        }

        return $value;
    }
}
