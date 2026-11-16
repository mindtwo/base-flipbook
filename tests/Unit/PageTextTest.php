<?php

declare(strict_types=1);

use Mindtwo\Flipbook\PageText;

it('joins lines of a block into one paragraph', function () {
    expect(PageText::paragraphs("Erste Zeile\nzweite Zeile\n\nNeuer Absatz"))
        ->toBe(['Erste Zeile zweite Zeile', 'Neuer Absatz']);
});

it('removes hyphenation at line ends and soft hyphens', function () {
    expect(PageText::clean("Ein lan-\nger Text mit wei\u{00AD}chem Trennstrich"))
        ->toBe('Ein langer Text mit weichem Trennstrich');
});

it('keeps real hyphens before capitalised words', function () {
    expect(PageText::clean("Long-\nHair-Pflege"))->toBe('Long- Hair-Pflege');
});

it('drops empty blocks and normalises whitespace', function () {
    expect(PageText::paragraphs("  \n\n\t Text   mit   Lücken \n\n\n"))->toBe(['Text mit Lücken']);
});
