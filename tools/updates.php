<?php

/**
 * Lists newer versions of, and known vulnerabilities in, what this repository depends on (tools/updates-lib.php). The
 * release build and CI run the same check. Always exits 0. Dev tooling, never shipped.
 *
 * Usage: php tools/updates.php
 */

// A dev-only command-line tool: file access is its job. The security linter's warning-only sniff for that is off here; its
// error-level checks still apply.
// phpcs:disable PHPCS_SecurityAudit.BadFunctions.FilesystemFunctions.WarnFilesystem

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require __DIR__ . '/build-lib.php';
require __DIR__ . '/testdb.php';
require __DIR__ . '/plugincheck-lib.php';
require __DIR__ . '/updates-lib.php';

fabupdPrint(fabupdCheck(fabbuildSlashes(dirname(__DIR__)), require __DIR__ . '/build-config.php'));
