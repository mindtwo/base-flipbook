<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook;

use FilesystemIterator;
use Mindtwo\Flipbook\Exceptions\ConversionFailed;
use Throwable;

/**
 * Converts a local PDF into a flipbook directory:
 *
 *   {target}/flipbook.json
 *   {target}/pages/page-001-800.webp …
 *
 * Platform packages build into a temporary or versioned directory and switch over once done,
 * so a running conversion never touches the published flipbook.
 */
final class Builder
{
    private readonly Poppler $poppler;

    public function __construct(private readonly Options $options = new Options, ?Poppler $poppler = null)
    {
        $this->poppler = $poppler ?? new Poppler($options);
    }

    public function poppler(): Poppler
    {
        return $this->poppler;
    }

    /**
     * Builds into $target, which must not exist yet or be an empty directory. On failure only what
     * this call wrote is removed, so a target that existed before is never deleted.
     *
     * @param  callable(int $done, int $total): void|null  $progress  called after every page
     */
    public function build(string $pdf, string $target, string $title = '', ?callable $progress = null): Manifest
    {
        if (! is_file($pdf)) {
            throw ConversionFailed::unreadable();
        }

        $target = rtrim($target, '/');
        $created = ! file_exists($target) && ! is_link($target);

        if (! $created && ! self::isEmptyDirectory($target)) {
            throw ConversionFailed::targetNotEmpty();
        }

        $info = $this->poppler->info($pdf);

        if ($info->pages > $this->options->maxPages) {
            throw ConversionFailed::tooManyPages($info->pages, $this->options->maxPages);
        }

        $pagesDir = $target.'/pages';

        try {
            if (! is_dir($pagesDir) && ! mkdir($pagesDir, 0775, true) && ! is_dir($pagesDir)) {
                throw ConversionFailed::processFailed('builder', 'the target directory could not be created');
            }

            $pages = [];
            $size = [$info->width, $info->height];
            for ($n = 1; $n <= $info->pages; $n++) {
                $files = $this->poppler->renderPage($pdf, $n, $pagesDir.'/'.sprintf('page-%03d', $n));
                $relative = array_map(fn (string $file): string => 'pages/'.basename($file), $files);

                if ($n === 1) {
                    // The rendered page has the real proportions: pdfinfo's page size ignores /Rotate.
                    $size = @getimagesize($files[max($this->options->widths)]) ?: $size;
                }

                $pages[] = [
                    'number' => $n,
                    'src' => $relative[$this->options->widths[0]], // smallest width
                    'srcset' => implode(', ', array_map(
                        fn (int $width, string $file): string => "{$file} {$width}w",
                        array_keys($relative),
                        $relative,
                    )),
                    'text' => $this->poppler->pageText($pdf, $n),
                ];

                if ($progress !== null) {
                    $progress($n, $info->pages);
                }
            }

            $manifest = new Manifest(
                $title !== '' ? $title : ($info->title !== '' ? $info->title : pathinfo($pdf, PATHINFO_FILENAME)),
                (int) round($size[0]),
                (int) round($size[1]),
                $info->tagged,
                $pages,
            );

            if (@file_put_contents($target.'/'.Manifest::FILENAME, $manifest->toJson()) === false) {
                throw ConversionFailed::processFailed('builder', Manifest::FILENAME.' could not be written');
            }

            return $manifest;
        } catch (Throwable $e) {
            $created ? self::deleteDirectory($target) : self::clearDirectory($target);

            throw $e;
        }
    }

    public static function isEmptyDirectory(string $dir): bool
    {
        return is_dir($dir) && ! (new FilesystemIterator($dir))->valid();
    }

    /**
     * Deletes a directory with its contents. A symbolic link is removed, never followed.
     */
    public static function deleteDirectory(string $dir): void
    {
        if (is_link($dir)) {
            @unlink($dir);

            return;
        }

        if (! is_dir($dir)) {
            return;
        }

        self::clearDirectory($dir);
        @rmdir($dir);
    }

    private static function clearDirectory(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $dir.'/'.$item;
            is_dir($path) && ! is_link($path) ? self::deleteDirectory($path) : @unlink($path);
        }
    }
}
