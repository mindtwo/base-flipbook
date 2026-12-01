<?php

declare(strict_types=1);

arch('source files declare strict types')
    ->expect('Mindtwo\Flipbook')
    ->toUseStrictTypes();

arch('the core has no framework dependencies')
    ->expect('Mindtwo\Flipbook')
    ->not->toUse(['Statamic', 'Illuminate', 'WP_Error', 'TYPO3']);

arch('no debugging calls')
    ->expect(['dd', 'dump', 'var_dump', 'print_r', 'ray'])
    ->not->toBeUsed();
