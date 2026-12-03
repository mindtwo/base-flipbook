<?php

declare(strict_types=1);

/**
 * Guards the cleanup in afterEach hooks: they may only delete what a test created in the temp
 * directory, never the working directory.
 */
function isFlipbookTempPath(mixed $path): bool
{
    return is_string($path) && str_starts_with($path, sys_get_temp_dir().'/mt-flipbook-');
}
