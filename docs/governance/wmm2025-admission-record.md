# WMM2025 Admission Record — `al-falaq/magnetic-wmm2025`

| Field | Value |
|---|---|
| Record status | Prepared 2027-01-02 under accepted ADR v2. Final admission and publication remain conditional on magnetism PR 5 (compatibility matrix and preview retirement) and on stable `al-falaq/al-falaq` 1.0.0 and `al-falaq/geomagnetic-kernel` 1.0.0 tags. CI validation in PR 4 uses commit-pinned checkouts (§2). |
| Governing records | ADR v2 `magnetic-model-placement-and-extension` (accepted 2026-12-28); geomagnetism contract and model placement design (§5–§7); single normative core API copy in core `docs/artifacts/2026-12-28-geomagnetism-api-design-review.md` (§2–§4), referenced rather than restated here. |

## 1. Immutable identifier

- **Admission identifier:** `al-falaq.magnetic-wmm2025.admission.v1`
- **Model family:** `wmm2025`
- **Model revision:** `wmm2025-2025.0`
- **Coefficient digest:** `dfa8597825af4e0b87ff4198a5b4fb661b3c49f4cd090cd0164e0259b075582f` (SHA-256 of `data/WMM.COF`)
- **Evaluator source id:** `geomagnetic.evaluator.wmm2025` (`reference-provider-1`)
- **Coefficient source id:** `geomagnetic.coefficients.wmm2025`

Any change to the coefficient source, epoch interval, HAE interval, reference
radius, interpolation rule, accuracy statement or compass-zone statement is a
new admission revision with a new immutable identifier detail; existing
revisions are never edited in place.

## 2. Source

- **Exact coefficient file:** `data/WMM.COF`, checked in byte-for-byte.
  Header: `2025.0            WMM-2025     11/13/2024`. Degree/order 12,
  90 coefficient rows.
- **SHA-256:** `dfa8597825af4e0b87ff4198a5b4fb661b3c49f4cd090cd0164e0259b075582f`
  (recomputed from the checked-in bytes on 2027-01-02; matches
  `data/source-manifest.json`, the compile-time check in
  `tools/compile_coefficients.php` and `tools/verify_coefficients.php`).
- **Publisher:** NOAA National Centers for Environmental Information (NCEI),
  World Magnetic Model 2025,
  <https://www.ncei.noaa.gov/products/world-magnetic-model> (accessed
  2026-12-31; bytes re-verified 2027-01-02). The direct coefficient-file URL
  `https://www.ncei.noaa.gov/sites/default/files/2025-02/WMM2025.COF`
  returned HTTP 404 on 2026-12-31; the checked-in bytes match byte-for-byte
  the independently hosted copies recorded in the geomagnetic-kernel fixture
  README (AVSLab/Basilisk and Tronald/CoordinateSharp commit-pinned mirrors,
  all sharing the digest above). Full provenance is recorded in
  `data/source-manifest.json` and at
  <https://github.com/Al-Falaq/geomagnetic-kernel/blob/faf469682c4fbbbfde43e2eed586589ab250d0ef/tests/Vectors/README.md>.
- **Dataset citation:** NOAA NCEI Geomagnetic Modeling Team; British
  Geological Survey (2024), *World Magnetic Model 2025*,
  <https://doi.org/10.25921/aqfd-sd83>.
- **Technical report:** Chulliat et al. (2025), *The US/UK World Magnetic
  Model for 2025–2030: Technical Report*, NOAA NCEI,
  <https://doi.org/10.25923/prbc-s316> (accessed 2027-01-02).
- **Licence:** U.S. Government public-domain material. Required notice
  (verbatim from the NCEI WMM product page, accessed 2027-01-02): "The WMM
  source code is in the public domain and not licensed or under copyright.
  The information and software may be used freely by the public. As required
  by 17 U.S.C. 403, third parties producing copyrighted works consisting
  predominantly of the material produced by U.S. government agencies must
  provide notice with such work(s) identifying the U.S. Government material
  incorporated and stating that such material is not subject to copyright
  protection." This package's own code is MIT-licensed; the pinned
  coefficient file keeps the notice above.
- **Dependency pins for validation:** core `979c4b24b78bbda9bbd7c8265ceae01dd5386fdb`
  (PR 2 merge) and kernel `faf469682c4fbbbfde43e2eed586589ab250d0ef` (PR 3
  merge), resolved in CI through CI-only path repositories. The committed
  manifest declares `al-falaq/al-falaq: ^1.0.0` and
  `al-falaq/geomagnetic-kernel: ^1.0.0` with no path repositories.

## 3. Dated written interpretation

Interpretation frozen 2027-01-02 from the sources in §2 and §6. This is the
sole place model-specific policy lives; `src/` contains only its compiled
expression.

- **Units:** geodetic latitude/longitude in degrees; height in kilometres
  above the WGS84 ellipsoid (HAE); epoch as a decimal year; field components
  in nanoteslas (nT) in the local geodetic north-east-down (NED) frame;
  declination east-positive degrees, derived by core from the NED components.
- **Height datum:** HAE only. No terrain, mean-sea-level or geoid conversion
  is performed (the NCEI page notes its software may convert AMSL to HAE;
  this package's core request contract is HAE-only, so no such conversion
  exists here).
- **Epoch semantics:** linear secular variation from the 2025.0 main-field
  coefficients, `g(t) = g(2025.0) + (t − 2025.0) · ġ`, likewise for `h`,
  computed by the kernel interpolator. Date validity `2025.0 to 2030.0`
  decimal years, inclusive (NCEI WMM product page input parameters,
  accessed 2027-01-02).
- **Geodetic conversion and signs:** WGS84 geodetic point → geocentric
  spherical coordinates → Schmidt semi-normalized harmonic synthesis →
  rotation into the local geodetic NED frame, all via kernel primitives
  (`Wgs84`, `SchmidtLegendre`, `FieldSynthesizer`). Published `X`/`Y`/`Z`
  map to north/east/down. Evaluation at the exact poles is finite (pole-safe
  basis ratio in the kernel).
- **Reference radius:** 6371.2 km, the spherical-harmonic reference radius
  of the published model software; validated empirically by the official
  vectors in §6 (maximum NED component difference 0.04868 nT and maximum
  derived H/F difference 0.04999 nT, inside the published 0.1 nT rounding).
- **Declared coverage (provider-enforced, `ValidationException` outside):**
  - Epoch: `[2025.0, 2030.0]` decimal years inclusive.
  - HAE: `[-1.0, 850.0]` km inclusive — the WMM specification validity
    interval in the technical report (§1 and §3.5): "valid from 1 km below
    the WGS 84 ellipsoid surface to at least 850 km above it"
    (MIL-PRF-89500B, Department of Defense, 2019). The upper bound is the
    specification-guaranteed bound, not a claim that the field is unusable
    beyond it; the technical report (§3.5, Table 17) gives component- and
    activity-dependent validity at greater heights which this package does
    not declare.
- **Declination accuracy: not declared (`null`).** Evaluated and recorded,
  deliberately not emitted: the WMM2025 error model (technical report §3.4,
  equation (43); NCEI accuracy page Table 3, accessed 2027-01-02) gives a
  surface declination uncertainty
  `δD = sqrt(0.26² + (5417/H)²)` degrees with `H` in nT. That error model is
  defined at Earth's surface (global averages over the ellipsoid), while
  this provider also serves heights up to 850 km HAE where the same formula
  would misstate the uncertainty. No accuracy value is therefore emitted at
  any height; `null` means "no citable estimate declared by this model", and
  `0.0` is never used as a sentinel.
- **Compass zones: not declared (`null`).** Evaluated and recorded,
  deliberately not emitted: the technical report (§1.8) and the NCEI
  accuracy page define a Blackout Zone (`H < 2000 nT`) and surrounding
  Caution Zone (`2000 nT ≤ H < 6000 nT`) as surface regions around the
  magnetic poles. Publishing zone ids from altitude-dependent `H` would
  extrapolate those surface definitions beyond their stated scope, so no
  `CompassZoneAssessment` is emitted in this revision.
- **Runtime shape:** coefficients are compiled into PHP constants at
  development time (`tools/compile_coefficients.php`); runtime code never
  opens, reads or fetches a coefficient file, and never reads a clock or
  the network. Requests outside declared coverage fail with the core
  `ValidationException`; no status-like outcome is ever emitted.

## 4. Geographic, effective and HAE scope; explicit non-scope

- **Geographic scope:** global, geodetic latitude `[-90, 90]`, longitude
  `[-180, 180]` (core `Coordinates` bounds; published 240° longitudes are
  normalized to −120° by callers/tests, never wrapped by the provider).
- **Effective scope:** epochs `[2025.0, 2030.0]`; HAE `[-1.0, 850.0]` km;
  long-wavelength core field only (degree/order ≤ 12).
- **Explicit non-scope:** crustal and external (ionospheric/magnetospheric)
  fields; geomagnetic-activity (Kp) conditioning — the model is a static
  coefficient evaluation and, per the technical report Table 17, is not
  advised during G5-class storms at any altitude, which this package
  cannot detect because it reads no clock or external state; AMSL/terrain/
  geoid height conversion; epochs or heights outside §3 coverage;
  declination-accuracy and compass-zone statements (§3); any other model
  (WMMHR2025, IGRF-14 remain reserved placeholders with their own future
  admission records).

## 5. Alternatives and dissent

| Alternative | Disposition |
|---|---|
| Epoch-table interpolation between two coefficient sets (IGRF-style) | Rejected: WMM2025 publishes one main-field set plus linear secular variation; §3 follows the published software semantics. |
| Unbounded or software-statistics altitude range (e.g. the historical "-10 km lower limit, no upper limit" library behaviour) | Rejected as a *declared* interval: not a dated model-specification statement. §3 declares the MIL-PRF-89500B specification interval from the technical report instead. |
| Emit the surface declination error formula at all heights | Rejected: scope mismatch (§3). Recorded as evaluated-not-declared so a future revision can revisit it with an altitude-scoped source. |
| Emit the military-specification 1° declination figure as accuracy | Rejected: Table 17 validity is component- and Kp-dependent, not a per-evaluation declination uncertainty. |
| Emit blackout/caution zone ids from local `H` | Rejected in this revision: surface-defined regions extrapolated to altitude (§3). |
| Provider-local harmonic evaluator instead of the shared kernel | Rejected by ADR v2 architecture (one numerical bug surface); kernel primitives are used unchanged. |
| WMMHR2025 or IGRF-14 as first reference provider | Deferred by ADR queue: both remain reserved empty placeholders, no admission records or releases in this PR. |

No dissenting reviewer statement is recorded in the governing records; the
rejected alternatives above are the documented design alternatives from
ADR v2 and §3, preserved here so the dissent trail is not lost.

## 6. Vectors

All tolerances name the measured quantity and tolerance; disagreements are
recorded, never absorbed by widening a tolerance.

- **Official (NOAA NCEI WMM2025 test values, accessed 2026-12-31):**
  12 rows at epochs 2025.0/2027.5, heights 0/100 km HAE, locations
  (80, 0), (0, 120), (−80, −120 after normalizing published 240°).
  Fixture `tests/Vectors/WMM2025_TEST_VALUES.txt`
  (SHA-256 `ae289c94e2200e4deeae2dfdedf543a8a0e93096512b30d6a754199731f570d0`).
  Assertions: NED components and derived `H`/`F` within **0.051 nT**
  (published 0.1 nT precision, half-unit 0.05 nT plus slack); derived
  inclination/declination within **0.006°** (published 0.01° precision).
  Measured maximum differences for this package (2027-01-02):
  **0.04999 nT** (components/H/F) and **0.00499°** (angles).
- **Independent (pygeomag 1.1.0, MIT; category: independent published
  implementation; accessed 2026-12-31; parameters: bundled `WMM_2025.COF`
  with the same SHA-256 as §2, `GeoMag.calculate(glat, glon, alt, time)`):**
  9 vectors exported to 12 fractional digits (fractional epoch 2026.25,
  poles, near-pole, 500 km, −1.5 km, antimeridian, equator), fixture
  `tests/Vectors/INDEPENDENT_WMM2025_VECTORS.csv` (SHA-256
  `7cca8746aa04c6da98b48f18dfd7764e20b4c032da64f81de5ce7b3c3d5a1c69`).
  Within declared coverage, 8 of 9 rows are compared within **1e-5 nT**
  per component; measured maximum difference **1.10e-6 nT**. The remaining
  row (−1.5 km HAE, south pole) lies **outside** the §3 HAE interval:
  the provider rejects it with `ValidationException` (asserted), and no
  numeric agreement is claimed for it. This exclusion is recorded here as
  an honest coverage fact, not a tolerance widening.
- **Boundary vectors:** inclusive endpoints epoch 2025.0/2030.0 and HAE
  −1.0/850.0 km evaluate successfully; immediately-outside values
  (2024.9, 2030.1, −1.5 km, 851 km) throw `ValidationException`.
- **Conformance:** the kernel development-only conformance suite is run
  against this provider in CI (`tests/conformance_provider.php`, default
  representative battery at 2025.0 including paired heights).

## 7. Named reviewers (ADR v2 §6)

- **Named domain reviewer:** Civil Aviation Authority of Malaysia (CAAM) &
  Airlines — review of units, NED signs, geodetic conversion, height datum,
  epoch semantics and every model-specific accuracy statement (ADR v2 §6).
- **Named al-falaq reviewer:** Azahari Zaman (azaharizaman@gmail.com), Core
  Maintainer.
- **Sign-off basis:** ADR v2 was accepted on 2026-12-28 by the named domain
  reviewer and the al-falaq core reviewer above. This record is prepared
  under that acceptance: it freezes only statements traceable to the dated
  primary sources in §2/§3/§6, declares **no** declination-accuracy or
  compass-zone statement (both assessments are `null` in every evaluation),
  and addresses the six ADR §6 review items in §3 (units, NED signs,
  geodetic conversion, height datum, epoch semantics, accuracy statements).
  No accuracy or compass-zone number or threshold appears in this package
  beyond the evaluated-and-not-declared record in §3. Final admission stays
  conditional on PR 5 and the stable core/kernel tags (§8); a future
  revision that declares accuracy or zone facts must record explicit
  sign-off for those facts in its own revision of this record.

## 8. Migration classification and note

- **Classification:** additive new model package. No core `src/`, schema or
  API-inventory change; `AlFalaq\Magnetic\*` remains `reserved`/`external`
  in the core inventory forever. No existing consumer migrates.
- **Changelog / migration note:** initial admission (conditional, §1).
  Rollback is removal of this package; core and kernel are untouched.
  Publication (tag/Release) is deferred until after PR 5's compatibility
  matrix and the stable core/kernel 1.0.0 tags; PR 4 creates no tag or
  GitHub Release. The separate research-preview declination package is not
  superseded by this record (preview retirement is PR 5 scope).
