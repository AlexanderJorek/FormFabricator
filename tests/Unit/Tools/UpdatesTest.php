<?php

namespace FabricatorForms\Tests\Unit\Tools;

use FabricatorForms\Tests\Support\TestCase;

/**
 * The update check (tools/updates-lib.php) without the network: which versions it reads from this repository's own
 * files, and what it makes of the tools' reports.
 */
final class UpdatesTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::ROOT . '/tools/updates-lib.php';
    }

    public function testEveryActionOfTheWorkflowIsChecked(): void
    {
        $workflow = (string) file_get_contents(self::ROOT . '/.github/workflows/tests.yml');
        preg_match_all('~uses:\s*([^@\s]+)@~', $workflow, $used);

        $names = array_column(fabupdActionPins($workflow), 'name');
        self::assertNotEmpty($names);
        self::assertEqualsCanonicalizing(array_values(array_unique($used[1])), $names);
    }

    public function testEveryNpmPackageIsCheckedAtItsInstalledVersion(): void
    {
        $package = (string) file_get_contents(self::ROOT . '/package.json');
        $pins    = fabupdNpmPins($package, (string) file_get_contents(self::ROOT . '/package-lock.json'));

        self::assertSame(array_keys(json_decode($package, true)['devDependencies']), array_column($pins, 'name'));
        foreach ($pins as $pin) {
            self::assertMatchesRegularExpression('~^[1-9]\d*\.\d+\.\d+$~', $pin['have'], $pin['name']);
        }
    }

    public function testEveryHandVendoredPackageIsCheckedAtItsVersion(): void
    {
        $vendored = (require self::ROOT . '/tools/build-config.php')['handVendored'];
        $pins     = fabupdVendoredPins(self::ROOT, $vendored);

        self::assertSame(array_column($vendored, 'npm'), array_column($pins, 'name'));
        foreach ($pins as $pin) {
            self::assertMatchesRegularExpression('~^\d+\.\d+\.\d+$~', $pin['have'], $pin['name']);
        }
    }

    public function testComposerReportsOnlyNewerVersions(): void
    {
        $found = fabupdComposer(['locked' => [
            ['name' => 'a/newer', 'version' => 'v2.13.1', 'latest' => 'v2.15.0'],
            ['name' => 'a/older', 'version' => '3.0.0', 'latest' => '2.9.0'],
        ]]);
        self::assertSame([['name' => 'a/newer', 'have' => '2.13.1', 'latest' => '2.15.0', 'where' => 'composer.json']], $found);
    }

    public function testAHoldCoversItsVersionAndAboveOnly(): void
    {
        $update = static fn(string $latest): array => [['name' => 'a/b', 'have' => '3.1.0', 'latest' => $latest, 'where' => 'composer.json']];
        $holds  = ['a/b' => ['from' => '4.0.0', 'reason' => 'c needs 3.']];

        self::assertSame(['updates' => [], 'held' => ['a/b 3.1.0 -> 4.0.0: c needs 3.']], fabupdSort($update('4.0.0'), $holds));
        self::assertSame(['updates' => ['a/b 3.1.0 -> 3.2.0 (composer.json)'], 'held' => []], fabupdSort($update('3.2.0'), $holds));
    }

    public function testAdvisoriesAreListedOnce(): void
    {
        self::assertSame(
            ['a/b (high): Title https://example.test/1'],
            fabupdComposerAdvisories(['advisories' => ['a/b' => [['severity' => 'high', 'title' => 'Title', 'link' => 'https://example.test/1']]]])
        );
        self::assertSame(
            ['undici (high): Title https://example.test/2'],
            fabupdNpmAdvisories(['vulnerabilities' => [
                'jsdom'  => ['via' => ['undici']],
                'undici' => ['via' => [['severity' => 'high', 'title' => 'Title', 'url' => 'https://example.test/2']]],
            ]])
        );
    }

    public function testJsonIsReadPastANotice(): void
    {
        self::assertSame(['a' => 1], fabupdJson("Warning: something\n{\"a\": 1}\n"));
        self::assertSame([], fabupdJson('no network'));
    }
}
