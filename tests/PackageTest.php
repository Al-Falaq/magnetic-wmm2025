<?php

declare(strict_types=1);

namespace AlFalaq\Magnetic\Wmm2025\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Composer package boundary: stable constraints only, no path repositories
 * in the committed manifest, and only the two admitted runtime packages.
 */
final class PackageTest extends TestCase
{
    public function testRuntimeRequirementsAreStableConstraintsOnly(): void
    {
        $composer = $this->composerManifest();

        self::assertSame([
            'php' => '>=8.2',
            'al-falaq/al-falaq' => '^1.0.0',
            'al-falaq/geomagnetic-kernel' => '^1.0.0',
        ], $composer['require'] ?? null);
        self::assertArrayNotHasKey('repositories', $composer);

        $requireDev = $composer['require-dev'] ?? null;
        self::assertIsArray($requireDev);
        self::assertSame('^11.0', $requireDev['phpunit/phpunit'] ?? null);
        self::assertSame('^2.0', $requireDev['phpstan/phpstan'] ?? null);
        self::assertSame('^2.0', $requireDev['phpstan/phpstan-strict-rules'] ?? null);
        self::assertSame('^3.0', $requireDev['friendsofphp/php-cs-fixer'] ?? null);
    }

    public function testPackageExposesProviderAutoloading(): void
    {
        $composer = $this->composerManifest();

        $autoload = $composer['autoload'] ?? null;
        self::assertIsArray($autoload);
        self::assertSame(
            ['AlFalaq\\Magnetic\\Wmm2025\\' => 'src/Wmm2025/'],
            $autoload['psr-4'] ?? null,
        );

        $autoloadDev = $composer['autoload-dev'] ?? null;
        self::assertIsArray($autoloadDev);
        self::assertSame(
            ['AlFalaq\\Magnetic\\Wmm2025\\Tests\\' => 'tests/'],
            $autoloadDev['psr-4'] ?? null,
        );
    }

    public function testLockedRuntimePackagesAreExactlyCoreAndKernel(): void
    {
        $root = dirname(__DIR__);
        $lockPaths = [];
        foreach ([$root . '/composer.local.lock', $root . '/composer.lock'] as $candidate) {
            if (is_file($candidate)) {
                $lockPaths[] = $candidate;
            }
        }

        self::assertNotSame(
            [],
            $lockPaths,
            'No Composer lock file found; run the documented bootstrap before testing.',
        );

        // Every present lock must satisfy the guard, so a stale local lock
        // cannot mask a drifted default installation (or vice versa).
        foreach ($lockPaths as $lockPath) {
            $lock = json_decode((string) file_get_contents($lockPath), true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($lock);

            $packages = $lock['packages'] ?? null;
            self::assertIsArray($packages);

            $names = [];
            foreach ($packages as $package) {
                self::assertIsArray($package);
                $name = $package['name'] ?? null;
                self::assertIsString($name);
                $names[] = $name;
            }
            sort($names);

            self::assertSame(
                ['al-falaq/al-falaq', 'al-falaq/geomagnetic-kernel'],
                $names,
                'Runtime packages in ' . basename($lockPath) . ' must be exactly core and kernel.',
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function composerManifest(): array
    {
        $raw = file_get_contents(dirname(__DIR__) . '/composer.json');
        self::assertIsString($raw);
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        $manifest = [];
        foreach ($decoded as $key => $value) {
            self::assertIsString($key);
            $manifest[$key] = $value;
        }

        return $manifest;
    }
}
