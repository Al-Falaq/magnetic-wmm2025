# Numerical fixtures

These files are **test-only evidence** for `Wmm2025ModelTest` and
`IndependentCrossCheckTest`. Nothing under `src/` reads them; the runtime
provider uses only the compiled table in `src/Wmm2025/Coefficients.php`,
which is generated from the pinned `data/WMM.COF` by
`tools/compile_coefficients.php` and checked by
`tools/verify_coefficients.php`.

| Fixture file | SHA-256 |
|---|---|
| `WMM2025_TEST_VALUES.txt` | `ae289c94e2200e4deeae2dfdedf543a8a0e93096512b30d6a754199731f570d0` |
| `INDEPENDENT_WMM2025_VECTORS.csv` | `7cca8746aa04c6da98b48f18dfd7764e20b4c032da64f81de5ce7b3c3d5a1c69` |

## Official WMM2025 vectors

`WMM2025_TEST_VALUES.txt` is the NOAA NCEI WMM2025 test-values table
(<https://www.ncei.noaa.gov/sites/default/files/2025-02/WMM2025_TEST_VALUES.txt>,
accessed 2026-12-31): 12 rows covering epochs 2025.0 and 2027.5, heights
0 km and 100 km HAE, and three geodetic locations (80°N 0°E, 0°N 120°E,
80°S 240°E). Published precision is 0.1 nT for `X`/`Y`/`Z`/`H`/`F` and
0.01° for angles. The tests use columns `X`/`Y`/`Z` as north/east/down and
normalize the published 240° longitude to −120° because the core request
contract uses `[-180, 180]`. Full provenance (publisher, access date,
measured kernel agreement and licence notice) is recorded in the
geomagnetic-kernel fixture README at
<https://github.com/Al-Falaq/geomagnetic-kernel/blob/faf469682c4fbbbfde43e2eed586589ab250d0ef/tests/Vectors/README.md>.

## Independent implementation vectors

`INDEPENDENT_WMM2025_VECTORS.csv` was generated with **pygeomag 1.1.0**
(MIT) using its bundled `WMM_2025.COF` (same SHA-256 as the pinned source),
accessed 2026-12-31, via `GeoMag(...).calculate(glat, glon, alt, time)`.
It covers a fractional epoch (2026.25), exact poles, near-pole (89.999°),
high altitude (500 km), negative height (−1.5 km), the antimeridian and
the equator, exported to 12 fractional digits. One row (−1.5 km HAE) lies
outside this package's declared HAE interval and is asserted to be
rejected rather than compared; see the admission record. Full provenance
is in the geomagnetic-kernel fixture README linked above.
