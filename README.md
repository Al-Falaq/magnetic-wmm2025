# al-falaq/magnetic-wmm2025

Reference [World Magnetic Model 2025](https://www.ncei.noaa.gov/products/world-magnetic-model)
provider for [al-falaq](https://github.com/Al-Falaq/al-falaq): evaluates the
local geomagnetic field (north/east/down in nanoteslas) through the core
`GeomagneticModel` port, using the pinned official coefficient set and the
shared [`al-falaq/geomagnetic-kernel`](https://github.com/Al-Falaq/geomagnetic-kernel)
numerical primitives.

Version `1.0.0` is published against the tagged core and kernel `1.0.0`
releases (the compatibility matrix from magnetism PR 5 and both stable tags
preceded it). See the
[admission record](https://github.com/Al-Falaq/magnetic-wmm2025/blob/main/docs/governance/wmm2025-admission-record.md)
for the frozen interpretation, coverage and provenance.

## Usage

```php
<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticEpoch;
use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticHeight;
use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticRequest;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Magnetic\Wmm2025\Wmm2025Model;

$model = new Wmm2025Model();

$evaluation = $model->evaluate(new GeomagneticRequest(
    Coordinates::fromDegrees(3.139, 101.6869),      // Kuala Lumpur, WGS84 degrees
    GeomagneticEpoch::fromDecimalYear(2025.0),      // explicit decimal-year epoch
    GeomagneticHeight::fromKilometres(0.0),         // explicit km above the WGS84 ellipsoid (HAE)
));

$declination = $evaluation->declinationDegreesEast();
```

## Declared coverage

| Input | Supported range (inclusive) |
|---|---|
| Epoch (decimal year) | 2025.0 – 2030.0 |
| Height above WGS84 ellipsoid | −1.0 – 850.0 km HAE |
| Latitude / longitude | −90–90° / −180–180° (core bounds) |

Requests outside the epoch or height range throw
`AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException`. No implicit
epoch or height is ever supplied, and the provider reads no clock, file or
network at runtime: coefficients are compiled into PHP constants from the
pinned `data/WMM.COF` (SHA-256 recorded in `data/source-manifest.json`).

This revision declares **no** declination-accuracy estimate and **no**
compass-zone assessment: both optional fields on every evaluation are
`null`, meaning "not declared by this model" — never a `0.0` sentinel. The
admission record §3 documents the published surface error model and
blackout/caution definitions that were evaluated and deliberately not
emitted.

## Development

```bash
composer install
vendor/bin/phpunit --no-coverage
php tools/verify_coefficients.php --manifest data/source-manifest.json
```

Until `al-falaq/geomagnetic-kernel` is listed on Packagist, a plain
`composer install` cannot resolve it; use this temporary VCS bootstrap
instead (never commit the local manifest or its lock):

```bash
cp composer.json composer.local.json
COMPOSER=composer.local.json composer config --json repositories.kernel \
  '{"type":"vcs","url":"https://github.com/Al-Falaq/geomagnetic-kernel"}'
COMPOSER=composer.local.json composer install --no-interaction --no-progress
```

Delete the local override once the kernel is on Packagist.

CI additionally checks out the tagged core/kernel `1.0.0` releases and wires
them through CI-only path repositories (never committed) so the conformance
suite runs against those exact tags; the committed `composer.json` declares
the normal `^1.0.0` constraints with no repositories entry.
`tools/compile_coefficients.php` regenerates
`src/Wmm2025/Coefficients.php` from the pinned source; never edit the
generated table by hand.

## Licence and notice

This package's code is MIT-licensed. The pinned WMM2025 coefficient file is
U.S. Government public-domain material: "The WMM source code is in the
public domain and not licensed or under copyright. The information and
software may be used freely by the public. As required by 17 U.S.C. 403,
third parties producing copyrighted works consisting predominantly of the
material produced by U.S. government agencies must provide notice with such
work(s) identifying the U.S. Government material incorporated and stating
that such material is not subject to copyright protection."

`AlFalaq\Magnetic\*` remains `reserved`/`external` in the core package: core
ships no bundled geomagnetic model, and installing this package is always an
explicit caller choice.
