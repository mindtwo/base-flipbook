<?php

declare(strict_types=1);

use Mindtwo\Flipbook\Assets;
use Mindtwo\Flipbook\Builder;
use Mindtwo\Flipbook\Exceptions\ConversionFailed;
use Mindtwo\Flipbook\Manifest;
use Mindtwo\Flipbook\Options;
use Mindtwo\Flipbook\Poppler;

beforeEach(function () {
    // Set before the skip: afterEach also runs for skipped tests
    $this->target = sys_get_temp_dir().'/mt-flipbook-test-'.bin2hex(random_bytes(4));

    if (! (new Poppler)->available()) {
        $this->markTestSkipped('poppler-utils are not installed.');
    }
});

afterEach(function () {
    if (! isFlipbookTempPath($this->target ?? null)) {
        return;
    }

    Builder::deleteDirectory($this->target);
    is_file($this->target.'-tool') && unlink($this->target.'-tool');
});

/**
 * Writes an executable shell script that stands in for a poppler tool.
 */
function fakeTool(string $path, string $script): string
{
    file_put_contents($path, "#!/bin/sh\n{$script}\n");
    chmod($path, 0755);

    return $path;
}

/**
 * Failed writes raise a PHP warning before the code under test turns them into an exception.
 */
function withoutWarnings(callable $callback): mixed
{
    set_error_handler(static fn (): bool => true);

    try {
        return $callback();
    } finally {
        restore_error_handler();
    }
}

it('converts a pdf into page images, text and a manifest', function () {
    $progress = [];
    $manifest = (new Builder(new Options([200, 400])))->build(
        __DIR__.'/../fixtures/sample.pdf',
        $this->target,
        progress: function (int $done, int $total) use (&$progress) {
            $progress[] = "{$done}/{$total}";
        },
    );

    $format = (new Options)->imageFormat();

    expect($manifest->pageCount())->toBe(3)
        ->and($manifest->title)->toBe('Testmagazin')
        ->and($manifest->width)->toBe(400)
        ->and($manifest->height)->toBe(567)
        ->and($manifest->tagged)->toBeFalse()
        ->and($progress)->toBe(['1/3', '2/3', '3/3'])
        ->and($manifest->pages[0]['src'])->toBe("pages/page-001-200.{$format}")
        ->and($manifest->pages[0]['srcset'])->toBe("pages/page-001-200.{$format} 200w, pages/page-001-400.{$format} 400w")
        ->and($manifest->pages[1]['text'])->toContain('Zweiter Absatz')
        ->and(is_file("{$this->target}/pages/page-003-400.{$format}"))->toBeTrue()
        ->and(getimagesize("{$this->target}/pages/page-001-200.{$format}")[0] ?? null)->toBe(200)
        ->and(Manifest::fromJson((string) file_get_contents("{$this->target}/flipbook.json"))?->pageCount())->toBe(3);
});

it('takes the page proportions from the rendered page, including its rotation', function () {
    $manifest = (new Builder(new Options([200, 400])))->build(__DIR__.'/../fixtures/rotated.pdf', $this->target);
    $format = (new Options)->imageFormat();

    expect($manifest->width)->toBe(400)
        ->and($manifest->height)->toEqualWithDelta(282, 1) // landscape: the page is rotated by 90°
        ->and(getimagesize("{$this->target}/pages/page-001-400.{$format}")[0] ?? null)->toBe(400)
        ->and(getimagesize("{$this->target}/pages/page-001-200.{$format}")[0] ?? null)->toBe(200);
});

it('prefers an explicit title', function () {
    $manifest = (new Builder(new Options([200])))->build(__DIR__.'/../fixtures/sample.pdf', $this->target, 'Ausgabe 01');

    expect($manifest->title)->toBe('Ausgabe 01');
});

it('rejects pdfs above the page limit and leaves nothing behind', function () {
    expect(fn () => (new Builder(new Options([200], maxPages: 2)))->build(__DIR__.'/../fixtures/sample.pdf', $this->target))
        ->toThrow(ConversionFailed::class, 'limit is 2');

    expect(is_dir($this->target))->toBeFalse();
});

it('removes the target it created when the conversion fails midway', function () {
    $stop = function (int $done): void {
        if ($done === 2) {
            throw new RuntimeException('stopped');
        }
    };

    expect(fn () => (new Builder(new Options([200])))->build(__DIR__.'/../fixtures/sample.pdf', $this->target, progress: $stop))
        ->toThrow(RuntimeException::class, 'stopped');

    expect(file_exists($this->target))->toBeFalse();
});

it('empties but keeps an empty target it did not create when the conversion fails', function () {
    mkdir($this->target);
    $stop = fn (int $done) => throw new RuntimeException('stopped');

    expect(fn () => (new Builder(new Options([200])))->build(__DIR__.'/../fixtures/sample.pdf', $this->target, progress: $stop))
        ->toThrow(RuntimeException::class, 'stopped');

    expect(Builder::isEmptyDirectory($this->target))->toBeTrue();
});

it('fails when a page image cannot be written', function () {
    $format = (new Options)->imageFormat();
    mkdir("{$this->target}/page-001-200.{$format}", 0775, true);

    expect(fn () => withoutWarnings(fn () => (new Poppler(new Options([200])))->renderPage(__DIR__.'/../fixtures/sample.pdf', 1, "{$this->target}/page-001")))
        ->toThrow(ConversionFailed::class, 'page 1 could not be saved');
});

it('fails and cleans up when the manifest cannot be written', function () {
    $block = function (int $done, int $total): void {
        if ($done === $total) {
            mkdir($this->target.'/'.Manifest::FILENAME);
        }
    };

    expect(fn () => withoutWarnings(fn () => (new Builder(new Options([200])))->build(__DIR__.'/../fixtures/sample.pdf', $this->target, progress: $block)))
        ->toThrow(ConversionFailed::class, 'flipbook.json could not be written');

    expect(file_exists($this->target))->toBeFalse();
});

it('refuses a target that is not empty and leaves it untouched', function () {
    mkdir($this->target);
    file_put_contents("{$this->target}/index.html", 'live site');

    expect(fn () => (new Builder(new Options([200])))->build(__DIR__.'/../fixtures/sample.pdf', $this->target))
        ->toThrow(ConversionFailed::class, 'not empty');

    expect(scandir($this->target))->toBe(['.', '..', 'index.html'])
        ->and(file_get_contents("{$this->target}/index.html"))->toBe('live site');
});

it('removes a symbolic link without touching its target', function () {
    mkdir($this->target);
    file_put_contents("{$this->target}/keep.txt", 'keep');
    $link = "{$this->target}-link";
    symlink($this->target, $link);

    Builder::deleteDirectory($link);

    expect(is_link($link))->toBeFalse()
        ->and(file_get_contents("{$this->target}/keep.txt"))->toBe('keep');
});

it('rejects files that are not pdfs', function () {
    $file = tempnam(sys_get_temp_dir(), 'mt');
    file_put_contents((string) $file, 'no pdf');

    expect(fn () => (new Builder)->build((string) $file, $this->target))->toThrow(ConversionFailed::class, 'not a readable PDF');
    @unlink((string) $file);
});

it('reports password-protected pdfs in plain words', function () {
    $pdfinfo = fakeTool("{$this->target}-tool", 'echo "Command Line Error: Incorrect password" >&2; exit 1');

    expect(fn () => (new Poppler(new Options(binaries: ['pdfinfo' => $pdfinfo])))->info(__DIR__.'/../fixtures/sample.pdf'))
        ->toThrow(ConversionFailed::class, 'protected by a password');
});

it('keeps long tool errors short', function () {
    $pdftoppm = fakeTool("{$this->target}-tool", 'i=0; while [ $i -lt 500 ]; do echo "Syntax Error ($i): Illegal character" >&2; i=$((i+1)); done; exit 1');

    expect(fn () => (new Builder(new Options([200], binaries: ['pdftoppm' => $pdftoppm])))->build(__DIR__.'/../fixtures/sample.pdf', $this->target))
        ->toThrow(function (ConversionFailed $e) {
            expect($e->getMessage())->toBe(basename($this->target)."-tool: Syntax Error (0): Illegal character\nSyntax Error (1): Illegal character\nSyntax Error (2): Illegal character\n…");
        });
});

it('reports missing tools in plain words', function () {
    $poppler = new Poppler(new Options(binaries: ['pdfinfo' => '/nonexistent/pdfinfo']));

    expect(fn () => $poppler->info(__DIR__.'/../fixtures/sample.pdf'))
        ->toThrow(ConversionFailed::class, 'poppler-utils are not installed');
});

it('reports the tools as unavailable when one of them is missing', function () {
    expect((new Poppler)->available())->toBeTrue()
        ->and((new Poppler(new Options(binaries: ['pdftotext' => '/nonexistent/pdftotext'])))->available())->toBeFalse();
});

it('stops a tool that runs longer than the timeout', function () {
    $pdftoppm = fakeTool("{$this->target}-tool", 'exec sleep 10');
    $started = microtime(true);

    expect(fn () => (new Builder(new Options([200], processTimeout: 1, binaries: ['pdftoppm' => $pdftoppm])))->build(__DIR__.'/../fixtures/sample.pdf', $this->target))
        ->toThrow(ConversionFailed::class, basename($this->target).'-tool: timed out');

    expect(microtime(true) - $started)->toBeLessThan(5)
        ->and(file_exists($this->target))->toBeFalse();
});

it('publishes the viewer assets', function () {
    $copied = Assets::publish($this->target);

    expect($copied)->toHaveCount(2)
        ->and(file_get_contents("{$this->target}/flipbook.js"))->toContain('MtFlipbook')
        ->and(Assets::version())->toHaveLength(10);
});

it('fails when a viewer file cannot be published', function () {
    mkdir("{$this->target}/flipbook.css", 0775, true);

    expect(fn () => withoutWarnings(fn () => Assets::publish($this->target)))
        ->toThrow(RuntimeException::class, 'flipbook.css could not be written');
});
