<?php

declare(strict_types=1);

namespace Kaly\Tests;

use Kaly\Core\App;
use Kaly\Ex;
use Kaly\Util\Env;
use PHPUnit\Framework\TestCase;

class EnvTest extends TestCase
{
    /** @var array<mixed> */
    private array $envBackup = [];

    /** @var array<string> */
    private array $putenvKeys = [];

    /** @var array<string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        $this->envBackup = $_ENV;
        $this->putenvKeys = [];
        $this->tempFiles = [];
        $_ENV[App::ENV_DEBUG] = true;
    }

    protected function tearDown(): void
    {
        $_ENV = $this->envBackup;
        foreach ($this->putenvKeys as $key) {
            putenv($key);
        }
        $this->putenvKeys = [];
        foreach ($this->tempFiles as $file) {
            if (file_exists($file)) {
                unlink($file);
            }
        }
        $this->tempFiles = [];
    }

    private function writeTempEnv(string $content): string
    {
        $file = tempnam(sys_get_temp_dir(), 'kaly-env');
        $this->assertIsString($file);
        file_put_contents($file, $content);
        $this->tempFiles[] = $file;
        return $file;
    }

    private function setProcessEnv(string $key, string $value): void
    {
        putenv($key . '=' . $value);
        unset($_ENV[$key]);
        $this->putenvKeys[] = $key;
    }

    private function unsetProcessEnv(string $key): void
    {
        putenv($key);
        unset($_ENV[$key]);
        $this->putenvKeys[] = $key;
    }

    public function testCanSet(): void
    {
        Env::set('test_key', 'test_value');
        $this->assertEquals('test_value', $_ENV['test_key']);
    }

    public function testCanParse(): void
    {
        foreach ([
            'S3_BUCKET',
            'SECRET_KEY',
            'SOME_TRUE_BOOL',
            'SOME_FALSE_BOOL',
            'SOME_NULL_VAL',
            'SOME_EMPTY_VAL',
            'SOME_QT',
            'SOME_FLOAT',
            'SOME_ARRAY',
        ] as $key) {
            $this->unsetProcessEnv($key);
        }

        $result = Env::load(__DIR__ . '/data/env/.env');
        $this->assertArrayHasKey('SECRET_KEY', $result);

        // Let's test some values
        $all = Env::getAll();
        $this->assertArrayHasKey('SOME_EMPTY_VAL', $all);
        $this->assertArrayNotHasKey('INVALID', $all);

        $this->assertEquals('souper_seekret_key', Env::get('SECRET_KEY'));
        $this->assertEquals('souper_seekret_key', Env::getString('SECRET_KEY'));
        $this->assertEquals('default_val', Env::getString('SECRET_KEY_NOT_FOUND', 'default_val'));
        $this->assertEquals('true', Env::get('SOME_TRUE_BOOL'));
        $this->assertTrue(Env::getBool('SOME_TRUE_BOOL'));
        $this->assertEquals('false', Env::get('SOME_FALSE_BOOL'));
        $this->assertFalse(Env::getBool('SOME_FALSE_BOOL'));
        $this->assertNull(Env::get('SOME_NULL_VAL'));
        $this->assertFalse(Env::getBool('SOME_NULL_VAL')); // default value is false
        $this->assertNull(Env::get('SOME_EMPTY_VAL'));
        $this->assertFalse(Env::getBool('SOME_EMPTY_VAL')); // default value is false
        $this->assertSame('', Env::getString('SOME_EMPTY_VAL')); // default value is ''
        $this->assertEquals(1, Env::getInt('SOME_QT'));
        $this->assertEquals(2, Env::getInt('SOME_INVALID_QT', 2));

        // Without overwrite, already defined keys are skipped, not overwritten
        $second = Env::load(__DIR__ . '/data/env/.env');
        $this->assertSame([], $second);
        $this->assertEquals('souper_seekret_key', Env::get('SECRET_KEY'));

        // Force redefine
        $forced = Env::load(__DIR__ . '/data/env/.env', true);
        $this->assertArrayHasKey('SECRET_KEY', $forced);
    }

    public function testRealEnvironmentWinsOverDotEnv(): void
    {
        $this->setProcessEnv('KALY_TEST_REAL', 'from_process');

        $file = tempnam(sys_get_temp_dir(), 'kaly-env');
        $this->assertIsString($file);
        file_put_contents($file, "KALY_TEST_REAL=\"from_dotenv\"\n");
        try {
            // Skipped: the process value stays visible through Env
            $this->assertSame([], Env::load($file));
            $this->assertSame('from_process', Env::get('KALY_TEST_REAL'));

            // Overwrite only affects the Env view, not the process itself
            $forced = Env::load($file, true);
            $this->assertSame(['KALY_TEST_REAL' => 'from_dotenv'], $forced);
            $this->assertSame('from_dotenv', Env::get('KALY_TEST_REAL'));
            $this->assertSame('from_process', getenv('KALY_TEST_REAL'));
        } finally {
            unlink($file);
        }
    }

    public function testReadsProcessEnvWithoutServerEntry(): void
    {
        $this->setProcessEnv('KALY_TEST_FALLBACK', 'hello');

        $this->assertTrue(Env::has('KALY_TEST_FALLBACK'));
        $this->assertSame('hello', Env::get('KALY_TEST_FALLBACK'));
        $this->assertArrayHasKey('KALY_TEST_FALLBACK', Env::getAll());
    }

    public function testExplicitNullStaysDefined(): void
    {
        $this->unsetProcessEnv('KALY_NULL_KEY');
        $_ENV['KALY_NULL_KEY'] = null;

        // Explicit null counts as defined: no getenv() fallback, has() is true
        $this->assertTrue(Env::has('KALY_NULL_KEY'));
        $this->assertNull(Env::get('KALY_NULL_KEY'));

        $file = tempnam(sys_get_temp_dir(), 'kaly-env');
        $this->assertIsString($file);
        file_put_contents($file, "KALY_NULL_KEY=\"from_dotenv\"\n");
        try {
            $this->assertSame([], Env::load($file));
            $this->assertNull(Env::get('KALY_NULL_KEY'));
        } finally {
            unlink($file);
        }
    }

    public function testGetAllPrefersEnvView(): void
    {
        $this->setProcessEnv('KALY_MERGE_KEY', 'process');
        $_ENV['KALY_MERGE_KEY'] = 'view';

        $all = Env::getAll();
        $this->assertSame('view', $all['KALY_MERGE_KEY']);
    }

    public function testRejectsInvalidKeyName(): void
    {
        $this->expectException(\Kaly\Ex::class);
        $this->expectExceptionMessage('Invalid environment variable name');
        Env::load(__DIR__ . '/data/env/invalid-key.env');
    }

    public function testRejectsArrayValue(): void
    {
        $this->expectException(\Kaly\Ex::class);
        $this->expectExceptionMessage('must be a string');
        Env::load(__DIR__ . '/data/env/array-value.env');
    }

    public function testParseDoesNotTouchEnvironment(): void
    {
        $this->unsetProcessEnv('KALY_PARSED_ONLY');
        $file = $this->writeTempEnv("; Example: KALY_PARSED_ONLY=30\nKALY_PARSED_ONLY=60\n");

        $this->assertSame(['KALY_PARSED_ONLY' => '60'], Env::parse($file));
        $this->assertFalse(Env::has('KALY_PARSED_ONLY'));
    }

    public function testFullLineHashCommentsAreIgnored(): void
    {
        $file = $this->writeTempEnv(
            "# A comment\n"
            . "# EXAMPLE=value\n"
            . "#EXAMPLE=value\n"
            . "  # INDENTED_EXAMPLE=value\n"
            . "; A native INI comment\n"
            . "KALY_HASH_COMMENTS=ok\n",
        );

        $this->assertSame(['KALY_HASH_COMMENTS' => 'ok'], Env::parse($file));
    }

    public function testHashCommentsWithCrOnlyLineEndingsAreIgnored(): void
    {
        $file = $this->writeTempEnv("KALY_CR_BEFORE=ok\r# EXAMPLE=value\rKALY_CR_AFTER=done\r");

        $this->assertSame(
            [
                'KALY_CR_BEFORE' => 'ok',
                'KALY_CR_AFTER' => 'done',
            ],
            Env::parse($file),
        );
    }

    public function testHashCommentAfterUtf8BomIsIgnored(): void
    {
        $file = $this->writeTempEnv("\xEF\xBB\xBF# EXAMPLE=value\nKALY_BOM_VALUE=ok\n");

        $this->assertSame(['KALY_BOM_VALUE' => 'ok'], Env::parse($file));
    }

    public function testReadsRelativeFileFromIncludePath(): void
    {
        $directory = sys_get_temp_dir() . '/kaly-env-include-' . uniqid();
        $this->assertTrue(mkdir($directory));
        file_put_contents($directory . '/settings.env', "KALY_INCLUDE_PATH_VALUE=ok\n");
        $previousIncludePath = set_include_path($directory);

        try {
            $this->assertSame(['KALY_INCLUDE_PATH_VALUE' => 'ok'], Env::parse('settings.env'));
        } finally {
            if (is_string($previousIncludePath)) {
                set_include_path($previousIncludePath);
            }
            unlink($directory . '/settings.env');
            rmdir($directory);
        }
    }

    public function testHashCommentsDoNotShiftSyntaxErrorLines(): void
    {
        $this->expectException(\Kaly\Ex::class);
        $this->expectExceptionMessageMatches('/^Failed to parse `.+`: syntax error, .+ on line 4$/');

        Env::parse($this->writeTempEnv("# EXAMPLE=value\n#EXAMPLE=value\nKALY_OK=1\n[broken\n"));
    }

    public function testInvalidFileLoadsNothing(): void
    {
        $this->unsetProcessEnv('KALY_BEFORE_INVALID');
        $file = $this->writeTempEnv("KALY_BEFORE_INVALID=value\nINVALID.KEY=value\n");

        try {
            Env::load($file);
            $this->fail('An invalid file must be rejected');
        } catch (\Kaly\Ex $e) {
            $this->assertStringContainsString('Invalid environment variable name `INVALID.KEY`', $e->getMessage());
        }
        $this->assertFalse(Env::has('KALY_BEFORE_INVALID'));
    }

    public function testMultilineQuotedValuesAreRejected(): void
    {
        $this->expectException(\Kaly\Ex::class);
        $this->expectExceptionMessageMatches('/^Failed to parse `.+`: syntax error, .+ on line 3$/');

        Env::parse($this->writeTempEnv("MESSAGE=\"first line\n# second line\nlast line\"\n"));
    }

    public function testSyntaxErrorReportsLine(): void
    {
        $this->expectException(\Kaly\Ex::class);
        $this->expectExceptionMessageMatches('/^Failed to parse `.+`: syntax error, .+ on line 2$/');

        Env::parse($this->writeTempEnv("KALY_OK=1\n[broken\n"));
    }

    public function testEmptyFileIsAccepted(): void
    {
        $result = Env::load(__DIR__ . '/data/env/empty.env');
        $this->assertSame([], $result);
    }

    public function testValuesAreRawStrings(): void
    {
        foreach (['RAW_BOOL', 'RAW_NUM', 'RAW_QUOTED'] as $key) {
            $this->unsetProcessEnv($key);
        }
        Env::load(__DIR__ . '/data/env/raw.env', true);

        // Unquoted values must stay strings, the caller decides how to type them
        $this->assertSame('true', Env::get('RAW_BOOL'));
        $this->assertSame('42', Env::get('RAW_NUM'));
        $this->assertSame('yes', Env::get('RAW_QUOTED'));
    }

    public function testPreservesEqualSignsInValue(): void
    {
        $this->unsetProcessEnv('KALY_BASE64_KEY');
        $file = $this->writeTempEnv("KALY_BASE64_KEY=base64:4v+abcdef123456789==\n");

        Env::load($file);

        $this->assertSame('base64:4v+abcdef123456789==', Env::get('KALY_BASE64_KEY'));
    }

    public function testHandlesCrlfLineEndings(): void
    {
        $this->unsetProcessEnv('KALY_CRLF_VALUE');
        $file = $this->writeTempEnv("KALY_CRLF_VALUE=localhost\r\n");

        Env::load($file);

        // No trailing \r leaks into the value
        $this->assertSame('localhost', Env::get('KALY_CRLF_VALUE'));
    }

    public function testPreservesLeadingZeros(): void
    {
        $this->unsetProcessEnv('KALY_POSTAL_CODE');
        $file = $this->writeTempEnv("KALY_POSTAL_CODE=\"01234\"\n");

        Env::load($file);

        $this->assertSame('01234', Env::get('KALY_POSTAL_CODE'));
    }

    public function testPreservesSpacesInsideDoubleQuotes(): void
    {
        $this->unsetProcessEnv('KALY_PROMPT_PREFIX');
        $file = $this->writeTempEnv("KALY_PROMPT_PREFIX=\" [DEBUG] \"\n");

        Env::load($file);

        $this->assertSame(' [DEBUG] ', Env::get('KALY_PROMPT_PREFIX'));
    }

    public function testEmptyValueIsDefinedButNull(): void
    {
        $this->unsetProcessEnv('KALY_EMPTY_VALUE');
        $file = $this->writeTempEnv("KALY_EMPTY_VALUE=\n");

        Env::load($file);

        // The key exists, but get() maps an empty value to its default
        $this->assertTrue(Env::has('KALY_EMPTY_VALUE'));
        $this->assertNull(Env::get('KALY_EMPTY_VALUE'));
        $this->assertSame('', Env::getString('KALY_EMPTY_VALUE'));
        $this->assertSame('fallback', Env::get('KALY_EMPTY_VALUE', 'fallback'));
        $this->assertNull(Env::get('KALY_UNSET_VALUE'));
    }

    public function testInlineSemicolonCommentsAndLiteralHash(): void
    {
        $this->unsetProcessEnv('KALY_SEMI_VALUE');
        $this->unsetProcessEnv('KALY_HASH_VALUE');
        $this->unsetProcessEnv('KALY_QUOTED_HASH_VALUE');
        $file = $this->writeTempEnv(
            "KALY_SEMI_VALUE=bar ; note\n" . "KALY_HASH_VALUE=bar # note\n" . "KALY_QUOTED_HASH_VALUE=\"p@ss#word\"\n",
        );

        Env::load($file);

        // `;` starts an inline comment, `#` does not
        $this->assertSame('bar', Env::get('KALY_SEMI_VALUE'));
        $this->assertSame('bar # note', Env::get('KALY_HASH_VALUE'));
        $this->assertSame('p@ss#word', Env::get('KALY_QUOTED_HASH_VALUE'));
    }

    public function testSingleQuotesAreKeptLiterally(): void
    {
        $this->unsetProcessEnv('KALY_SINGLE_QUOTED');
        $file = $this->writeTempEnv("KALY_SINGLE_QUOTED='value'\n");

        Env::load($file);

        // Only double quotes are interpreted by the raw INI parser
        $this->assertSame("'value'", Env::get('KALY_SINGLE_QUOTED'));
    }

    public function testRejectsShellExportPrefix(): void
    {
        $this->expectException(\Kaly\Ex::class);
        $this->expectExceptionMessage('Invalid environment variable name');

        Env::load($this->writeTempEnv("export KALY_EXPORTED=value\n"));
    }

    public function testGetList(): void
    {
        $this->unsetProcessEnv('KALY_MISSING_LIST');
        $this->assertSame(['default'], Env::getList('KALY_MISSING_LIST', ['default']));

        Env::set('KALY_TEST_LIST_A', 'fr,en');
        $this->assertSame(['fr', 'en'], Env::getList('KALY_TEST_LIST_A'));

        Env::set('KALY_TEST_LIST_B', ' fr , ,en ');
        $this->assertSame(['fr', 'en'], Env::getList('KALY_TEST_LIST_B'));

        Env::set('KALY_TEST_LIST_C', 'a;b;c');
        $this->assertSame(['a', 'b', 'c'], Env::getList('KALY_TEST_LIST_C', [], ';'));
    }

    public function testGetArrayFiltersEmptySegments(): void
    {
        $this->unsetProcessEnv('KALY_TEST_ARRAY');
        Env::set('KALY_TEST_ARRAY', 'a;;b');
        $this->assertSame(['a', 'b'], Env::getArray('KALY_TEST_ARRAY'));

        Env::set('KALY_TEST_ARRAY', 'a, ,b');
        $this->assertSame(['a', 'b'], Env::getArray('KALY_TEST_ARRAY', [], ','));
    }
}
