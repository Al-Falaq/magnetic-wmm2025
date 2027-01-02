<?php

declare(strict_types=1);

namespace AlFalaq\Magnetic\Wmm2025;

use AlFalaq\AlFalaq\Geomagnetism\Contracts\GeomagneticModel;
use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticEvaluation;
use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticRequest;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CalculationSource;
use AlFalaq\GeomagneticKernel\Geodesy\GeodeticPoint;
use AlFalaq\GeomagneticKernel\Harmonics\CoefficientInterpolator;
use AlFalaq\GeomagneticKernel\Harmonics\FieldSynthesizer;
use AlFalaq\GeomagneticKernel\Harmonics\GaussCoefficients;
use AlFalaq\GeomagneticKernel\Harmonics\GaussTerm;

/**
 * Reference WMM2025 geomagnetic field provider.
 *
 * Evaluates the pinned compiled coefficient table through the shared kernel
 * primitives. Supported coverage, interpretation and provenance are frozen
 * in the package admission record: decimal-year epochs from 2025.0 through
 * 2030.0 inclusive and heights from -1.0 km through 850.0 km HAE inclusive.
 * Requests outside that coverage are rejected. No declination accuracy or
 * compass-zone statement is declared, so both optional assessments are null.
 */
final readonly class Wmm2025Model implements GeomagneticModel
{
    /** Stable lowercase model-family identifier. */
    public const MODEL_FAMILY = 'wmm2025';

    /** Immutable model revision for the pinned coefficient set. */
    public const MODEL_REVISION = 'wmm2025-2025.0';

    /** First supported decimal-year epoch, inclusive. */
    public const VALID_FROM_EPOCH = 2025.0;

    /** Last supported decimal-year epoch, inclusive. */
    public const VALID_TO_EPOCH = 2030.0;

    /** Lowest supported height above the WGS84 ellipsoid in kilometres, inclusive. */
    public const MIN_HEIGHT_KM = -1.0;

    /** Highest supported height above the WGS84 ellipsoid in kilometres, inclusive. */
    public const MAX_HEIGHT_KM = 850.0;

    /** Spherical-harmonic reference radius in kilometres for this model. */
    public const REFERENCE_RADIUS_KM = 6371.2;

    private GaussCoefficients $baseCoefficients;

    private GaussCoefficients $secularVariationCoefficients;

    /**
     * Bind the provider to the pinned compiled coefficient table.
     *
     * The table is built solely from the compiled constants; no coefficient
     * file is opened and no caller-supplied table can silently replace the
     * admitted one.
     */
    public function __construct()
    {
        $this->baseCoefficients = self::coefficientsFromTerms(Coefficients::BASE_TERMS);
        $this->secularVariationCoefficients = self::coefficientsFromTerms(Coefficients::SECULAR_VARIATION_TERMS);
    }

    /**
     * Evaluate the local NED field for one explicit request.
     *
     * @param GeomagneticRequest $request Explicit place, epoch and HAE height.
     * @return GeomagneticEvaluation Field components with pinned provenance and null assessments.
     * @throws ValidationException When the epoch or height is outside declared coverage.
     */
    public function evaluate(GeomagneticRequest $request): GeomagneticEvaluation
    {
        $epoch = $request->epoch->decimalYear();
        if ($epoch < self::VALID_FROM_EPOCH || $epoch > self::VALID_TO_EPOCH) {
            throw new ValidationException(sprintf(
                'Invalid epoch %F: WMM2025 supports decimal years from %F through %F.',
                $epoch,
                self::VALID_FROM_EPOCH,
                self::VALID_TO_EPOCH,
            ));
        }

        $heightKm = $request->height->kilometres();
        if ($heightKm < self::MIN_HEIGHT_KM || $heightKm > self::MAX_HEIGHT_KM) {
            throw new ValidationException(sprintf(
                'Invalid height %F km HAE: WMM2025 supports heights from %F km through %F km.',
                $heightKm,
                self::MIN_HEIGHT_KM,
                self::MAX_HEIGHT_KM,
            ));
        }

        $point = new GeodeticPoint(
            $request->coordinates->latitude,
            $request->coordinates->longitude,
            $heightKm,
        );

        $coefficients = CoefficientInterpolator::withSecularVariation(
            $this->baseCoefficients,
            $this->secularVariationCoefficients,
            Coefficients::EPOCH_DECIMAL_YEAR,
            $epoch,
        );

        $field = FieldSynthesizer::synthesize($point, $coefficients, self::REFERENCE_RADIUS_KM);

        return new GeomagneticEvaluation(
            request: $request,
            modelFamily: self::MODEL_FAMILY,
            modelRevision: self::MODEL_REVISION,
            evaluatorSource: self::evaluatorSource(),
            coefficientSource: self::coefficientSource(),
            northNanotesla: $field->north,
            eastNanotesla: $field->east,
            downNanotesla: $field->down,
            declinationAccuracy: null,
            compassZoneAssessment: null,
        );
    }

    /**
     * Evaluator provenance for every evaluation.
     *
     * @return CalculationSource Algorithm source identifying this provider.
     */
    public static function evaluatorSource(): CalculationSource
    {
        return CalculationSource::algorithm(
            'geomagnetic.evaluator.wmm2025',
            'reference-provider-1',
        );
    }

    /**
     * Coefficient provenance for every evaluation.
     *
     * @return CalculationSource Official-data source with pinned digest and range.
     */
    public static function coefficientSource(): CalculationSource
    {
        return CalculationSource::officialData(
            'geomagnetic.coefficients.wmm2025',
            Coefficients::DIGEST,
            '2025.0..2030.0',
            'WMM-2025 11/13/2024',
        );
    }

    /**
     * Build a kernel coefficient table from compiled term tuples.
     *
     * @param list<array{int, int, float, float}> $terms Compiled [degree, order, g, h] tuples.
     * @return GaussCoefficients Kernel coefficient table.
     */
    private static function coefficientsFromTerms(array $terms): GaussCoefficients
    {
        $gaussTerms = [];
        foreach ($terms as [$degree, $order, $g, $h]) {
            $gaussTerms[] = new GaussTerm($degree, $order, $g, $h);
        }

        return new GaussCoefficients($gaussTerms);
    }
}
