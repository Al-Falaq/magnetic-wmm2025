<?php

declare(strict_types=1);

namespace AlFalaq\Magnetic\Wmm2025\Tests;

use AlFalaq\Magnetic\Wmm2025\Coefficients;
use PHPUnit\Framework\TestCase;

/**
 * Coefficient provenance gate: pinned digest, compiled-table fidelity,
 * exact degree/order coverage, atomic generation and truncated-pin refusal.
 */
final class SourceTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__);
    }

    public function testPinnedSourceDigestMatchesManifest(): void
    {
        $manifest = $this->manifest();
        $digest = hash_file('sha256', $this->root . '/data/WMM.COF');

        self::assertIsString($digest);
        self::assertSame($manifest['sha256'], $digest);
        self::assertSame($manifest['sha256'], Coefficients::DIGEST);

        $firstLine = file($this->root . '/data/WMM.COF', FILE_IGNORE_NEW_LINES);
        self::assertIsArray($firstLine);
        self::assertSame($manifest['header'], trim($firstLine[0]));
        self::assertSame(2025.0, Coefficients::EPOCH_DECIMAL_YEAR);
        self::assertSame(12, Coefficients::MAX_DEGREE);
    }

    public function testVerifierAcceptsPinnedSourceAndCompiledTable(): void
    {
        $result = $this->runTool('tools/verify_coefficients.php', [
            '--manifest=data/source-manifest.json',
        ]);

        self::assertSame(0, $result['exit'], $result['output']);
        self::assertStringContainsString('OK:', $result['output']);
    }

    public function testVerifierRejectsMismatchedSourceDigest(): void
    {
        $directory = $this->temporaryDirectory();
        $manifest = $this->manifest();
        $manifest['sha256'] = str_repeat('0', 64);
        $manifestPath = $directory . '/manifest.json';
        file_put_contents($manifestPath, json_encode($manifest, JSON_THROW_ON_ERROR));

        try {
            $result = $this->runTool('tools/verify_coefficients.php', [
                '--manifest=' . $manifestPath,
            ]);
        } finally {
            $this->removeDirectory($directory);
        }

        self::assertSame(1, $result['exit'], $result['output']);
        self::assertStringContainsString('igest mismatch', $result['output']);
    }

    public function testVerifierRejectsTamperedCompiledTable(): void
    {
        $directory = $this->temporaryDirectory();
        $compiled = (string) file_get_contents($this->root . '/src/Wmm2025/Coefficients.php');
        $tampered = str_replace('[1, 0, -29351.8, 0.0]', '[1, 0, -29351.9, 0.0]', $compiled);
        self::assertNotSame($compiled, $tampered);

        $tamperedPath = $directory . '/Coefficients.php';
        file_put_contents($tamperedPath, $tampered);

        try {
            $result = $this->runTool('tools/verify_coefficients.php', [
                '--manifest=data/source-manifest.json',
                '--coefficients=' . $tamperedPath,
            ]);
        } finally {
            $this->removeDirectory($directory);
        }

        self::assertSame(1, $result['exit'], $result['output']);
        self::assertStringContainsString('differs from the pinned source', $result['output']);
    }

    public function testVerifierRejectsTamperedCompiledEpochConstant(): void
    {
        $directory = $this->temporaryDirectory();
        $compiled = (string) file_get_contents($this->root . '/src/Wmm2025/Coefficients.php');
        $tampered = str_replace(
            'public const EPOCH_DECIMAL_YEAR = 2025.0;',
            'public const EPOCH_DECIMAL_YEAR = 2024.0;',
            $compiled,
        );
        self::assertNotSame($compiled, $tampered);

        $tamperedPath = $directory . '/Coefficients.php';
        file_put_contents($tamperedPath, $tampered);

        try {
            $result = $this->runTool('tools/verify_coefficients.php', [
                '--manifest=data/source-manifest.json',
                '--coefficients=' . $tamperedPath,
            ]);
        } finally {
            $this->removeDirectory($directory);
        }

        self::assertSame(1, $result['exit'], $result['output']);
        self::assertStringContainsString('Compiled epoch mismatch', $result['output']);
    }

    public function testCompiledTableCoversExactlyDeclaredDegreeOrder(): void
    {
        foreach ([Coefficients::BASE_TERMS, Coefficients::SECULAR_VARIATION_TERMS] as $terms) {
            self::assertCount(90, $terms);

            $seen = [];
            foreach ($terms as [$degree, $order, $g, $h]) {
                self::assertGreaterThanOrEqual(1, $degree);
                self::assertLessThanOrEqual(12, $degree);
                self::assertGreaterThanOrEqual(0, $order);
                self::assertLessThanOrEqual($degree, $order);
                self::assertArrayNotHasKey($degree . ',' . $order, $seen);
                $seen[$degree . ',' . $order] = true;
            }

            for ($degree = 1; $degree <= 12; $degree++) {
                for ($order = 0; $order <= $degree; $order++) {
                    self::assertArrayHasKey($degree . ',' . $order, $seen);
                }
            }
        }
    }

    public function testCompilerWritesAtomicallyAndLeavesNoTemporaryFiles(): void
    {
        $directory = $this->temporaryDirectory();
        $outputPath = $directory . '/Coefficients.php';

        try {
            $result = $this->runTool('tools/compile_coefficients.php', [
                '--output=' . $outputPath,
            ]);

            self::assertSame(0, $result['exit'], $result['output']);
            self::assertFileExists($outputPath);
            self::assertSame(
                (string) file_get_contents($this->root . '/src/Wmm2025/Coefficients.php'),
                (string) file_get_contents($outputPath),
                'Fresh compiler output must be byte-identical to the committed table.',
            );
            self::assertSame(['Coefficients.php'], $this->directoryEntries($directory));
        } finally {
            $this->removeDirectory($directory);
        }
    }

    public function testCompilerRejectsTruncatedPinAndPreservesExistingOutput(): void
    {
        $directory = $this->temporaryDirectory();
        $lines = (array) file($this->root . '/data/WMM.COF');
        $truncatedPath = $directory . '/WMM.COF';
        file_put_contents($truncatedPath, implode('', array_slice($lines, 0, 10)));

        $manifest = $this->manifest();
        $manifest['sha256'] = hash_file('sha256', $truncatedPath);
        $manifestPath = $directory . '/manifest.json';
        file_put_contents($manifestPath, json_encode($manifest, JSON_THROW_ON_ERROR));

        $outputPath = $directory . '/Coefficients.php';
        file_put_contents($outputPath, "sentinel\n");

        try {
            $result = $this->runTool('tools/compile_coefficients.php', [
                '--source=' . $truncatedPath,
                '--manifest=' . $manifestPath,
                '--output=' . $outputPath,
            ]);

            self::assertSame(1, $result['exit'], $result['output']);
            self::assertStringContainsString('Truncated', $result['output']);
            self::assertSame("sentinel\n", (string) file_get_contents($outputPath));
        } finally {
            $this->removeDirectory($directory);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function manifest(): array
    {
        $decoded = json_decode(
            (string) file_get_contents($this->root . '/data/source-manifest.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        self::assertIsArray($decoded);

        $manifest = [];
        foreach ($decoded as $key => $value) {
            self::assertIsString($key);
            $manifest[$key] = $value;
        }

        return $manifest;
    }

    /**
     * Run a development tool in a subprocess and capture its exit code.
     *
     * @param string $tool Repository-relative tool path.
     * @param list<string> $arguments Tool arguments.
     * @return array{exit: int, output: string}
     */
    private function runTool(string $tool, array $arguments): array
    {
        $command = escapeshellarg(PHP_BINARY)
            . ' ' . escapeshellarg($this->root . '/' . $tool)
            . ' ' . implode(' ', array_map(
                static fn(string $argument): string => escapeshellarg($argument),
                $arguments,
            ))
            . ' 2>&1';

        $lines = [];
        $exitCode = 0;
        exec($command, $lines, $exitCode);

        return ['exit' => $exitCode, 'output' => implode("\n", $lines)];
    }

    private function temporaryDirectory(): string
    {
        $directory = sys_get_temp_dir() . '/wmm2025_source_test_' . bin2hex(random_bytes(4));
        self::assertTrue(mkdir($directory));

        return $directory;
    }

    /**
     * @param string $directory Directory to list.
     * @return list<string>
     */
    private function directoryEntries(string $directory): array
    {
        $entries = scandir($directory);
        self::assertIsArray($entries);

        return array_values(array_diff($entries, ['.', '..']));
    }

    private function removeDirectory(string $directory): void
    {
        foreach ($this->directoryEntries($directory) as $entry) {
            unlink($directory . '/' . $entry);
        }
        rmdir($directory);
    }
}
