<?php

declare(strict_types=1);

namespace AlFalaq\Magnetic\Wmm2025\Tests;

use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticEpoch;
use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticHeight;
use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticRequest;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Magnetic\Wmm2025\Wmm2025Model;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Independent pygeomag 1.1.0 cross-check (accessed 2026-12-31).
 *
 * Component tolerance 1e-5 nT covers the 12-decimal export precision plus
 * floating-point slack. The single -1.5 km HAE row lies outside the declared
 * provider interval and is asserted rejected, not silently compared.
 */
final class IndependentCrossCheckTest extends TestCase
{
    public function testProviderMatchesIndependentPygeomagVectorsWithinDeclaredCoverage(): void
    {
        $model = new Wmm2025Model();
        $vectors = $this->independentVectors();
        self::assertCount(9, $vectors);

        $compared = 0;
        $rejected = 0;

        foreach ($vectors as $vector) {
            $request = new GeomagneticRequest(
                Coordinates::fromDegrees($vector['latitudeDegrees'], $vector['longitudeDegrees']),
                GeomagneticEpoch::fromDecimalYear($vector['epoch']),
                GeomagneticHeight::fromKilometres($vector['heightKm']),
            );

            if ($vector['heightKm'] < Wmm2025Model::MIN_HEIGHT_KM) {
                $rejected++;
                try {
                    $model->evaluate($request);
                    self::fail('Expected ValidationException below the declared HAE interval.');
                } catch (ValidationException) {
                    continue;
                }
            }

            $evaluation = $model->evaluate($request);
            $label = sprintf(
                'pygeomag epoch=%.2f h=%.2f km lat=%.3f lon=%.3f',
                $vector['epoch'],
                $vector['heightKm'],
                $vector['latitudeDegrees'],
                $vector['longitudeDegrees'],
            );

            self::assertEqualsWithDelta($vector['northNt'], $evaluation->northNanotesla, 1.0e-5, $label . ' north nT (tol 1e-5 nT)');
            self::assertEqualsWithDelta($vector['eastNt'], $evaluation->eastNanotesla, 1.0e-5, $label . ' east nT (tol 1e-5 nT)');
            self::assertEqualsWithDelta($vector['downNt'], $evaluation->downNanotesla, 1.0e-5, $label . ' down nT (tol 1e-5 nT)');
            $compared++;
        }

        self::assertSame(8, $compared);
        self::assertSame(1, $rejected);
    }

    /**
     * @return list<array{epoch: float, heightKm: float, latitudeDegrees: float, longitudeDegrees: float, northNt: float, eastNt: float, downNt: float}>
     */
    private function independentVectors(): array
    {
        $path = dirname(__DIR__) . '/tests/Vectors/INDEPENDENT_WMM2025_VECTORS.csv';
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false || $lines === []) {
            throw new RuntimeException('Unable to read independent WMM2025 vectors fixture.');
        }

        $vectors = [];
        foreach (array_slice($lines, 1) as $line) {
            $parts = explode(',', trim($line));
            if (count($parts) < 7) {
                throw new RuntimeException('Malformed independent WMM2025 vector row.');
            }

            $vectors[] = [
                'epoch' => (float) $parts[0],
                'heightKm' => (float) $parts[1],
                'latitudeDegrees' => (float) $parts[2],
                'longitudeDegrees' => (float) $parts[3],
                'northNt' => (float) $parts[4],
                'eastNt' => (float) $parts[5],
                'downNt' => (float) $parts[6],
            ];
        }

        return $vectors;
    }
}
