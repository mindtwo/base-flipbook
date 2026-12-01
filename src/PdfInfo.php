<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook;

/**
 * Facts about a PDF as reported by pdfinfo.
 */
final class PdfInfo
{
    public function __construct(
        public readonly int $pages,
        public readonly float $width,
        public readonly float $height,
        public readonly string $title = '',
        public readonly bool $tagged = false,
    ) {}

    /**
     * Parses the plain-text output of `pdfinfo`. Returns null if no page count is found.
     */
    public static function fromPdfinfoOutput(string $output): ?self
    {
        // [ \t] instead of \s: an empty value must not continue on the next line.
        if (! preg_match('/^Pages:[ \t]*(\d+)/m', $output, $pages) || (int) $pages[1] < 1) {
            return null;
        }

        $width = 595.0;
        $height = 842.0;
        if (preg_match('/^Page size:[ \t]*([\d.]+) x ([\d.]+)/m', $output, $size)) {
            $width = (float) $size[1];
            $height = (float) $size[2];
        }

        $title = preg_match('/^Title:[ \t]*(.*)$/m', $output, $match) ? trim($match[1]) : '';
        $tagged = preg_match('/^Tagged:[ \t]*(\w+)/m', $output, $match) === 1 && strtolower($match[1]) === 'yes';

        return new self((int) $pages[1], $width, $height, $title, $tagged);
    }
}
