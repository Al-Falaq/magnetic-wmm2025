<?php

declare(strict_types=1);

// Development-time verifier: checks the pinned source digest against
// data/source-manifest.json and that src/Wmm2025/Coefficients.php is exactly
// the table compiled from that source (counts, coverage and every value).

require_once __DIR__ . '/CofParser.php';

$usage = 'Usage: php tools/verify_coefficients.php [--manifest=<source-manifest.json>] [--source=<WMM.COF>] [--coefficients=<Coefficients.php>]';

/**
 * Parse `--name=value` and `--name value` options.
 *
 * @param list<string> $arguments Raw CLI arguments including the script path.
 * @return array<string, string>
 */
function parseOptions(array $arguments): array
{
    $options = [];
    $count = count($arguments);
    for ($index = 1; $index < $count; $index++) {
        $argument = $arguments[$index];
        if (str_starts_with($argument, '--')) {
            $body = substr($argument, 2);
            $equals = strpos($body, '=');
            if ($equals !== false) {
                $options[substr($body, 0, $equals)] = substr($body, $equals + 1);
                continue;
            }
            $next = $arguments[$index + 1] ?? null;
            if ($next === null || str_starts_with($next, '--')) {
                fwrite(STDERR, "Missing value for --{$body}\n");
                exit(2);
            }
            $options[$body] = $next;
            $index++;
            continue;
        }
        fwrite(STDERR, "Unknown argument: {$argument}\n");
        exit(2);
    }

    return $options;
}

/** @param list<string> $failures */
function fail(array $failures): never
{
    foreach ($failures as $failure) {
        fwrite(STDERR, $failure . "\n");
    }
    exit(1);
}

/**
 * Compare compiled tuples against pinned-source terms, recording failures.
 *
 * @param list<array{degree: int, order: int, g: float, h: float}> $expected Pinned-source terms.
 * @param list<array{int, int, float, float}> $compiled Compiled constant tuples.
 * @param list<string> $failures Collected failure messages, appended in place.
 */
function compareTerms(string $label, array $expected, array $compiled, array &$failures): void
{
    if (count($expected) !== count($compiled)) {
        $failures[] = sprintf(
            '%s term count mismatch: source %d, compiled %d.',
            $label,
            count($expected),
            count($compiled),
        );
        return;
    }

    foreach ($expected as $index => $row) {
        $compiledRow = $compiled[$index] ?? null;
        if ($compiledRow === null || count($compiledRow) !== 4) {
            $failures[] = sprintf('%s term %d is not a [degree, order, g, h] tuple.', $label, $index);
            continue;
        }
        [$degree, $order, $g, $h] = array_values($compiledRow);
        if ($degree !== $row['degree'] || $order !== $row['order'] || $g !== $row['g'] || $h !== $row['h']) {
            $failures[] = sprintf('%s term %d (%d, %d) differs from the pinned source.', $label, $index, $row['degree'], $row['order']);
        }
    }
}

$options = parseOptions($argv ?? []);
foreach (array_keys($options) as $key) {
    if (! in_array($key, ['manifest', 'source', 'coefficients'], true)) {
        fwrite(STDERR, "Unknown option: --{$key}\n{$usage}\n");
        exit(2);
    }
}

$root = dirname(__DIR__);
$manifestPath = $options['manifest'] ?? $root . '/data/source-manifest.json';
$sourcePath = $options['source'] ?? $root . '/data/WMM.COF';
$coefficientsPath = $options['coefficients'] ?? $root . '/src/Wmm2025/Coefficients.php';

$failures = [];

if (! is_file($manifestPath)) {
    fwrite(STDERR, "Manifest not found: {$manifestPath}\n");
    exit(2);
}

$manifestRaw = file_get_contents($manifestPath);
$manifest = $manifestRaw === false ? null : json_decode($manifestRaw, true, 512);
if (! is_array($manifest)) {
    fail(['Malformed manifest: expected a JSON object.']);
}

$digestValue = $manifest['sha256'] ?? null;
$epochValue = $manifest['epoch_decimal_year'] ?? null;
$degreeValue = $manifest['max_degree'] ?? null;
if (! is_string($digestValue) || preg_match('/\A[a-f0-9]{64}\z/', $digestValue) !== 1) {
    $failures[] = 'Malformed manifest: sha256 must be a lowercase 64-hex digest.';
}
if (! is_int($epochValue) && ! is_float($epochValue)) {
    $failures[] = 'Malformed manifest: epoch_decimal_year must be numeric.';
}
if (! is_int($degreeValue)) {
    $failures[] = 'Malformed manifest: max_degree must be an integer.';
}
if ($failures !== []) {
    fail($failures);
}

$manifestDigest = is_string($digestValue) ? $digestValue : '';
$manifestEpoch = is_int($epochValue) || is_float($epochValue) ? (float) $epochValue : 0.0;
$manifestMaxDegree = is_int($degreeValue) ? $degreeValue : 0;

if (! is_file($sourcePath)) {
    fwrite(STDERR, "Coefficient source not found: {$sourcePath}\n");
    exit(2);
}

$sourceDigest = hash_file('sha256', $sourcePath);
if ($sourceDigest === false || $sourceDigest !== $manifestDigest) {
    $failures[] = "Source digest mismatch: manifest {$manifestDigest}, computed " . ($sourceDigest === false ? '(unreadable)' : $sourceDigest) . '.';
}

$contents = file_get_contents($sourcePath);
$parsed = null;
if ($contents === false) {
    $failures[] = "Unable to read coefficient source: {$sourcePath}";
} else {
    try {
        $parsed = CofParser::parse($contents, $manifestMaxDegree);
    } catch (RuntimeException $exception) {
        $failures[] = $exception->getMessage();
    }
}

if ($parsed !== null && $manifestEpoch !== $parsed['epoch']) {
    $failures[] = sprintf(
        'Manifest epoch %.4F does not match source header epoch %.4F.',
        $manifestEpoch,
        $parsed['epoch'],
    );
}

if (! is_file($coefficientsPath)) {
    fwrite(STDERR, "Compiled coefficients not found: {$coefficientsPath}\n");
    exit(2);
}

require_once $coefficientsPath;

if (! class_exists('AlFalaq\Magnetic\Wmm2025\Coefficients', false)) {
    fail(['Compiled coefficients file does not declare AlFalaq\Magnetic\Wmm2025\Coefficients.']);
}

$compiledDigest = \AlFalaq\Magnetic\Wmm2025\Coefficients::DIGEST;
if ($compiledDigest !== $manifestDigest) {
    $failures[] = "Compiled digest mismatch: manifest {$manifestDigest}, compiled {$compiledDigest}.";
}

if (\AlFalaq\Magnetic\Wmm2025\Coefficients::EPOCH_DECIMAL_YEAR !== $manifestEpoch) {
    $failures[] = sprintf(
        'Compiled epoch mismatch: manifest %.4F, compiled %.4F.',
        $manifestEpoch,
        \AlFalaq\Magnetic\Wmm2025\Coefficients::EPOCH_DECIMAL_YEAR,
    );
}

if (\AlFalaq\Magnetic\Wmm2025\Coefficients::MAX_DEGREE !== $manifestMaxDegree) {
    $failures[] = sprintf(
        'Compiled max degree mismatch: manifest %d, compiled %d.',
        $manifestMaxDegree,
        \AlFalaq\Magnetic\Wmm2025\Coefficients::MAX_DEGREE,
    );
}

if ($parsed !== null) {
    compareTerms('Base', $parsed['base'], \AlFalaq\Magnetic\Wmm2025\Coefficients::BASE_TERMS, $failures);
    compareTerms('SecularVariation', $parsed['secularVariation'], \AlFalaq\Magnetic\Wmm2025\Coefficients::SECULAR_VARIATION_TERMS, $failures);
}

if ($failures !== []) {
    fail($failures);
}

fwrite(STDOUT, "OK: {$sourcePath} digest and compiled table verified against {$manifestPath}.\n");
exit(0);
