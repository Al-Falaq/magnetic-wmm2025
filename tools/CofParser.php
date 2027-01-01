<?php

declare(strict_types=1);

/**
 * Strict parser for the pinned official WMM2025 coefficient file.
 *
 * Development-time tooling only. Runtime code never reads the coefficient
 * file; this parser is shared by the compiler and the verifier so both
 * reject a truncated or dirty pin identically.
 */
final class CofParser
{
    /** Sentinel first token marking the end of the coefficient rows. */
    private const END_SENTINEL_PREFIX = '9999999999';

    private function __construct() {}

    /**
     * Parse and structurally validate WMM.COF contents.
     *
     * @param string $contents Raw file contents.
     * @param int $maxDegree Declared maximum spherical-harmonic degree.
     * @return array{
     *     epoch: float,
     *     header: string,
     *     base: list<array{degree: int, order: int, g: float, h: float, gToken: string, hToken: string}>,
     *     secularVariation: list<array{degree: int, order: int, g: float, h: float, gToken: string, hToken: string}>
     * }
     * @throws RuntimeException On any malformed, truncated or incomplete input.
     */
    public static function parse(string $contents, int $maxDegree = 12): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $contents);
        if ($lines === false) {
            throw new RuntimeException('Malformed WMM.COF: unable to split lines.');
        }

        $lines = array_values(array_filter($lines, static fn(string $line): bool => trim($line) !== ''));
        if ($lines === []) {
            throw new RuntimeException('Malformed WMM.COF: file is empty.');
        }

        $header = trim($lines[0]);
        $headerParts = preg_split('/\s+/', $header);
        if ($headerParts === false || count($headerParts) < 3 || ! is_numeric($headerParts[0])) {
            throw new RuntimeException('Malformed WMM.COF header.');
        }

        $base = [];
        $secularVariation = [];
        $seen = [];
        $terminated = false;

        foreach (array_slice($lines, 1) as $line) {
            $parts = preg_split('/\s+/', trim($line));
            if ($parts === false || $parts === []) {
                throw new RuntimeException('Malformed WMM.COF row.');
            }

            if (str_starts_with($parts[0], self::END_SENTINEL_PREFIX)) {
                $terminated = true;
                break;
            }

            if (count($parts) !== 6) {
                throw new RuntimeException('Malformed WMM.COF row: expected 6 fields.');
            }

            if (! ctype_digit($parts[0]) || ! ctype_digit($parts[1])) {
                throw new RuntimeException('Malformed WMM.COF row: degree/order must be integers.');
            }

            foreach ([$parts[2], $parts[3], $parts[4], $parts[5]] as $value) {
                if (! is_numeric($value) || ! is_finite((float) $value)) {
                    throw new RuntimeException('Malformed WMM.COF row: coefficient value is not finite numeric.');
                }
            }

            $degree = (int) $parts[0];
            $order = (int) $parts[1];

            if ($degree < 1 || $degree > $maxDegree || $order < 0 || $order > $degree) {
                throw new RuntimeException(sprintf(
                    'Malformed WMM.COF row: degree/order (%d, %d) outside declared coverage.',
                    $degree,
                    $order,
                ));
            }

            if (isset($seen[$degree][$order])) {
                throw new RuntimeException(sprintf(
                    'Malformed WMM.COF: duplicate term (%d, %d).',
                    $degree,
                    $order,
                ));
            }

            $seen[$degree][$order] = true;
            $base[] = [
                'degree' => $degree,
                'order' => $order,
                'g' => (float) $parts[2],
                'h' => (float) $parts[3],
                'gToken' => $parts[2],
                'hToken' => $parts[3],
            ];
            $secularVariation[] = [
                'degree' => $degree,
                'order' => $order,
                'g' => (float) $parts[4],
                'h' => (float) $parts[5],
                'gToken' => $parts[4],
                'hToken' => $parts[5],
            ];
        }

        if (! $terminated) {
            throw new RuntimeException('Truncated WMM.COF: end sentinel not found.');
        }

        for ($degree = 1; $degree <= $maxDegree; $degree++) {
            for ($order = 0; $order <= $degree; $order++) {
                if (! isset($seen[$degree][$order])) {
                    throw new RuntimeException(sprintf(
                        'Incomplete WMM.COF: missing term (%d, %d).',
                        $degree,
                        $order,
                    ));
                }
            }
        }

        return [
            'epoch' => (float) $headerParts[0],
            'header' => $header,
            'base' => $base,
            'secularVariation' => $secularVariation,
        ];
    }

    /**
     * Render one coefficient token as a safe PHP float literal.
     *
     * @param string $token Original numeric token from the pinned file.
     * @return string PHP literal preserving the pinned decimal value.
     */
    public static function floatLiteral(string $token): string
    {
        if (preg_match('/\A[+-]?\d+\.\d+\z/', $token) === 1) {
            return $token;
        }

        return var_export((float) $token, true);
    }
}
