<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook;

/**
 * Conversion settings shared by all platform packages.
 */
final class Options
{
    /** @var non-empty-list<int> */
    public readonly array $widths;

    /**
     * @param  list<int>  $widths  image widths in pixels, e.g. [800, 1600]
     * @param  string  $format  'webp' (falls back to 'jpg' without GD WebP support) or 'jpg'
     * @param  array{pdfinfo?: string, pdftoppm?: string, pdftotext?: string}  $binaries
     */
    public function __construct(
        array $widths = [800, 1600],
        public readonly string $format = 'webp',
        public readonly int $quality = 80,
        public readonly int $maxPages = 400,
        public readonly array $binaries = [],
        public readonly int $processTimeout = 120,
    ) {
        $widths = array_values(array_unique(array_filter(array_map('intval', $widths), fn (int $w): bool => $w >= 100)));
        sort($widths);

        if ($widths === []) {
            throw new \InvalidArgumentException('At least one image width of 100 px or more is required.');
        }

        $this->widths = $widths;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    public static function fromArray(array $config): self
    {
        // An empty value, e.g. from an unset environment variable, means the default binary.
        /** @var array{pdfinfo?: string, pdftoppm?: string, pdftotext?: string} $binaries */
        $binaries = array_filter((array) ($config['binaries'] ?? []), fn (mixed $binary): bool => is_string($binary) && $binary !== '');

        return new self(
            widths: array_values(array_map('intval', (array) ($config['widths'] ?? [800, 1600]))),
            format: (string) ($config['format'] ?? 'webp'),
            quality: (int) ($config['quality'] ?? 80),
            maxPages: (int) ($config['max_pages'] ?? 400),
            binaries: $binaries,
            processTimeout: (int) ($config['process_timeout'] ?? 120),
        );
    }

    public function binary(string $name): string
    {
        return $this->binaries[$name] ?? $name;
    }

    public function imageFormat(): string
    {
        return $this->format === 'webp' && function_exists('imagewebp') ? 'webp' : 'jpg';
    }
}
