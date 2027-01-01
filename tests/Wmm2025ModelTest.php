<?php

declare(strict_types=1);

namespace AlFalaq\Magnetic\Wmm2025\Tests;

use AlFalaq\AlFalaq\Geomagnetism\Contracts\GeomagneticModel;
use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticEpoch;
use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticEvaluation;
use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticHeight;
use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticRequest;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Magnetic\Wmm2025\Coefficients;
use AlFalaq\Magnetic\Wmm2025\Wmm2025Model;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionNamedType;
use RuntimeException;

/**
 * Official-vector, identity and coverage-boundary contract for the provider.
 *
 * NED tolerance 0.051 nT covers the published 0.1 nT rounding (half unit
 * 0.05 nT) plus floating-point slack; angle tolerance 0.006 degrees covers
 * the published 0.01 degree rounding. See the admission record.
 */
final class Wmm2025ModelTest extends TestCase
{
    private Wmm2025Model $model;

    protected function setUp(): void
    {
        $this->model = new Wmm2025Model();
    }

    public function testModelImplementsCorePortExactly(): void
    {
        self::assertInstanceOf(GeomagneticModel::class, $this->model);

        $evaluate = new ReflectionMethod(Wmm2025Model::class, 'evaluate');
        $parameter = $evaluate->getParameters()[0];
        $parameterType = $parameter->getType();
        $returnType = $evaluate->getReturnType();

        self::assertSame(
            GeomagneticRequest::class,
            $parameterType instanceof ReflectionNamedType ? $parameterType->getName() : null,
        );
        self::assertSame(
            GeomagneticEvaluation::class,
            $returnType instanceof ReflectionNamedType ? $returnType->getName() : null,
        );
    }

    public function testOfficialWmm2025SurfaceAndAltitudeVectorsMatch(): void
    {
        $vectors = $this->officialVectors();
        self::assertCount(12, $vectors);

        foreach ($vectors as $vector) {
            $evaluation = $this->model->evaluate($this->request(
                $vector['epoch'],
                $vector['heightKm'],
                $vector['latitudeDegrees'],
                $vector['longitudeDegrees'],
            ));

            $label = sprintf(
                'WMM2025 epoch=%.1f h=%.0f km lat=%.0f lon=%.0f',
                $vector['epoch'],
                $vector['heightKm'],
                $vector['latitudeDegrees'],
                $vector['longitudeDegrees'],
            );

            self::assertEqualsWithDelta($vector['northNt'], $evaluation->northNanotesla, 0.051, $label . ' north nT (tol 0.051 nT)');
            self::assertEqualsWithDelta($vector['eastNt'], $evaluation->eastNanotesla, 0.051, $label . ' east nT (tol 0.051 nT)');
            self::assertEqualsWithDelta($vector['downNt'], $evaluation->downNanotesla, 0.051, $label . ' down nT (tol 0.051 nT)');
            self::assertEqualsWithDelta($vector['horizontalNt'], $evaluation->horizontalIntensityNt(), 0.051, $label . ' horizontal intensity nT (tol 0.051 nT)');
            self::assertEqualsWithDelta($vector['totalNt'], $evaluation->totalIntensityNt(), 0.051, $label . ' total intensity nT (tol 0.051 nT)');
            self::assertEqualsWithDelta($vector['inclinationDegrees'], $evaluation->inclinationDegrees(), 0.006, $label . ' inclination degrees (tol 0.006 deg)');
            self::assertEqualsWithDelta($vector['declinationDegrees'], $evaluation->declinationDegreesEast(), 0.006, $label . ' declination degrees east (tol 0.006 deg)');
        }
    }

    public function testDerivedQuantitiesAgreeWithReturnedNedComponents(): void
    {
        $evaluation = $this->model->evaluate($this->request(2026.25, 5.0, 45.0, 135.0));

        $north = $evaluation->northNanotesla;
        $east = $evaluation->eastNanotesla;
        $down = $evaluation->downNanotesla;

        self::assertEqualsWithDelta(
            rad2deg(atan2($east, $north)),
            $evaluation->declinationDegreesEast(),
            1.0e-12,
            'declination must equal atan2(E, N) in degrees (tol 1e-12 deg)',
        );
        self::assertEqualsWithDelta(
            rad2deg(atan2($down, hypot($north, $east))),
            $evaluation->inclinationDegrees(),
            1.0e-12,
            'inclination must equal atan2(D, H) in degrees (tol 1e-12 deg)',
        );
        self::assertEqualsWithDelta(
            hypot($north, $east),
            $evaluation->horizontalIntensityNt(),
            1.0e-12,
            'horizontal intensity must equal hypot(N, E) in nT (tol 1e-12 nT)',
        );
        self::assertEqualsWithDelta(
            hypot(hypot($north, $east), $down),
            $evaluation->totalIntensityNt(),
            1.0e-12,
            'total intensity must equal hypot(H, D) in nT (tol 1e-12 nT)',
        );
    }

    public function testExactIdentityAppearsInSerializedEvaluation(): void
    {
        $evaluation = $this->model->evaluate($this->request(2025.0, 0.0, 3.139, 101.6869));
        $payload = $evaluation->toArray();

        self::assertSame('wmm2025', $payload['model_family']);
        self::assertSame(Wmm2025Model::MODEL_REVISION, $payload['model_revision']);
        self::assertSame(Coefficients::DIGEST, $payload['coefficient_source']['digest']);
        self::assertSame('2025.0..2030.0', $payload['coefficient_source']['range']);
        self::assertSame('geomagnetic.coefficients.wmm2025', $payload['coefficient_source']['id']);
        self::assertSame('official_data', $payload['coefficient_source']['kind']);
        self::assertSame('geomagnetic.evaluator.wmm2025', $payload['evaluator_source']['id']);
        self::assertSame('algorithm', $payload['evaluator_source']['kind']);
        self::assertSame('reference-provider-1', $payload['evaluator_source']['version']);
        self::assertSame('WMM-2025 11/13/2024', $payload['coefficient_source']['version']);
    }

    public function testAbsentAssessmentsSerializeAsNullAndNoStatusKeysAppear(): void
    {
        $payload = $this->model->evaluate($this->request(2025.0, 0.0, 3.139, 101.6869))->toArray();

        self::assertArrayHasKey('declination_accuracy', $payload);
        self::assertArrayHasKey('compass_zone_assessment', $payload);
        self::assertNull($payload['declination_accuracy']);
        self::assertNull($payload['compass_zone_assessment']);
        self::assertArrayNotHasKey('status', $payload);
        self::assertArrayNotHasKey('applicability_status', $payload);
        self::assertArrayNotHasKey('unavailable', $payload);
    }

    /**
     * @return iterable<string, array{0: float, 1: float, 2: string}>
     */
    public static function outsideCoverageProvider(): iterable
    {
        yield 'epoch before 2025.0' => [2024.9, 0.0, 'epoch'];
        yield 'epoch after 2030.0' => [2030.1, 0.0, 'epoch'];
        yield 'height below -1 km' => [2025.0, -1.5, 'height'];
        yield 'height above 850 km' => [2025.0, 851.0, 'height'];
    }

    #[DataProvider('outsideCoverageProvider')]
    public function testOutsideDeclaredCoverageThrowsValidationException(
        float $epoch,
        float $heightKm,
        string $expectedField,
    ): void {
        try {
            $this->model->evaluate($this->request($epoch, $heightKm, 3.139, 101.6869));
            self::fail('Expected ValidationException for out-of-coverage request.');
        } catch (ValidationException $exception) {
            self::assertStringContainsString($expectedField, $exception->getMessage());
        }
    }

    public function testCoverageBoundariesAreInclusive(): void
    {
        $boundaryRequests = [
            $this->request(2025.0, 0.0, 3.139, 101.6869),
            $this->request(2030.0, 0.0, 3.139, 101.6869),
            $this->request(2025.0, -1.0, 3.139, 101.6869),
            $this->request(2025.0, 850.0, 3.139, 101.6869),
        ];

        foreach ($boundaryRequests as $boundaryRequest) {
            $evaluation = $this->model->evaluate($boundaryRequest);
            self::assertTrue(is_finite($evaluation->northNanotesla), 'north component must be finite at a coverage boundary');
            self::assertTrue(is_finite($evaluation->eastNanotesla), 'east component must be finite at a coverage boundary');
            self::assertTrue(is_finite($evaluation->downNanotesla), 'down component must be finite at a coverage boundary');
        }
    }

    public function testEvaluatorDoesNotSilentlyIgnoreHeight(): void
    {
        $surface = $this->model->evaluate($this->request(2025.0, 0.0, 0.0, 120.0));
        $altitude = $this->model->evaluate($this->request(2025.0, 100.0, 0.0, 120.0));

        self::assertNotSame($surface->northNanotesla, $altitude->northNanotesla);
        self::assertNotSame($surface->downNanotesla, $altitude->downNanotesla);
    }

    private function request(
        float $epoch,
        float $heightKm,
        float $latitudeDegrees,
        float $longitudeDegrees,
    ): GeomagneticRequest {
        return new GeomagneticRequest(
            Coordinates::fromDegrees($latitudeDegrees, $longitudeDegrees),
            GeomagneticEpoch::fromDecimalYear($epoch),
            GeomagneticHeight::fromKilometres($heightKm),
        );
    }

    /**
     * @return list<array{
     *     epoch: float,
     *     heightKm: float,
     *     latitudeDegrees: float,
     *     longitudeDegrees: float,
     *     northNt: float,
     *     eastNt: float,
     *     downNt: float,
     *     horizontalNt: float,
     *     totalNt: float,
     *     inclinationDegrees: float,
     *     declinationDegrees: float
     * }>
     */
    private function officialVectors(): array
    {
        $path = dirname(__DIR__) . '/tests/Vectors/WMM2025_TEST_VALUES.txt';
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            throw new RuntimeException('Unable to read official WMM2025 test values fixture.');
        }

        $vectors = [];
        foreach ($lines as $line) {
            if (str_starts_with(ltrim($line), '#') || trim($line) === '') {
                continue;
            }
            $parts = preg_split('/\s+/', trim($line));
            if ($parts === false || count($parts) < 11) {
                throw new RuntimeException('Malformed official WMM2025 test-vector row.');
            }

            $longitude = (float) $parts[3];
            if ($longitude > 180.0) {
                $longitude -= 360.0;
            }

            $vectors[] = [
                'epoch' => (float) $parts[0],
                'heightKm' => (float) $parts[1],
                'latitudeDegrees' => (float) $parts[2],
                'longitudeDegrees' => $longitude,
                'northNt' => (float) $parts[4],
                'eastNt' => (float) $parts[5],
                'downNt' => (float) $parts[6],
                'horizontalNt' => (float) $parts[7],
                'totalNt' => (float) $parts[8],
                'inclinationDegrees' => (float) $parts[9],
                'declinationDegrees' => (float) $parts[10],
            ];
        }

        return $vectors;
    }
}
