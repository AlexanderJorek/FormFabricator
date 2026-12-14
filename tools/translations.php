<?php

/**
 * Lists what the translations in languages/ need (tools/translations-lib.php), against the .pot as it is on disk:
 * after changing a string, run languages/make-pot.php first. The release build prints the same list. Always exits 0.
 * Dev tooling, never shipped.
 *
 * Usage: php tools/translations.php
 */

// phpcs:disable PHPCS_SecurityAudit.BadFunctions.FilesystemFunctions.WarnFilesystem -- file access is this tool's job.

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require __DIR__ . '/build-lib.php';
require __DIR__ . '/translations-lib.php';

fabtrPrint(fabbuildSlashes(dirname(__DIR__)));
