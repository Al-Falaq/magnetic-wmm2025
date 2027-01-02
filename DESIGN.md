# Design — `al-falaq/magnetic-wmm2025`

`al-falaq/magnetic-wmm2025` is the reference standard-WMM2025 provider
package. It implements the core `GeomagneticModel` port
(`AlFalaq\AlFalaq\Geomagnetism\Contracts\GeomagneticModel`) and evaluates
the field through the shared pure-PHP kernel
(`al-falaq/geomagnetic-kernel`). Core never depends on this package.

## Boundary

This package owns everything model-specific for standard WMM2025:

- The pinned official coefficient set, compiled into PHP constants in
  `src/Wmm2025/Coefficients.php` at development time from the checked-in
  `data/WMM.COF`. Runtime code never opens that file.
- The declared coverage intervals (epoch and HAE), the spherical reference
  radius, and the linear secular-variation interpretation.
- The model family/revision identity and the evaluator/coefficient
  `CalculationSource` provenance emitted on every evaluation.
- The decision, recorded in the admission record, to declare no
  declination-accuracy or compass-zone statement (both assessments are
  always `null`).

This package never:

- Reads a clock, the network, environment or any file at runtime.
- Supplies implicit epoch or height defaults; the core request carries all
  three inputs explicitly.
- Emits status-like outcomes; out-of-coverage requests throw the core
  `ValidationException`.
- Contains WMMHR2025 or IGRF-14 material; those repositories remain
  reserved placeholders with their own future admission records.

All model-specific values are frozen in
`docs/governance/wmm2025-admission-record.md`; this document records the
package mechanics, not additional policy.

## Numeric pipeline

1. Validate the request epoch against `[2025.0, 2030.0]` and HAE height
   against `[-1.0, 850.0]` km (inclusive), throwing `ValidationException`
   outside.
2. Interpolate the pinned main-field coefficients with the pinned linear
   secular variation to the request epoch (kernel
   `CoefficientInterpolator`).
3. Synthesize local geodetic NED components with the kernel
   `FieldSynthesizer` at the model reference radius of 6371.2 km.
4. Construct the core `GeomagneticEvaluation` with the pinned
   provenance; core derives declination, inclination, `H` and `F` from the
   returned NED components.

## Verification

- `tools/compile_coefficients.php` compiles `data/WMM.COF` into the
  generated table atomically (temp file, close, rename) and refuses
  digest mismatches and truncated pins.
- `tools/verify_coefficients.php` re-checks the manifest digest and every
  compiled value against the pinned source.
- PHPUnit covers official NOAA vectors, an independent pygeomag
  cross-check, exact identity, inclusive coverage boundaries and a
  no-I/O token scan over `src/`.
- CI additionally runs the kernel conformance suite against this provider
  (`tests/conformance_provider.php`) using the tagged core/kernel `1.0.0`
  checkouts wired through CI-only path repositories.
