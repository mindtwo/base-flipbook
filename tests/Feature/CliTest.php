<?php

declare(strict_types=1);

use Mindtwo\Flipbook\Builder;
use Mindtwo\Flipbook\Manifest;
use Mindtwo\Flipbook\Poppler;

beforeEach(function () {
    // Set before the skip: afterEach also runs for skipped tests, and an empty prefix would
    // glob the working directory
    $this->target = sys_get_temp_dir().'/mt-flipbook-cli-'.bin2hex(random_bytes(4));

    if (! (new Poppler)->available()) {
        $this->markTestSkipped('poppler-utils are not installed.');
    }
});

afterEach(function () {
    if (! isFlipbookTempPath($this->target ?? null)) {
        return;
    }

    foreach (glob($this->target.'*') ?: [] as $path) {
        Builder::deleteDirectory($path);
    }
});

/**
 * @return array{0: int, 1: string}
 */
function flipbookCli(string ...$args): array
{
    $command = array_merge([PHP_BINARY, __DIR__.'/../../bin/flipbook'], $args);
    exec(implode(' ', array_map('escapeshellarg', $command)).' 2>&1', $output, $code);

    return [$code, implode("\n", $output)];
}

function flipbookTitle(string $dir): ?string
{
    return Manifest::fromJson((string) @file_get_contents($dir.'/'.Manifest::FILENAME))?->title;
}

it('builds a flipbook into a new directory', function () {
    [$code] = flipbookCli('build', __DIR__.'/../fixtures/sample.pdf', $this->target, '--widths=200', '--title=Edition 1');

    expect($code)->toBe(0)
        ->and(flipbookTitle($this->target))->toBe('Edition 1')
        ->and(glob($this->target.'.*'))->toBe([]);
});

it('accepts options with a space instead of an equals sign', function () {
    [$code] = flipbookCli('build', __DIR__.'/../fixtures/sample.pdf', $this->target, '--widths', '200', '--title', 'Edition 1');

    expect($code)->toBe(0)
        ->and(flipbookTitle($this->target))->toBe('Edition 1');
});

it('reports invalid options as an error without breaking help', function () {
    [$code, $output] = flipbookCli('build', __DIR__.'/../fixtures/sample.pdf', $this->target, '--widths=abc');
    [$helpCode] = flipbookCli('help', '--widths=abc');

    expect($code)->toBe(1)
        ->and($output)->toBe('Error: At least one image width of 100 px or more is required.')
        ->and($helpCode)->toBe(0)
        ->and(glob($this->target.'*'))->toBe([]);
});

it('replaces an existing flipbook once the new one is complete', function () {
    flipbookCli('build', __DIR__.'/../fixtures/sample.pdf', $this->target, '--widths=200', '--title=Edition 1');
    [$code] = flipbookCli('build', __DIR__.'/../fixtures/sample.pdf', $this->target, '--widths=200', '--title=Edition 2');

    expect($code)->toBe(0)
        ->and(flipbookTitle($this->target))->toBe('Edition 2')
        ->and(glob($this->target.'.*'))->toBe([]);
});

it('keeps the current flipbook when the new conversion fails', function () {
    flipbookCli('build', __DIR__.'/../fixtures/sample.pdf', $this->target, '--widths=200', '--title=Edition 1');
    $broken = tempnam(sys_get_temp_dir(), 'mt');
    file_put_contents((string) $broken, 'no pdf');

    [$code] = flipbookCli('build', (string) $broken, $this->target, '--widths=200');
    @unlink((string) $broken);

    expect($code)->toBe(1)
        ->and(flipbookTitle($this->target))->toBe('Edition 1')
        ->and(glob($this->target.'.*'))->toBe([]);
});

it('refuses a directory that is not empty and holds no flipbook', function () {
    mkdir($this->target);
    file_put_contents("{$this->target}/index.php", '<?php // live site');

    [$code, $output] = flipbookCli('build', __DIR__.'/../fixtures/sample.pdf', $this->target, '--widths=200');

    expect($code)->toBe(1)
        ->and($output)->toContain('holds no flipbook')
        ->and(scandir($this->target))->toBe(['.', '..', 'index.php'])
        ->and(glob($this->target.'.*'))->toBe([]);
});
