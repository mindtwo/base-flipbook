<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook;

/**
 * Turns raw pdftotext output into readable paragraphs.
 */
final class PageText
{
    /**
     * Blocks separated by blank lines become paragraphs; line breaks inside a block are joined,
     * soft hyphens and hyphenation at line ends are removed.
     *
     * @return list<string>
     */
    public static function paragraphs(string $raw): array
    {
        $raw = str_replace(["\u{00AD}", "\r", "\f"], ['', '', "\n\n"], $raw);
        $paragraphs = [];

        foreach (preg_split('/\n[ \t]*\n/u', $raw) ?: [] as $block) {
            $block = (string) preg_replace('/(\p{Ll})-\n(?=\p{Ll})/u', '$1', $block);
            $block = trim((string) preg_replace('/\s+/u', ' ', $block));

            if ($block !== '') {
                $paragraphs[] = $block;
            }
        }

        return $paragraphs;
    }

    public static function clean(string $raw): string
    {
        return implode("\n\n", self::paragraphs($raw));
    }
}
