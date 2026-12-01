<?php

declare(strict_types=1);

use Mindtwo\Flipbook\PdfInfo;

it('parses pdfinfo output', function () {
    $info = PdfInfo::fromPdfinfoOutput(<<<'TXT'
        Title:           Kundenmagazin 02/26
        Tagged:          yes
        Pages:           36
        Page size:       538.583 x 674.646 pts
        TXT);

    expect($info)->not->toBeNull()
        ->and($info->pages)->toBe(36)
        ->and($info->width)->toBe(538.583)
        ->and($info->height)->toBe(674.646)
        ->and($info->title)->toBe('Kundenmagazin 02/26')
        ->and($info->tagged)->toBeTrue();
});

it('falls back to A4 and untagged when details are missing', function () {
    $info = PdfInfo::fromPdfinfoOutput("Pages: 2\n");

    expect($info?->width)->toBe(595.0)
        ->and($info?->height)->toBe(842.0)
        ->and($info?->tagged)->toBeFalse();
});

it('reads an empty title as empty instead of taking the next line', function () {
    $info = PdfInfo::fromPdfinfoOutput("Title:          \nCreator:         Adobe InDesign 19.0\nTagged:\nPages:           4\n");

    expect($info?->title)->toBe('')
        ->and($info?->tagged)->toBeFalse()
        ->and($info?->pages)->toBe(4);
});

it('returns null without a page count', function () {
    expect(PdfInfo::fromPdfinfoOutput('Syntax Error: Couldn\'t read xref table'))->toBeNull();
});
