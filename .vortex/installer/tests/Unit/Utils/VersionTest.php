<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Unit\Utils;

use DrevOps\VortexInstaller\Utils\File;
use DrevOps\VortexInstaller\Tests\Unit\UnitTestCase;
use DrevOps\VortexInstaller\Utils\Version;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Version::class)]
class VersionTest extends UnitTestCase {

  #[DataProvider('dataProviderMajor')]
  public function testMajor(?string $version, ?int $expected): void {
    $this->assertSame($expected, Version::major($version));
  }

  /**
   * @return \Iterator<string, array{(string | null), (int | null)}>
   *   Test data.
   */
  public static function dataProviderMajor(): \Iterator {
    yield 'null' => [NULL, NULL];
    yield 'empty' => ['', NULL];
    yield 'develop' => ['develop', NULL];
    yield 'unstamped token' => ['@vortex-installer-version@', NULL];
    yield 'semver 1.x' => ['1.40.0', 1];
    yield 'semver with v prefix' => ['v1.2.3', 1];
    yield 'semver 2.x' => ['2.0.0', 2];
    yield 'dev branch' => ['2.x-dev', 2];
    yield 'semver+calver' => ['1.0.0+2025.11.0', 1];
    yield 'legacy calver' => ['25.10.0', 25];
    yield 'leading whitespace' => ['  1.0.0', 1];
  }

  #[DataProvider('dataProviderMinor')]
  public function testMinor(?string $version, ?string $expected): void {
    $this->assertSame($expected, Version::minor($version));
  }

  public static function dataProviderMinor(): \Iterator {
    yield 'null' => [NULL, NULL];
    yield 'empty' => ['', NULL];
    yield 'semver' => ['1.42.0', '1.42'];
    yield 'semver patch' => ['1.42.13', '1.42'];
    yield 'v prefix' => ['v1.42.0', '1.42'];
    yield 'pre-release' => ['1.43.0-rc1', '1.43'];
    yield 'other major' => ['2.0.0', '2.0'];
    yield 'first calver' => ['24.8.0', '1.23'];
    yield 'last calver' => ['25.10.0', '1.33'];
    yield 'calver patch' => ['25.1.4', '1.27'];
    yield 'calver never released' => ['25.12.0', NULL];
    yield 'branch' => ['develop', NULL];
    yield 'major branch' => ['1.x', NULL];
    yield 'commit SHA' => ['367929b04e8d1c6f0a9b3d5e7f1a2c4b6d8e0f12', NULL];
    yield 'numeric short SHA' => ['3679290', NULL];
  }

  #[DataProvider('dataProviderIsNewFeature')]
  public function testIsNewFeature(string $added_after, ?string $project, bool $expected): void {
    $this->assertSame($expected, Version::isNewFeature($added_after, $project));
  }

  public static function dataProviderIsNewFeature(): \Iterator {
    yield 'same version' => ['1.42.0', '1.42.0', TRUE];
    yield 'older project' => ['1.42.0', '1.40.2', TRUE];
    yield 'newer project' => ['1.42.0', '1.43.0', FALSE];
    yield 'patch of the project is ignored' => ['1.42.0', '1.42.3', TRUE];
    yield 'patch of the feature is ignored' => ['1.40.2', '1.40.0', TRUE];
    yield 'numbers are not compared as text' => ['1.42.0', '1.9.0', TRUE];
    yield 'numbers are not compared as text, newer project' => ['1.9.0', '1.42.0', FALSE];
    yield 'next major' => ['1.42.0', '2.0.0', FALSE];
    yield 'calver project, feature is new' => ['1.33.0', '25.10.0', TRUE];
    yield 'calver project, feature is not new' => ['1.32.1', '25.10.0', FALSE];
    yield 'unknown project version' => ['1.42.0', NULL, FALSE];
    yield 'project on a branch' => ['1.42.0', 'develop', FALSE];
    yield 'invalid feature version' => ['main', '1.42.0', FALSE];
  }

  #[DataProvider('dataProviderReleasePrefix')]
  public function testReleasePrefix(?string $version, ?string $expected): void {
    $this->assertSame($expected, Version::releasePrefix($version));
  }

  /**
   * @return \Iterator<string, array{(string | null), (string | null)}>
   *   Test data.
   */
  public static function dataProviderReleasePrefix(): \Iterator {
    yield 'null' => [NULL, NULL];
    yield 'develop' => ['develop', NULL];
    yield 'major 1' => ['1.40.0', '1.'];
    yield 'major 2 dev' => ['2.x-dev', '2.'];
    yield 'legacy calver' => ['25.10.0', '25.'];
  }

  #[DataProvider('dataProviderMajorFromConstraint')]
  public function testMajorFromConstraint(?string $constraint, ?int $expected): void {
    $this->assertSame($expected, Version::majorFromConstraint($constraint));
  }

  /**
   * @return \Iterator<string, array{(string | null), (int | null)}>
   *   Test data.
   */
  public static function dataProviderMajorFromConstraint(): \Iterator {
    yield 'null' => [NULL, NULL];
    yield 'empty' => ['', NULL];
    yield 'no digits' => ['dev-main', NULL];
    yield 'caret 1' => ['^1.1.0', 1];
    yield 'caret 2' => ['^2.0.0', 2];
    yield 'tilde 2' => ['~2.0', 2];
    yield 'dev branch' => ['2.x-dev', 2];
    yield 'range' => ['>=1.2 <3.0', 1];
  }

  #[DataProvider('dataProviderDetectProjectMajor')]
  public function testDetectProjectMajor(?string $composer_json, ?int $expected): void {
    $dir = self::$tmp . '/project_' . uniqid();
    File::mkdir($dir);

    if ($composer_json !== NULL) {
      File::dump($dir . '/composer.json', $composer_json);
    }

    $this->assertSame($expected, Version::detectProjectMajor($dir));
  }

  /**
   * @return \Iterator<string, array{(string | null), (int | null)}>
   *   Test data.
   */
  public static function dataProviderDetectProjectMajor(): \Iterator {
    yield 'no composer.json' => [NULL, NULL];
    yield 'invalid json' => ['not json', NULL];
    yield 'empty object' => ['{}', NULL];
    yield 'no require' => ['{"name": "test/test"}', NULL];
    yield 'no tooling' => ['{"require": {"php": ">=8.3"}}', NULL];
    yield 'tooling v1' => ['{"require": {"drevops/vortex-tooling": "^1.1.0"}}', 1];
    yield 'tooling v2' => ['{"require": {"drevops/vortex-tooling": "^2.0.0"}}', 2];
    yield 'tooling non-string' => ['{"require": {"drevops/vortex-tooling": 1}}', NULL];
  }

}
