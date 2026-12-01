<?php

declare(strict_types=1);

use Mindtwo\Flipbook\Html;
use Mindtwo\Flipbook\Manifest;
use Mindtwo\Flipbook\Options;

function manifest(): Manifest
{
    return new Manifest('Magazin', 539, 675, false, [
        ['number' => 1, 'src' => 'pages/page-001-800.webp', 'srcset' => 'pages/page-001-800.webp 800w', 'text' => "Titel\n\nZweiter <Absatz>"],
        ['number' => 2, 'src' => 'pages/page-002-800.webp', 'srcset' => '', 'text' => ''],
    ]);
}

it('round-trips the manifest through json', function () {
    $copy = Manifest::fromJson(manifest()->toJson());

    expect($copy?->toArray())->toBe(manifest()->toArray())
        ->and(Manifest::fromJson('not json'))->toBeNull()
        ->and(Manifest::fromJson('{"title":"x"}'))->toBeNull();
});

it('renders the viewer with an escaped server-side text version', function () {
    $html = Html::viewer(manifest(), '/flipbooks/a/flipbook.json', [
        'id' => 'fb-1',
        'pdf_url' => '/assets/magazin.pdf',
        'pdf_size' => '2,6 MB',
    ]);

    expect($html)
        ->toContain('data-flipbook-src="/flipbooks/a/flipbook.json"')
        ->toContain('data-pdf="/assets/magazin.pdf"')
        ->toContain('data-pdf-size="2,6 MB"')
        ->toContain('<p class="mt-flipbook__title">Magazin</p>')
        ->toContain('<a class="mt-flipbook__download" href="/assets/magazin.pdf" download>')
        ->toContain('<span class="mt-flipbook__download-label">PDF herunterladen</span><span class="mt-flipbook__download-size">2,6 MB</span></a>')
        ->toContain('<h2>Seite 1</h2><p>Titel</p><p>Zweiter &lt;Absatz&gt;</p>')
        ->toContain('<p>Diese Seite enthält keinen Text.</p>')
        ->not->toContain('<Absatz>');
});

it('renders the page headings at the requested level', function () {
    expect(Html::viewer(manifest(), '/f.json', ['heading_level' => 3]))->toContain('<h3>Seite 1</h3>')->not->toContain('<h2>')
        ->and(Html::viewer(manifest(), '/f.json', ['heading_level' => 9]))->toContain('<h6>Seite 1</h6>');
});

it('omits the download when no pdf url is given and speaks english on request', function () {
    $html = Html::viewer(manifest(), '/f.json', ['lang' => 'en', 'pdf_size' => '1 MB']);

    expect($html)->not->toContain('data-pdf')
        ->not->toContain('mt-flipbook__download')
        ->toContain('<div class="mt-flipbook__header"><p class="mt-flipbook__title">Magazin</p></div>')
        ->toContain('<h2>Page 1</h2>');
});

it('renders a placeholder that keeps the pdf reachable', function () {
    $html = Html::placeholder(['title' => 'Magazin', 'processing' => true, 'pdf_url' => '/m.pdf', 'pdf_size' => '2 MB']);

    expect($html)->toContain('wird gerade vorbereitet')
        ->toContain('<a href="/m.pdf" download>PDF herunterladen (2 MB)</a>');
});

it('formats file sizes per language', function () {
    expect(Html::fileSize(2_726_297))->toBe('2,6 MB')
        ->and(Html::fileSize(2_726_297, 'en'))->toBe('2.6 MB')
        ->and(Html::fileSize(512_000))->toBe('500 KB')
        ->and(Html::fileSize(300))->toBe('1 KB')
        ->and(Html::fileSize(0))->toBe('');
});

it('maps the configuration array and ignores empty binaries', function () {
    $options = Options::fromArray([
        'widths' => [400],
        'process_timeout' => 30,
        'binaries' => ['pdfinfo' => '', 'pdftoppm' => '/opt/poppler/pdftoppm'],
    ]);

    expect($options->widths)->toBe([400])
        ->and($options->processTimeout)->toBe(30)
        ->and($options->binary('pdfinfo'))->toBe('pdfinfo')
        ->and($options->binary('pdftoppm'))->toBe('/opt/poppler/pdftoppm');
});

it('sorts widths and rejects unusable ones', function () {
    expect((new Options([1600, 800, 800, 20]))->widths)->toBe([800, 1600]);
    new Options([10]);
})->throws(InvalidArgumentException::class);
