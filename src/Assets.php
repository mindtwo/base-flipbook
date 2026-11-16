<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook;

/**
 * The bundled viewer (StPageFlip + mindtwo viewer, MIT) for platform packages to publish.
 */
final class Assets
{
    public const FILES = ['flipbook.js', 'flipbook.css'];

    public static function directory(): string
    {
        return dirname(__DIR__).'/resources/dist';
    }

    public static function path(string $file): string
    {
        return self::directory().'/'.$file;
    }

    /** Changes whenever the bundled files change; use it for cache busting. */
    public static function version(): string
    {
        $hash = '';
        foreach (self::FILES as $file) {
            $hash .= (string) @md5_file(self::path($file));
        }

        return substr(md5($hash), 0, 10);
    }

    /**
     * Copies the viewer files into a public directory. Returns the copied paths.
     *
     * @return list<string>
     */
    public static function publish(string $target): array
    {
        if (! is_dir($target) && ! mkdir($target, 0775, true) && ! is_dir($target)) {
            throw new \RuntimeException("Directory {$target} could not be created.");
        }

        $copied = [];
        foreach (self::FILES as $file) {
            $destination = rtrim($target, '/').'/'.$file;
            if (copy(self::path($file), $destination)) {
                $copied[] = $destination;
            }
        }

        return $copied;
    }
}
