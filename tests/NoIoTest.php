<?php

declare(strict_types=1);

namespace AlFalaq\Magnetic\Wmm2025\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Runtime boundary checks for src/: no I/O, network, clock reads, runtime
 * coefficient-file access, or numeric coefficient arrays outside the single
 * compiled table in Coefficients.php.
 */
final class NoIoTest extends TestCase
{
    /**
     * Repository-relative path of the one generated file allowed to hold a coefficient table.
     */
    private const COMPILED_TABLE_RELATIVE_PATH = '/src/Wmm2025/Coefficients.php';

    /**
     * @var list<array{name: string, pattern: string}>
     */
    private const FORBIDDEN_PATTERNS = [
        ['name' => 'curl_', 'pattern' => '/\bcurl_/i'],
        ['name' => 'file_get_contents', 'pattern' => '/\bfile_get_contents\s*\(/i'],
        ['name' => 'file_put_contents', 'pattern' => '/\bfile_put_contents\s*\(/i'],
        ['name' => 'fopen', 'pattern' => '/\bfopen\s*\(/i'],
        ['name' => 'fread', 'pattern' => '/\bfread\s*\(/i'],
        ['name' => 'fwrite', 'pattern' => '/\bfwrite\s*\(/i'],
        ['name' => 'fputs', 'pattern' => '/\bfputs\s*\(/i'],
        ['name' => 'readfile', 'pattern' => '/\breadfile\s*\(/i'],
        ['name' => 'exec', 'pattern' => '/\bexec\s*\(/i'],
        ['name' => 'shell_exec', 'pattern' => '/\bshell_exec\s*\(/i'],
        ['name' => 'system', 'pattern' => '/\bsystem\s*\(/i'],
        ['name' => 'passthru', 'pattern' => '/\bpassthru\s*\(/i'],
        ['name' => 'proc_open', 'pattern' => '/\bproc_open\s*\(/i'],
        ['name' => 'popen', 'pattern' => '/\bpopen\s*\(/i'],
        ['name' => 'fsockopen(', 'pattern' => '/\bfsockopen\s*\(/i'],
        ['name' => 'stream_socket_client(', 'pattern' => '/\bstream_socket_client\s*\(/i'],
        ['name' => 'socket_create(', 'pattern' => '/\bsocket_create\s*\(/i'],
        ['name' => 'date(', 'pattern' => '/\bdate\s*\(/i'],
        ['name' => 'gmdate(', 'pattern' => '/\bgmdate\s*\(/i'],
        ['name' => 'date_create(', 'pattern' => '/\bdate_create\s*\(/i'],
        ['name' => 'date_create_immutable(', 'pattern' => '/\bdate_create_immutable\s*\(/i'],
        ['name' => 'getdate(', 'pattern' => '/\bgetdate\s*\(/i'],
        ['name' => 'gettimeofday(', 'pattern' => '/\bgettimeofday\s*\(/i'],
        ['name' => 'localtime(', 'pattern' => '/\blocaltime\s*\(/i'],
        ['name' => 'time(', 'pattern' => '/\btime\s*\(/i'],
        ['name' => 'microtime(', 'pattern' => '/\bmicrotime\s*\(/i'],
        ['name' => 'hrtime(', 'pattern' => '/\bhrtime\s*\(/i'],
        ['name' => 'mktime(', 'pattern' => '/\bmktime\s*\(/i'],
        ['name' => 'strtotime(', 'pattern' => '/\bstrtotime\s*\(/i'],
        ['name' => 'date_default_timezone_set(', 'pattern' => '/\bdate_default_timezone_set\s*\(/i'],
        ['name' => 'sleep(', 'pattern' => '/\bsleep\s*\(/i'],
        ['name' => 'usleep(', 'pattern' => '/\busleep\s*\(/i'],
        ['name' => 'time_nanosleep(', 'pattern' => '/\btime_nanosleep\s*\(/i'],
        ['name' => 'time_sleep_until(', 'pattern' => '/\btime_sleep_until\s*\(/i'],
        ['name' => 'new DateTime', 'pattern' => '/\bnew\s+\\\\?DateTime(?:Immutable)?\b/i'],
        ['name' => 'DateTimeImmutable::now', 'pattern' => '/\bDateTimeImmutable::now\b/i'],
        ['name' => 'getenv(', 'pattern' => '/\bgetenv\s*\(/i'],
        ['name' => 'environment superglobal', 'pattern' => '/\$_SERVER|\$_ENV|\$_GET|\$_POST|\$_REQUEST|\$_FILES|\$_COOKIE|\$_SESSION/i'],
        ['name' => 'require/include', 'pattern' => '/\b(?:require|include)(?:_once)?\s*(?:\(|\'|\")/i'],
        ['name' => 'eval(', 'pattern' => '/\beval\s*\(/i'],
        ['name' => 'file_exists(', 'pattern' => '/\bfile_exists\s*\(/i'],
        ['name' => 'is_file(', 'pattern' => '/\bis_file\s*\(/i'],
        ['name' => 'is_dir(', 'pattern' => '/\bis_dir\s*\(/i'],
        ['name' => 'glob(', 'pattern' => '/\bglob\s*\(/i'],
        ['name' => '$GLOBALS superglobal', 'pattern' => '/\$GLOBALS\b/'],
        ['name' => 'backtick execution', 'pattern' => '/`/'],
        ['name' => 'variable function call', 'pattern' => '/\$[A-Za-z_][A-Za-z0-9_]*\s*\(/'],
        ['name' => '__DIR__', 'pattern' => '/\b__DIR__\b/'],
    ];

    public function testRuntimeSourceContainsNoForbiddenEntryPoints(): void
    {
        $files = $this->sourceFiles();
        self::assertNotEmpty($files);

        foreach ($files as $file) {
            $contents = file_get_contents($file);
            self::assertIsString($contents, 'Unable to read ' . $file);
            $relative = str_replace(dirname(__DIR__) . '/', '', $file);

            self::assertSame(
                [],
                $this->scanEntryPoints($contents),
                'Forbidden runtime entry point in ' . $relative,
            );
        }
    }

    public function testRuntimeSourceContainsNoCoefficientFileAccess(): void
    {
        foreach ($this->sourceFiles() as $file) {
            if ($this->isCompiledTable($file, dirname(__DIR__))) {
                continue;
            }
            $contents = (string) file_get_contents($file);

            self::assertDoesNotMatchRegularExpression(
                '/\bWMM\.COF\b/',
                $contents,
                'Runtime coefficient-file reference in ' . basename($file),
            );
            self::assertStringNotContainsString(
                'source-manifest',
                $contents,
                'Runtime source-manifest reference in ' . basename($file),
            );
            self::assertStringNotContainsString(
                'data/',
                $contents,
                'Runtime data-path reference in ' . basename($file),
            );
        }
    }

    public function testNoCoefficientArraysOutsideTheCompiledTable(): void
    {
        self::assertSame([], $this->coefficientArrayOffenders(dirname(__DIR__)));
    }

    public function testOnlyTheGeneratedTablePathIsExemptFromTheCoefficientArrayScan(): void
    {
        // Paired cases: a table at the exact generated path is exempt, while
        // the same basename anywhere else under src/ — including a nested
        // path that merely ends with the generated suffix — is rejected.
        $directory = dirname(__DIR__) . '/.phpunit.cache/noio_paired_' . bin2hex(random_bytes(4));
        self::assertTrue(mkdir($directory . '/src/Wmm2025', 0777, true));
        self::assertTrue(mkdir($directory . '/src/Extra/src/Wmm2025', 0777, true));

        $table = "<?php\n\n\$terms = [\n    [1, 0, -29351.8, 0.0],\n];\n";
        file_put_contents($directory . '/src/Wmm2025/Coefficients.php', $table);
        file_put_contents($directory . '/src/Extra/Coefficients.php', $table);
        file_put_contents($directory . '/src/Extra/src/Wmm2025/Coefficients.php', $table);

        try {
            $offenders = $this->coefficientArrayOffenders($directory);
            $joined = implode("\n", $offenders);

            self::assertCount(2, $offenders);
            self::assertStringContainsString('/src/Extra/Coefficients.php', $joined);
            self::assertStringContainsString('/src/Extra/src/Wmm2025/Coefficients.php', $joined);
            self::assertNotContains($directory . '/src/Wmm2025/Coefficients.php', $offenders, 'generated path must stay exempt');
        } finally {
            unlink($directory . '/src/Wmm2025/Coefficients.php');
            unlink($directory . '/src/Extra/Coefficients.php');
            unlink($directory . '/src/Extra/src/Wmm2025/Coefficients.php');
            rmdir($directory . '/src/Wmm2025');
            rmdir($directory . '/src/Extra/src/Wmm2025');
            rmdir($directory . '/src/Extra/src');
            rmdir($directory . '/src/Extra');
            rmdir($directory . '/src');
            rmdir($directory);
        }
    }

    private function isCompiledTable(string $file, string $repoRoot): bool
    {
        $normalizedFile = str_replace('\\', '/', $file);
        $normalizedRoot = rtrim(str_replace('\\', '/', $repoRoot), '/');

        return $normalizedFile === $normalizedRoot . self::COMPILED_TABLE_RELATIVE_PATH;
    }

    /**
     * @return list<string> Files under $repoRoot/src holding a numeric coefficient array.
     */
    private function coefficientArrayOffenders(string $repoRoot): array
    {
        $offenders = [];
        foreach ($this->sourceFiles($repoRoot . '/src') as $file) {
            if ($this->isCompiledTable($file, $repoRoot)) {
                continue;
            }
            $contents = (string) file_get_contents($file);
            if ($this->scanCoefficientArrays($contents) !== []) {
                $offenders[] = $file;
            }
        }
        sort($offenders);

        return $offenders;
    }

    public function testRuntimeSourceContainsOnlyPhpFiles(): void
    {
        $root = dirname(__DIR__) . '/src';
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }
            self::assertSame(
                'php',
                $file->getExtension(),
                'Non-PHP runtime asset under src/: ' . $file->getPathname(),
            );
        }
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function forbiddenEntryPointSamples(): iterable
    {
        yield 'curl_' => ['curl_init();', 'curl_'];
        yield 'file_get_contents' => ['file_get_contents("x");', 'file_get_contents'];
        yield 'file_put_contents' => ['file_put_contents("x", "y");', 'file_put_contents'];
        yield 'fopen' => ['fopen("x", "r");', 'fopen'];
        yield 'fread' => ['fread($handle, 1);', 'fread'];
        yield 'fwrite' => ['fwrite($handle, "x");', 'fwrite'];
        yield 'fputs' => ['fputs($handle, "x");', 'fputs'];
        yield 'readfile' => ['readfile("x");', 'readfile'];
        yield 'exec' => ['exec("x");', 'exec'];
        yield 'shell_exec' => ['shell_exec("x");', 'shell_exec'];
        yield 'system' => ['system("x");', 'system'];
        yield 'passthru' => ['passthru("x");', 'passthru'];
        yield 'proc_open' => ['proc_open("x", [], $pipes);', 'proc_open'];
        yield 'popen' => ['popen("x", "r");', 'popen'];
        yield 'fsockopen' => ['fsockopen("example.invalid", 80);', 'fsockopen('];
        yield 'stream_socket_client' => ['stream_socket_client("tcp://example.invalid:80");', 'stream_socket_client('];
        yield 'socket_create' => ['socket_create(AF_INET, SOCK_STREAM, SOL_TCP);', 'socket_create('];
        yield 'date(' => ['date("Y");', 'date('];
        yield 'gmdate(' => ['gmdate("Y");', 'gmdate('];
        yield 'date_create(' => ['date_create();', 'date_create('];
        yield 'date_create_immutable(' => ['date_create_immutable();', 'date_create_immutable('];
        yield 'getdate(' => ['getdate();', 'getdate('];
        yield 'gettimeofday(' => ['gettimeofday();', 'gettimeofday('];
        yield 'localtime(' => ['localtime();', 'localtime('];
        yield 'time(' => ['time();', 'time('];
        yield 'microtime(' => ['microtime(true);', 'microtime('];
        yield 'hrtime(' => ['hrtime(true);', 'hrtime('];
        yield 'mktime(' => ['mktime();', 'mktime('];
        yield 'strtotime(' => ['strtotime("now");', 'strtotime('];
        yield 'date_default_timezone_set(' => ['date_default_timezone_set("UTC");', 'date_default_timezone_set('];
        yield 'sleep(' => ['sleep(1);', 'sleep('];
        yield 'usleep(' => ['usleep(1);', 'usleep('];
        yield 'time_nanosleep(' => ['time_nanosleep(0, 1);', 'time_nanosleep('];
        yield 'time_sleep_until(' => ['time_sleep_until(1.0);', 'time_sleep_until('];
        yield 'new DateTime' => ['new DateTime("now");', 'new DateTime'];
        yield 'new DateTimeImmutable' => ['new DateTimeImmutable("now");', 'new DateTime'];
        yield 'DateTimeImmutable::now' => ['DateTimeImmutable::now();', 'DateTimeImmutable::now'];
        yield 'getenv(' => ['getenv("HOME");', 'getenv('];
        yield 'environment superglobal' => ['$_SERVER["HOME"];', 'environment superglobal'];
        yield 'require' => ['require "x.php";', 'require/include'];
        yield 'include_once' => ['include_once("x.php");', 'require/include'];
        yield 'eval(' => ['eval($code);', 'eval('];
        yield 'file_exists(' => ['file_exists("x");', 'file_exists('];
        yield 'is_file(' => ['is_file("x");', 'is_file('];
        yield 'is_dir(' => ['is_dir("x");', 'is_dir('];
        yield 'glob(' => ['glob("*.php");', 'glob('];
        yield '$GLOBALS superglobal' => ['$GLOBALS["x"] = 1;', '$GLOBALS superglobal'];
        yield '__DIR__' => ['$path = __DIR__ . "/x";', '__DIR__'];
        yield 'backtick execution' => ['$output = `ls`;', 'backtick execution'];
        yield 'variable function call' => ['$callback();', 'variable function call'];
    }

    public function testEveryForbiddenPatternIsPositivelySampled(): void
    {
        $sampled = [];
        foreach (self::forbiddenEntryPointSamples() as $sample) {
            $sampled[$sample[1]] = true;
        }

        foreach (self::FORBIDDEN_PATTERNS as $rule) {
            self::assertArrayHasKey(
                $rule['name'],
                $sampled,
                'Forbidden pattern without a positive sample: ' . $rule['name'],
            );
        }
    }

    #[DataProvider('forbiddenEntryPointSamples')]
    public function testForbiddenEntryPointPatternsCatchEveryRequiredToken(
        string $snippet,
        string $expectedName,
    ): void {
        self::assertContains($expectedName, $this->scanEntryPoints("<?php\n" . $snippet . "\n"));
    }

    public function testWordBoundaryPatternsDoNotFlagLegitimateIdentifiers(): void
    {
        $legitimate = <<<'PHP'
<?php
declare(strict_types=1);
function validate(float $value): float { return $value; }
function runtime(float $value): float { return $value; }
$result = validate(runtime(1.0));
$label = 'updated-date-time';
PHP;

        self::assertSame([], $this->scanEntryPoints($legitimate));
    }

    public function testEntryPointScanIsNonVacuousWhenAViolationIsSeededThenRemoved(): void
    {
        // Seed outside src/ so a read-only source tree or an interrupted test
        // cannot leave a stray runtime probe that breaks later test runs.
        $directory = dirname(__DIR__) . '/.phpunit.cache/noio_probe_' . bin2hex(random_bytes(4));
        self::assertTrue(mkdir($directory, 0777, true));
        $probe = $directory . '/__NoIoProbe.php';

        try {
            file_put_contents($probe, "<?php\n\ndeclare(strict_types=1);\n\n\$clock = time();\n");
            self::assertFileExists($probe);

            $seededFailures = $this->scanDirectoryForEntryPoints($directory);
            self::assertNotSame([], $seededFailures);
            self::assertStringContainsString('time(', implode("\n", $seededFailures));

            unlink($probe);
            self::assertSame([], $this->scanDirectoryForEntryPoints($directory));
        } finally {
            if (is_file($probe)) {
                unlink($probe);
            }
            if (is_dir($directory)) {
                rmdir($directory);
            }
        }
    }

    public function testCoefficientArrayScanCatchesSeededTablesIncludingTrailingCommas(): void
    {
        $seeded = <<<'PHP'
<?php
private const COEFFICIENTS = [
    [1, 0, -29351.8, 0.0],
    [1, 1, -1410.8, 4545.4],
];
PHP;

        $seededWithTrailingCommas = <<<'PHP'
<?php
private const COEFFICIENTS = [
    [1, 0, -29351.8, 0.0,],
    [1, 1, -1410.8, 4545.4,],
];
PHP;

        $seededLongArrayWithTrailingComma = <<<'PHP'
<?php
private const COEFFICIENTS = array(
    array(1, 0, -29351.8, 0.0,),
);
PHP;

        self::assertSame([], $this->scanCoefficientArrays("<?php\n\$values = [1.0, 2.0];\n"));
        self::assertNotSame([], $this->scanCoefficientArrays($seeded));
        self::assertNotSame([], $this->scanCoefficientArrays($seededWithTrailingCommas));
        self::assertNotSame([], $this->scanCoefficientArrays($seededLongArrayWithTrailingComma));
    }

    /**
     * @return list<string>
     */
    private function scanDirectoryForEntryPoints(string $root): array
    {
        $failures = [];
        foreach ($this->sourceFiles($root) as $file) {
            $contents = file_get_contents($file);
            if (! is_string($contents)) {
                continue;
            }
            foreach ($this->scanEntryPoints($contents) as $match) {
                $failures[] = basename($file) . ': ' . $match;
            }
        }
        sort($failures);

        return $failures;
    }

    /**
     * @return list<string>
     */
    private function scanEntryPoints(string $contents): array
    {
        $matches = [];
        foreach (self::FORBIDDEN_PATTERNS as $rule) {
            if (preg_match($rule['pattern'], $contents) === 1) {
                $matches[] = $rule['name'];
            }
        }

        return $matches;
    }

    /**
     * @return list<string>
     */
    private function scanCoefficientArrays(string $contents): array
    {
        $number = '[-+]?\d+(?:\.\d+)?(?:[eE][-+]?\d+)?';
        $shortArray = '/\[\s*' . $number . '\s*(?:,\s*' . $number . '\s*){2,},?\s*\]/';
        $longArray = '/\barray\s*\(\s*' . $number . '\s*(?:,\s*' . $number . '\s*){2,},?\s*\)/i';

        $matches = [];
        if (preg_match($shortArray, $contents) === 1) {
            $matches[] = 'numeric short array literal';
        }
        if (preg_match($longArray, $contents) === 1) {
            $matches[] = 'numeric array() literal';
        }

        return $matches;
    }

    /**
     * @return list<string>
     */
    private function sourceFiles(?string $root = null): array
    {
        $root ??= dirname(__DIR__) . '/src';
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }
}
