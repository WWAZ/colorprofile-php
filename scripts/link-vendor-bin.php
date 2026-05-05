<?php

declare(strict_types=1);

/**
 * Composer 2.2+ does not install the root package's `bin` entries into vendor/bin.
 * This script restores vendor/bin/colorprofile so README and tooling keep working.
 *
 * @see https://getcomposer.org/doc/articles/vendor-binaries.md
 */

$root = dirname(__DIR__);
$source = $root . '/bin/colorprofile';
$binDir = $root . '/vendor/bin';
$link = $binDir . '/colorprofile';

if (! is_file($source)) {
    exit(0);
}

if (! is_dir($binDir)) {
    if (! mkdir($binDir, 0755, true) && ! is_dir($binDir)) {
        fwrite(STDERR, "Could not create directory: {$binDir}\n");
        exit(1);
    }
}

@unlink($link);
$absSource = realpath($source);
if ($absSource === false) {
    exit(0);
}

$ok = false;
if (PHP_OS_FAMILY === 'Windows') {
    $ok = @symlink($absSource, $link) || @copy($absSource, $link);
} else {
    $ok = symlink($absSource, $link);
}

if (! $ok) {
    fwrite(STDERR, "Could not link colorprofile into vendor/bin\n");
    exit(1);
}

if (PHP_OS_FAMILY !== 'Windows') {
    @chmod($link, 0755);
}
