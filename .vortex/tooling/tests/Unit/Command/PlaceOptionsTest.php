<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Places;
use DrevOps\VortexTooling\Settings;
use DrevOps\VortexTooling\Tests\Fixtures\Command\PlacesCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests choosing places with '--from' and '--to'.
 */
#[CoversClass(Places::class)]
#[CoversClass(Settings::class)]
#[Group('cli')]
class PlaceOptionsTest extends CommandTestCase {

  const ENV = <<<'ENV'
VORTEX_DB_PULL_FROM=depot2
VORTEX_DB_DEPOT=s3
VORTEX_DB_DEPOT_S3_BUCKET=mysite
VORTEX_DB_DEPOT_S3_REGION=ap-southeast-2
VORTEX_DB_DEPOT2=ftp
VORTEX_DB_DEPOT2_FTP_HOST=ftp.example.com

ENV;

  #[DataProvider('dataProviderOptions')]
  public function testOptions(string $env, array $options, string $expected_from, string $expected_to): void {
    file_put_contents('.env', self::ENV . $env);

    $tester = $this->runCommand(['command' => 'places'] + $options, new PlacesCommand('places'));

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('from: ' . $expected_from . PHP_EOL, $tester->getDisplay());
    $this->assertStringContainsString('to: ' . $expected_to . PHP_EOL, $tester->getDisplay());
  }

  public static function dataProviderOptions(): array {
    return [
      'neither' => ['', [], 'place depot2', 'depot depot2'],
      'from a depot' => ['', ['--from' => 'depot'], 'place depot', 'depot depot2'],
      'from a role' => ['', ['--from' => 'prod'], 'environment prod', 'depot depot2'],
      'from a pull request' => ['', ['--from' => 'pr-123'], 'environment pr-123', 'depot depot2'],
      'to the variable' => ['VORTEX_DB_PUSH_TO=depot2', [], 'place depot2', 'depot2'],
      'to the variable with a list' => ['VORTEX_DB_PUSH_TO=depot2,depot', [], 'place depot2', 'depot2 depot'],
      'to no depot' => ['VORTEX_DB_PUSH_TO=', [], 'place depot2', ''],
      'to 1 depot' => ['VORTEX_DB_PUSH_TO=depot2', ['--to' => ['depot']], 'place depot2', 'depot'],
      'to repeated' => ['', ['--to' => ['depot2', 'depot']], 'place depot2', 'depot2 depot'],
      'to a list' => ['', ['--to' => ['depot2,depot']], 'place depot2', 'depot2 depot'],
      'to the same depot twice' => ['', ['--to' => ['depot', 'depot']], 'place depot2', 'depot'],
    ];
  }

  #[DataProvider('dataProviderRefused')]
  public function testRefused(string $env, array $options, string $expected): void {
    file_put_contents('.env', self::ENV . $env);

    $tester = $this->runCommand(['command' => 'places'] + $options, new PlacesCommand('places'));

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringNotContainsString('from:', $tester->getDisplay(), 'No step runs.');
    $this->assertStringContainsString($expected, (string) preg_replace('/\s+/', ' ', $tester->getErrorOutput()));
  }

  public static function dataProviderRefused(): array {
    return [
      'from a place that is not configured' => ['', ['--from' => 'origin'], '"origin" is not configured: VORTEX_DB_ORIGIN is not set.'],
      'from a provider' => ['', ['--from' => 's3'], '"s3" is a provider, not a place.'],
      'to a place that is not configured' => ['', ['--to' => ['depot', 'depot3']], '"depot3" is not configured: VORTEX_DB_DEPOT3 is not set.'],
      'to a provider' => ['', ['--to' => ['s3']], '"s3" is a provider, not a place.'],
      'to an environment' => ['', ['--to' => ['prod']], '"prod" is not a depot.'],
      'broken rule' => ['VORTEX_DB_STORAGE=image', [], '[FAIL] VORTEX_DB_STORAGE is "image"'],
    ];
  }

}
