<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook\Exceptions;

use RuntimeException;

/**
 * A PDF could not be converted. The message is safe to show to editors.
 */
final class ConversionFailed extends RuntimeException
{
    public static function toolsMissing(string $binary): self
    {
        return new self("poppler-utils are not installed on the server ({$binary} was not found).");
    }

    public static function unreadable(): self
    {
        return new self('The file is not a readable PDF.');
    }

    public static function encrypted(): self
    {
        return new self('The PDF is protected by a password. Upload a version without password protection.');
    }

    public static function targetNotEmpty(): self
    {
        return new self('The target directory is not empty. Convert into a new or empty directory.');
    }

    public static function tooManyPages(int $pages, int $max): self
    {
        return new self("The PDF has {$pages} pages, the limit is {$max}.");
    }

    /**
     * Tools may print hundreds of lines (one per damaged object); the first ones name the cause.
     */
    public static function processFailed(string $binary, string $error): self
    {
        $lines = array_values(array_filter(array_map('trim', explode("\n", $error)), fn (string $line): bool => $line !== ''));
        $error = implode("\n", array_slice($lines, 0, 3)).(count($lines) > 3 ? "\n…" : '');

        return new self(trim($binary.': '.($error !== '' ? $error : 'unknown error')));
    }
}
