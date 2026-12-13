<?php

/**
 * Looks for newer versions of everything this repository pins: Composer and npm packages, the packages placed by hand
 * (vendor/altcha, assets/vendor/fontawesome), the build's downloads (WP-CLI, Plugin Check, MariaDB) and the GitHub
 * Actions of the CI workflow; and for known vulnerabilities in the Composer and npm packages, dev ones included.
 *
 * The release build runs it first and repeats what it found at its end, `php tools/updates.php` runs it alone, and CI
 * shows the same as warnings. It never fails any of them: an update is work to plan, and a package published an hour
 * ago must not stop a release. (A vulnerability in a package that ships does stop it, through the build's own
 * `composer audit` gate.) An update that can't be taken yet is named in tools/build-config.php (heldUpdates) with the
 * reason. Dev tooling, never shipped.
 */

// A dev-only command-line tool: file and network access is its job, without WordPress's APIs. The security linter's
// warning-only sniffs for that are off here; its error-level checks still apply.
// phpcs:disable PHPCS_SecurityAudit.BadFunctions.CallbackFunctions.WarnCallbackFunctions
// phpcs:disable PHPCS_SecurityAudit.BadFunctions.FilesystemFunctions.WarnFilesystem
// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged
// phpcs:disable WordPress.WP.AlternativeFunctions

/**
 * Runs every check. A source that can't be reached is listed under "unchecked" instead of passing as up to date.
 *
 * @param string $root   Repository root.
 * @param array  $config tools/build-config.php.
 * @return array{updates: string[], held: string[], advisories: string[], unchecked: string[]} Lines to print.
 */
function fabupdCheck(string $root, array $config): array
{
    $found      = [];
    $advisories = [];
    $unchecked  = [];

    // Minor and patch updates of every package, major ones only of those composer.json names: what an indirect package
    // may move to is decided by the package that requires it.
    foreach ([['--minor-only'], ['--major-only', '--direct']] as $scope) {
        $report = fabupdJson(fabbuildRun(fabbuildTool('composer', ['outdated', '--locked', '--format=json', '--no-interaction', ...$scope]), $root)['output']);
        if (!isset($report['locked'])) {
            $unchecked[] = 'Composer packages (composer outdated ' . implode(' ', $scope) . ')';
            continue;
        }
        array_push($found, ...fabupdComposer($report));
    }

    $pins = [
        ...fabupdNpmPins((string) file_get_contents($root . '/package.json'), (string) file_get_contents($root . '/package-lock.json')),
        ...fabupdVendoredPins($root, $config['handVendored']),
        ...fabupdActionPins((string) file_get_contents($root . '/.github/workflows/tests.yml')),
        ['name' => 'WP-CLI', 'have' => FABPC_WP_CLI_VERSION, 'source' => 'github', 'id' => 'wp-cli/wp-cli', 'where' => 'tools/plugincheck-lib.php'],
        ['name' => 'Plugin Check', 'have' => FABPC_PLUGIN_CHECK_VERSION, 'source' => 'wporg', 'id' => 'plugin-check', 'where' => 'tools/plugincheck-lib.php'],
        ['name' => 'MariaDB', 'have' => FABTESTDB_VERSION, 'source' => 'mariadb', 'id' => FABTESTDB_VERSION, 'where' => 'tools/testdb.php'],
    ];
    $latest = [];
    foreach ($pins as $pin) {
        $key            = $pin['source'] . ' ' . $pin['id'];
        $latest[$key] ??= fabupdLatest($pin['source'], $pin['id']);
        if ($latest[$key] === '') {
            $unchecked[] = $pin['name'];
        } elseif (version_compare($latest[$key], $pin['have'], '>')) {
            $found[] = ['name' => $pin['name'], 'have' => $pin['have'], 'latest' => $latest[$key], 'where' => $pin['where']];
        }
    }

    $audit = fabupdJson(fabbuildRun(fabbuildTool('composer', ['audit', '--locked', '--format=json', '--no-interaction']), $root)['output']);
    if (isset($audit['advisories'])) {
        array_push($advisories, ...fabupdComposerAdvisories($audit));
    } else {
        $unchecked[] = 'Composer vulnerabilities (composer audit)';
    }
    $audit = fabupdJson(fabbuildRun(fabbuildTool('npm', ['audit', '--json']), $root)['output']);
    if (isset($audit['vulnerabilities'])) {
        array_push($advisories, ...fabupdNpmAdvisories($audit));
    } else {
        $unchecked[] = 'npm vulnerabilities (npm audit)';
    }

    return fabupdSort($found, $config['heldUpdates']) + ['advisories' => $advisories, 'unchecked' => array_values(array_unique($unchecked))];
}

/**
 * The JSON object in a tool's output, past any notice printed before it; [] when there is none.
 */
function fabupdJson(string $output): array
{
    $start = strpos($output, '{');
    $data  = $start === false ? null : json_decode(substr($output, $start, (int) strrpos($output, '}') - $start + 1), true);
    return is_array($data) ? $data : [];
}

/**
 * The packages in a `composer outdated --locked --format=json` report.
 *
 * @return array<int, array{name: string, have: string, latest: string, where: string}>
 */
function fabupdComposer(array $report): array
{
    $found = [];
    foreach ($report['locked'] as $package) {
        $have   = ltrim((string) $package['version'], 'v');
        $latest = ltrim((string) $package['latest'], 'v');
        if (version_compare($latest, $have, '>')) {
            $found[] = ['name' => (string) $package['name'], 'have' => $have, 'latest' => $latest, 'where' => 'composer.json'];
        }
    }
    return $found;
}

/**
 * The npm packages package.json names, at the version the lock file installs. Asked from the registry, not through
 * `npm outdated`: that leaves out a release the local Node.js is too old for, so the update would go unseen.
 *
 * @return array<int, array{name: string, have: string, source: string, id: string, where: string}>
 */
function fabupdNpmPins(string $packageJson, string $lockJson): array
{
    $package = fabupdJson($packageJson);
    $lock    = fabupdJson($lockJson);
    $pins    = [];
    foreach (array_keys(($package['dependencies'] ?? []) + ($package['devDependencies'] ?? [])) as $name) {
        $pins[] = [
            'name'   => (string) $name,
            'have'   => (string) ($lock['packages']['node_modules/' . $name]['version'] ?? '0'),
            'source' => 'npm',
            'id'     => (string) $name,
            'where'  => 'package.json',
        ];
    }
    return $pins;
}

/**
 * The packages placed by hand, at the version their VERSION file's first line names.
 *
 * @param array $vendored handVendored of tools/build-config.php.
 * @return array<int, array{name: string, have: string, source: string, id: string, where: string}>
 */
function fabupdVendoredPins(string $root, array $vendored): array
{
    $pins = [];
    foreach ($vendored as $package) {
        $first  = (string) strtok((string) file_get_contents($root . '/' . $package['path'] . '/VERSION'), "\r\n");
        $pins[] = [
            'name'   => $package['npm'],
            'have'   => trim(substr($first, (int) strrpos($first, ' '))),
            'source' => 'npm',
            'id'     => $package['npm'],
            'where'  => $package['path'],
        ];
    }
    return $pins;
}

/**
 * The actions a workflow uses, each once, at the release named in the comment behind its pinned commit.
 *
 * @return array<int, array{name: string, have: string, source: string, id: string, where: string}>
 */
function fabupdActionPins(string $workflow): array
{
    preg_match_all('~uses:\s*([\w.-]+/[\w.-]+)@[0-9a-f]{40}\s*#\s*v?([\d.]+)~', $workflow, $matches, PREG_SET_ORDER);
    $pins = [];
    foreach ($matches as [, $name, $version]) {
        $pins[$name . ' ' . $version] = [
            'name'   => $name,
            'have'   => $version,
            'source' => 'github',
            'id'     => $name,
            'where'  => '.github/workflows/tests.yml',
        ];
    }
    return array_values($pins);
}

/**
 * The newest release of $id, without a leading "v"; '' when it can't be read. MariaDB's is the newest of the same
 * long-term series ("11.4"), since a new series is a decision, not an update.
 */
function fabupdLatest(string $source, string $id): string
{
    $version = '';
    if ($source === 'npm') {
        $version = (string) (fabupdJson(fabupdGet('https://registry.npmjs.org/' . $id . '/latest'))['version'] ?? '');
    } elseif ($source === 'wporg') {
        $version = (string) (fabupdJson(fabupdGet('https://api.wordpress.org/plugins/info/1.0/' . $id . '.json'))['version'] ?? '');
    } elseif ($source === 'mariadb') {
        $series   = implode('.', array_slice(explode('.', $id), 0, 2));
        $releases = array_map('strval', array_keys(fabupdJson(fabupdGet('https://downloads.mariadb.org/rest-api/mariadb/' . $series . '/'))['releases'] ?? []));
        usort($releases, 'version_compare');
        $version = (string) end($releases);
    } elseif ($source === 'github') {
        // The page redirects to the newest release's tag. GitHub's API would name it too, but allows 60 requests an hour.
        $headers  = @get_headers('https://github.com/' . $id . '/releases/latest', true, fabupdContext(false));
        $location = is_array($headers) ? ($headers['Location'] ?? $headers['location'] ?? '') : '';
        $version  = preg_match('~/releases/tag/v?([\d.]+)$~', is_array($location) ? (string) end($location) : (string) $location, $m) === 1 ? $m[1] : '';
    }
    return preg_match('~^v?(\d[\w.+-]*)$~', $version, $m) === 1 ? $m[1] : '';
}

function fabupdGet(string $url): string
{
    return (string) @file_get_contents($url, false, fabupdContext(true));
}

/**
 * @return resource
 */
function fabupdContext(bool $follow)
{
    return stream_context_create(['http' => ['user_agent' => 'FormFabricator-build', 'timeout' => 15, 'follow_location' => $follow ? 1 : 0]]);
}

/**
 * The advisories in a `composer audit --format=json` report, as lines.
 *
 * @return string[]
 */
function fabupdComposerAdvisories(array $audit): array
{
    $lines = [];
    foreach ($audit['advisories'] as $name => $advisories) {
        foreach ($advisories as $advisory) {
            $lines[] = $name . ' (' . ($advisory['severity'] ?? 'unrated') . '): ' . $advisory['title'] . ' ' . ($advisory['link'] ?? '');
        }
    }
    return $lines;
}

/**
 * The advisories in an `npm audit --json` report, as lines. A "via" entry that is a name, not an advisory, repeats one
 * listed under that package.
 *
 * @return string[]
 */
function fabupdNpmAdvisories(array $audit): array
{
    $lines = [];
    foreach ($audit['vulnerabilities'] as $name => $vulnerability) {
        foreach ($vulnerability['via'] as $advisory) {
            if (is_array($advisory)) {
                $lines[] = $name . ' (' . $advisory['severity'] . '): ' . $advisory['title'] . ' ' . $advisory['url'];
            }
        }
    }
    return $lines;
}

/**
 * Splits what was found into updates to take and those held back. A hold covers its "from" version and everything above;
 * an update below it shows if it is in $found, which names only the newest release of anything but a Composer package.
 *
 * @param array<int, array{name: string, have: string, latest: string, where: string}> $found
 * @param array<string, array{from: string, reason: string}>                           $holds
 * @return array{updates: string[], held: string[]}
 */
function fabupdSort(array $found, array $holds): array
{
    $updates = [];
    $held    = [];
    foreach ($found as $update) {
        $line = $update['name'] . ' ' . $update['have'] . ' -> ' . $update['latest'];
        $hold = $holds[$update['name']] ?? null;
        if ($hold !== null && version_compare($update['latest'], $hold['from'], '>=')) {
            $held[] = $line . ': ' . $hold['reason'];
        } else {
            $updates[] = $line . ' (' . $update['where'] . ')';
        }
    }
    return ['updates' => $updates, 'held' => $held];
}

/**
 * Prints a result of fabupdCheck(); in GitHub Actions also as warnings on the run's page.
 */
function fabupdPrint(array $result): void
{
    $sections = [
        'advisories' => ['Known vulnerabilities:', 'red'],
        'updates'    => ['Updates available:', 'yellow'],
        'unchecked'  => ['Could not be checked:', 'yellow'],
        'held'       => ['Held back (tools/build-config.php, heldUpdates):', 'grey'],
    ];
    foreach ($sections as $key => [$title, $colour]) {
        if ($result[$key] === []) {
            continue;
        }
        fabbuildSay($title, $colour);
        foreach ($result[$key] as $line) {
            fabbuildSay('  ' . $line, $colour);
        }
        if ($key !== 'held' && getenv('GITHUB_ACTIONS') === 'true') {
            fabbuildSay('::warning title=' . rtrim($title, ':') . '::' . str_replace(['%', "\r", "\n"], ['%25', '', '%0A'], implode("\n", $result[$key])));
        }
    }
    if ($result['advisories'] === [] && $result['updates'] === [] && $result['unchecked'] === []) {
        fabbuildSay('Every dependency and tool is up to date.', 'green');
    }
}
