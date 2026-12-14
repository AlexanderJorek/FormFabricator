<?php

namespace FabricatorForms\Tests\Unit\Tools;

use FabricatorForms\Tests\Support\TestCase;

/**
 * The translation check (tools/translations-lib.php): which strings it finds in need of a translator.
 */
final class TranslationsTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::ROOT . '/tools/translations-lib.php';
    }

    public function testEachKindOfStringInNeedOfWorkIsFound(): void
    {
        $header = "msgid \"\"\nmsgstr \"\"\n\"Language: de_DE\\n\"\n\n";
        $pot    = $header . implode("\n\n", [
            "msgid \"Done\"\nmsgstr \"\"",
            "msgid \"New\"\nmsgstr \"\"",
            "msgid \"Empty\"\nmsgstr \"\"",
            "#, php-format\nmsgid \"Draft %s\"\nmsgstr \"\"",
            "msgctxt \"verb\"\nmsgid \"Done\"\nmsgstr \"\"",
            "msgid \"%d form\"\nmsgid_plural \"%d forms\"\nmsgstr[0] \"\"\nmsgstr[1] \"\"",
            "msgid \"\"\n\"Wrapped \"\n\"line\"\nmsgstr \"\"",
            "#. Plugin URI of the plugin\nmsgid \"https://example.org/plugin\"\nmsgstr \"\"",
        ]) . "\n";
        $po = $header . implode("\r\n\r\n", [
            "msgid \"Done\"\r\nmsgstr \"Fertig\"",
            "msgid \"Empty\"\r\nmsgstr \"\"",
            "#, fuzzy, php-format\r\nmsgid \"Draft %s\"\r\nmsgstr \"Entwurf %s\"",
            "msgid \"%d form\"\r\nmsgid_plural \"%d forms\"\r\nmsgstr[0] \"%d Formular\"\r\nmsgstr[1] \"\"",
            "msgid \"Wrapped line\"\r\nmsgstr \"\"\r\n\"Umbrochene Zeile\"",
            "msgid \"Gone\"\r\nmsgstr \"Weg\"",
            "#~ msgid \"Long gone\"\r\n#~ msgstr \"Lange weg\"",
        ]) . "\r\n";

        self::assertSame([
            'missing'      => ['New', 'Done'],
            'untranslated' => ['Empty', '%d form'],
            'fuzzy'        => ['Draft %s'],
            'obsolete'     => ['Gone'],
        ], fabtrCompare($pot, $po));
    }

    public function testEveryStringOfThePotIsRead(): void
    {
        $pot = (string) file_get_contents(self::ROOT . '/languages/formfabricator.pot');
        // The header is the one msgid that is no string.
        self::assertCount(preg_match_all('/^msgid /m', $pot) - 1, fabtrEntries($pot));
    }

    public function testAMoIsCurrentOnlyAsCompiledFromItsPo(): void
    {
        $dir = sys_get_temp_dir() . '/fabtr-test-' . bin2hex(random_bytes(8));
        mkdir($dir);
        $po = $dir . '/x.po';
        try {
            file_put_contents($po, "msgid \"Done\"\nmsgstr \"Fertig\"\n");
            self::assertFalse(self::compiled($po), 'no .mo yet');
            self::runPhp([self::ROOT . '/languages/compile-mo.php', $po]);
            self::assertTrue(self::compiled($po));
            file_put_contents($po, "msgid \"Done\"\nmsgstr \"Erledigt\"\n");
            self::assertFalse(self::compiled($po), 'the .po changed since');
        } finally {
            array_map('unlink', glob($dir . '/*') ?: []);
            rmdir($dir);
        }
    }

    /**
     * fabtrCompiled() in a PHP process of its own. It starts a process with its output going to a file, which Patchwork
     * (Brain Monkey's) breaks here on Linux: it wraps every file this process opens, and the file handed on is closed.
     */
    private static function compiled(string $po): bool
    {
        $code = 'require $argv[1] . "/tools/build-lib.php"; require $argv[1] . "/tools/translations-lib.php";'
            . 'echo fabtrCompiled($argv[1], $argv[2]) ? "current" : "old";';
        $answer = self::runPhp(['-r', $code, '--', self::ROOT, $po]);
        self::assertContains($answer, ['current', 'old']);
        return $answer === 'current';
    }

    /**
     * Runs PHP with these arguments and returns what it prints.
     *
     * @param string[] $arguments
     */
    private static function runPhp(array $arguments): string
    {
        $process = proc_open([PHP_BINARY, ...$arguments], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
        self::assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        self::assertSame(0, proc_close($process), $output);
        return $output;
    }
}
