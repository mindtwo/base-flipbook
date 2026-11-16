<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook;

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
     * @param  callable(int $done, int $total): void|null  $progress  called after every page
     */
    public function build(string $pdf, string $target, string $title = '', ?callable $progress = null): Manifest
    {
        if (! is_file($pdf)) {
            throw ConversionFailed::unreadable();
        }

        $info = $this->poppler->info($pdf);

        if ($info->pages > $this->options->maxPages) {
            throw ConversionFailed::tooManyPages($info->pages, $this->options->maxPages);
        }

        $pagesDir = rtrim($target, '/').'/pages';
        if (! is_dir($pagesDir) && ! mkdir($pagesDir, 0775, true) && ! is_dir($pagesDir)) {
            throw ConversionFailed::processFailed('builder', "directory {$pagesDir} could not be created");
        }

        try {
            $pages = [];
            for ($n = 1; $n <= $info->pages; $n++) {
                $files = $this->poppler->renderPage($pdf, $n, $pagesDir.'/'.sprintf('page-%03d', $n));
                $relative = array_map(fn (string $file): string => 'pages/'.basename($file), $files);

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
                (int) round($info->width),
                (int) round($info->height),
                $info->tagged,
                $pages,
            );

            file_put_contents(rtrim($target, '/').'/'.Manifest::FILENAME, $manifest->toJson());

            return $manifest;
        } catch (Throwable $e) {
            self::deleteDirectory($target);

            throw $e;
        }
    }

    public static function deleteDirectory(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir.'/'.$item;
            is_dir($path) && ! is_link($path) ? self::deleteDirectory($path) : @unlink($path);
        }

        @rmdir($dir);
    }
}
