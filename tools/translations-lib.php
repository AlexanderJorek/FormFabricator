<?php

/**
 * What the translations in languages/ need: strings of the .pot that a .po lacks or leaves untranslated, entries whose
 * string is gone, and a .mo that isn't compiled from its .po. The release build lists it at its end,
 * `php tools/translations.php` on its own. Dev tooling, never shipped.
 */

// Dev-only command-line tooling: file and process access is its job, without WordPress's APIs. The security linter's
// warning-only sniffs for that are off here; its error-level checks still apply.
// phpcs:disable PHPCS_SecurityAudit.BadFunctions.CallbackFunctions.WarnCallbackFunctions
// phpcs:disable PHPCS_SecurityAudit.BadFunctions.FilesystemFunctions.WarnFilesystem
// phpcs:disable WordPress.WP.AlternativeFunctions

/** Strings of each kind listed by name; the rest are counted. */
const FABTR_LISTED = 15;

/**
 * Reads a PO catalogue, values still escaped. The header and obsolete entries ("#~") are left out.
 *
 * @param string $po The file's content.
 * @return array<string, array{text: string, done: bool, fuzzy: bool, name: bool}> Context, string and plural as one key =>
 *     entry: `done` when every form is translated, `name` for the plugin header's author and links.
 */
function fabtrEntries(string $po): array
{
    $entries = [];
    foreach (preg_split('/\n[ \t]*\n/', str_replace("\r\n", "\n", $po)) ?: [] as $block) {
        $values = [];
        $field  = null;
        $fuzzy  = false;
        $name   = false;
        foreach (explode("\n", $block) as $line) {
            $line = trim($line);
            if (preg_match('/^(msgctxt|msgid|msgid_plural|msgstr(?:\[\d+\])?)\s+"(.*)"$/', $line, $m)) {
                $field          = $m[1];
                $values[$field] = $m[2];
            } elseif ($field !== null && preg_match('/^"(.*)"$/', $line, $m)) {
                $values[$field] .= $m[1];
            } elseif (preg_match('/^#,.*\bfuzzy\b/', $line)) {
                $fuzzy = true;
            } elseif (preg_match('/^#\. (?:Plugin URI|Author|Author URI) of the plugin$/', $line)) {
                $name = true;
            }
        }
        if (($values['msgid'] ?? '') === '') {
            continue;
        }
        $forms = array_filter($values, static fn(string $key): bool => str_starts_with($key, 'msgstr'), ARRAY_FILTER_USE_KEY);
        $key   = ($values['msgctxt'] ?? '') . "\x04" . $values['msgid'] . "\0" . ($values['msgid_plural'] ?? '');

        $entries[$key] = [
            'text'  => $values['msgid'],
            'done'  => $forms !== [] && !in_array('', $forms, true),
            'fuzzy' => $fuzzy,
            'name'  => $name,
        ];
    }
    return $entries;
}

/**
 * Compares a translation with the template.
 *
 * @param string $pot The .pot's content.
 * @param string $po  The .po's content.
 * @return array{missing: string[], untranslated: string[], fuzzy: string[], obsolete: string[]} The strings of each kind.
 */
function fabtrCompare(string $pot, string $po): array
{
    $result = ['missing' => [], 'untranslated' => [], 'fuzzy' => [], 'obsolete' => []];
    $source = fabtrEntries($pot);
    $target = fabtrEntries($po);
    foreach ($source as $key => ['text' => $text, 'name' => $name]) {
        // The author's name and the plugin's links read the same in every language.
        if ($name) {
            continue;
        }
        $entry = $target[$key] ?? null;
        if ($entry === null) {
            $result['missing'][] = $text;
        } elseif ($entry['fuzzy']) {
            $result['fuzzy'][] = $text;
        } elseif (!$entry['done']) {
            $result['untranslated'][] = $text;
        }
    }
    $result['obsolete'] = array_column(array_diff_key($target, $source), 'text');
    return $result;
}

/**
 * Whether $po's .mo is what languages/compile-mo.php makes of it now.
 */
function fabtrCompiled(string $root, string $po): bool
{
    $dir = sys_get_temp_dir() . '/fabtr-' . bin2hex(random_bytes(8));
    mkdir($dir);
    copy($po, $dir . '/t.po');
    $code    = fabbuildRun([PHP_BINARY, $root . '/languages/compile-mo.php', $dir . '/t.po'])['code'];
    $current = $code === 0 ? file_get_contents($dir . '/t.mo') : null;
    foreach (['t.po', 't.mo'] as $file) {
        if (is_file($dir . '/' . $file)) {
            unlink($dir . '/' . $file);
        }
    }
    rmdir($dir);
    $mo = substr($po, 0, -3) . '.mo';
    return is_file($mo) && file_get_contents($mo) === $current;
}

/**
 * Prints what each translation in languages/ needs, or one line when none needs anything. Never fails a build: the
 * translations don't ship, and a string without one shows in English.
 */
function fabtrPrint(string $root): void
{
    $titles = [
        'missing'      => 'new, not in the file yet',
        'untranslated' => 'in the file without a translation',
        'fuzzy'        => 'marked fuzzy, so left out of the .mo',
        'obsolete'     => 'no longer used by the plugin, can be removed',
    ];
    $pot = (string) file_get_contents($root . '/languages/formfabricator.pot');
    foreach (glob($root . '/languages/*.po') ?: [] as $po) {
        $name     = 'languages/' . basename($po);
        $found    = array_filter(fabtrCompare($pot, (string) file_get_contents($po)));
        $compiled = fabtrCompiled($root, $po);
        if ($found === [] && $compiled) {
            fabbuildSay('Translation up to date: ' . $name, 'green');
            continue;
        }
        fabbuildSay('Translation needs an update: ' . $name, 'yellow');
        foreach ($found as $kind => $texts) {
            fabbuildSay('  ' . count($texts) . ' ' . $titles[$kind] . ':', 'yellow');
            foreach (array_slice($texts, 0, FABTR_LISTED) as $text) {
                fabbuildSay('    "' . (preg_match('/^.{101}/u', $text) ? preg_replace('/^(.{100}).*$/u', '$1…', $text) : $text) . '"', 'yellow');
            }
            if (count($texts) > FABTR_LISTED) {
                fabbuildSay('    and ' . (count($texts) - FABTR_LISTED) . ' more', 'yellow');
            }
        }
        if (!$compiled) {
            fabbuildSay('  The .mo is not compiled from this .po.', 'yellow');
        }
        fabbuildSay('  After editing: php languages/compile-mo.php ' . $name . ', then import the .po on translate.wordpress.org.', 'yellow');
    }
}
