<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook;

use GdImage;
use Mindtwo\Flipbook\Exceptions\ConversionFailed;

/**
 * Thin wrapper around the poppler-utils command line tools.
 */
final class Poppler
{
    public function __construct(private readonly Options $options = new Options) {}

    /** Whether pdfinfo, pdftoppm and pdftotext can all be run. */
    public function available(): bool
    {
        try {
            foreach (['pdfinfo', 'pdftoppm', 'pdftotext'] as $tool) {
                $this->run([$this->options->binary($tool), '-v']);
            }

            return true;
        } catch (ConversionFailed) {
            return false;
        }
    }

    public function info(string $pdf): PdfInfo
    {
        [$exitCode, $output, $error] = $this->execute([$this->options->binary('pdfinfo'), $pdf]);

        // pdfinfo fails for files that are no PDF, are damaged or need a password to open.
        if ($exitCode !== 0) {
            throw str_contains($error, 'Incorrect password') ? ConversionFailed::encrypted() : ConversionFailed::unreadable();
        }

        return PdfInfo::fromPdfinfoOutput($output) ?? throw ConversionFailed::unreadable();
    }

    /**
     * Renders one page once at the largest width and scales it down for the smaller ones.
     *
     * @param  string  $basePath  target path without extension, e.g. /tmp/x/page-001
     * @return array<int, string> width => written file
     */
    public function renderPage(string $pdf, int $page, string $basePath): array
    {
        $widths = $this->options->widths;
        $largest = max($widths);
        $format = $this->options->imageFormat();

        $this->run([
            $this->options->binary('pdftoppm'), '-f', (string) $page, '-l', (string) $page,
            '-scale-to-x', (string) $largest, '-scale-to-y', '-1', '-singlefile', '-png', $pdf, $basePath,
        ]);

        $png = $basePath.'.png';
        $source = @imagecreatefrompng($png);
        @unlink($png);

        if (! $source instanceof GdImage) {
            throw ConversionFailed::processFailed('pdftoppm', "page {$page} could not be rendered");
        }

        imagepalettetotruecolor($source);
        $files = [];

        foreach ($widths as $width) {
            // pdftoppm may scale rotated pages by their unrotated width, so the largest one is resized too.
            $image = imagesx($source) === $width ? $source : $this->resize($source, $width);
            $file = "{$basePath}-{$width}.{$format}";
            $written = $format === 'webp'
                ? @imagewebp($image, $file, $this->options->quality)
                : @imagejpeg($image, $file, $this->options->quality);

            // imagewebp() returns true above the WebP limit of 16383 px without writing anything.
            clearstatcache(true, $file);
            if (! $written || (int) @filesize($file) === 0) {
                throw ConversionFailed::processFailed('gd', "page {$page} could not be saved as {$format}");
            }

            $files[$width] = $file;
        }

        return $files;
    }

    public function pageText(string $pdf, int $page): string
    {
        return PageText::clean($this->run([
            $this->options->binary('pdftotext'), '-f', (string) $page, '-l', (string) $page,
            '-enc', 'UTF-8', '-nopgbrk', $pdf, '-',
        ]));
    }

    /** imagescale() with IMG_BICUBIC is missing from some GD builds, resampling works everywhere. */
    private function resize(GdImage $source, int $width): GdImage
    {
        $height = max(1, (int) round(imagesy($source) * $width / imagesx($source)));
        $target = imagecreatetruecolor(max(1, $width), $height);

        if (! $target instanceof GdImage) {
            throw ConversionFailed::processFailed('gd', 'image could not be resized');
        }

        imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));

        return $target;
    }

    /**
     * @param  list<string>  $command
     */
    private function run(array $command): string
    {
        [$exitCode, $output, $error] = $this->execute($command);

        if ($exitCode !== 0) {
            throw ConversionFailed::processFailed(basename($command[0]), $error);
        }

        return $output;
    }

    /**
     * Runs a command without a shell. Throws only if the tool is missing or times out.
     *
     * @param  list<string>  $command
     * @return array{0: int, 1: string, 2: string} exit code, output and error output
     */
    private function execute(array $command): array
    {
        // A missing binary raises a warning on some systems; it is reported as ConversionFailed instead.
        set_error_handler(static fn (): bool => true);
        try {
            $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        } finally {
            restore_error_handler();
        }

        if (! is_resource($process)) {
            throw ConversionFailed::toolsMissing($command[0]);
        }

        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $output = $error = '';
        $deadline = time() + $this->options->processTimeout;

        try {
            do {
                $output .= (string) stream_get_contents($pipes[1]);
                $error .= (string) stream_get_contents($pipes[2]);
                $status = proc_get_status($process);

                if ($status['running'] && time() > $deadline) {
                    // SIGKILL, so proc_close() below cannot wait for a tool that ignores SIGTERM.
                    proc_terminate($process, 9);
                    throw ConversionFailed::processFailed(basename($command[0]), 'timed out');
                }

                if ($status['running']) {
                    usleep(20000);
                }
            } while ($status['running']);

            $output .= (string) stream_get_contents($pipes[1]);
            $error .= (string) stream_get_contents($pipes[2]);
        } finally {
            // Also after a timeout: reaps the process and frees the pipes (long-running workers).
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
        }

        if ($status['exitcode'] === 127) {
            throw ConversionFailed::toolsMissing($command[0]);
        }

        return [$status['exitcode'], $output, $error];
    }
}
