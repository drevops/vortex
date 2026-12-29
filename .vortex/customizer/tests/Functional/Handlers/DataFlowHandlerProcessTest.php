<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Functional\Handlers;

use DrevOps\VortexCustomizer\Prompts\DataSettingsTrait;
use DrevOps\VortexCustomizer\Prompts\Handlers\AiCodeInstructions;
use DrevOps\VortexCustomizer\Prompts\Handlers\CiProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\DataFlow;
use DrevOps\VortexCustomizer\Prompts\Handlers\HostingProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\Pipeline;
use DrevOps\VortexCustomizer\Utils\Env;
use DrevOps\VortexCustomizer\Utils\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;

#[CoversClass(DataFlow::class)]
#[CoversClass(Pipeline::class)]
#[CoversTrait(DataSettingsTrait::class)]
class DataFlowHandlerProcessTest extends AbstractHandlerProcessTestCase {

  const COMBINED = '/.github/workflows/build-test-deploy.combined.yml';

  const SPLIT = '/.github/workflows/build-test-deploy.split.yml';

  public static function dataProviderHandlerProcess(): \Iterator {
    $s3 = [
      'VORTEX_DB_STORAGE' => 'dump',
      'VORTEX_DB_DEPOT' => 's3',
      'VORTEX_DB_DEPOT_S3_BUCKET' => 'star-wars-database',
      'VORTEX_DB_DEPOT_S3_REGION' => 'ap-southeast-2',
      'VORTEX_DB_PULL_FROM' => 'depot',
      'VORTEX_FILES_DEPOT' => 's3',
      'VORTEX_FILES_DEPOT_S3_BUCKET' => 'star-wars-files',
      'VORTEX_FILES_DEPOT_S3_REGION' => 'ap-southeast-2',
      'VORTEX_FILES_PULL_FROM' => 'depot',
    ];
    $pull = ['VORTEX_DB_STORAGE' => 'dump', 'VORTEX_DB_PULL_FROM' => 'prod', 'VORTEX_FILES_PULL_FROM' => 'prod'];

    $flows = [
      DataFlow::RAW_PULL => [
        $pull + ['VORTEX_DB_PULL_SANITIZE' => '0', 'VORTEX_FILES_PULL_SANITIZE' => '0'],
        ['VORTEX_DB_ORIGIN', 'VORTEX_FILES_ORIGIN', 'VORTEX_DB_DEPOT', 'VORTEX_FILES_DEPOT', 'VORTEX_DB_IMAGE'],
        [],
      ],
      DataFlow::SANITIZED_PULL => [
        $pull,
        ['VORTEX_DB_ORIGIN', 'VORTEX_FILES_ORIGIN', 'VORTEX_DB_DEPOT', 'VORTEX_FILES_DEPOT', 'VORTEX_DB_IMAGE', '_SANITIZE'],
        ['export db dump --sanitized --yes', 'export files --sanitized --yes'],
      ],
      DataFlow::SANITIZED_PUSH => [
        $s3,
        ['VORTEX_DB_ORIGIN', 'VORTEX_FILES_ORIGIN', 'VORTEX_DB_DEPOT2', 'VORTEX_DB_IMAGE', '_SANITIZE', '_FTP_'],
        ['export db dump --sanitized --yes', 'push db --yes', 'push files --sanitized --yes'],
      ],
      DataFlow::SANITIZED_PUSH_IMAGE => [
        [
          'VORTEX_DB_STORAGE' => 'image',
          'VORTEX_DB_IMAGE' => 'ghcr.io/star_wars_org/star_wars-database:latest',
          'VORTEX_DB_DEPOT2' => 'registry',
          'VORTEX_DB_DEPOT2_REGISTRY_HOST' => 'ghcr.io',
          'VORTEX_DB_DEPOT2_REGISTRY_REPOSITORY' => 'star_wars_org/star_wars-database',
          'VORTEX_DB_PULL_FROM' => 'depot2',
        ] + $s3,
        ['VORTEX_DB_ORIGIN', 'VORTEX_FILES_ORIGIN', '_SANITIZE', '_FTP_'],
        ['export db dump --sanitized --yes', 'push db --yes', 'push files --sanitized --yes'],
      ],
    ];

    foreach ([HostingProvider::LAGOON, HostingProvider::ACQUIA] as $hosting) {
      foreach ($flows as $flow => [$settings, $absent, $nightly]) {
        yield 'data_flow_' . $flow . '_' . $hosting => [
          static::cw(function (AbstractHandlerProcessTestCase $test) use ($hosting, $flow): void {
            $test->prompts[HostingProvider::id()] = $hosting;
            $test->prompts[DataFlow::id()] = $flow;
            $test->prompts[AiCodeInstructions::id()] = TRUE;
          }),
          static::cw(function (AbstractHandlerProcessTestCase $test) use ($hosting, $flow, $settings, $absent, $nightly): void {
            static::assertSettings($test, $settings, $absent);
            static::assertVariableNames($test);
            static::assertPipeline($test, $flow === DataFlow::SANITIZED_PUSH_IMAGE);

            if ($hosting === HostingProvider::LAGOON) {
              static::assertNightly($test, $nightly);
            }
          }),
        ];
      }
    }

    yield 'data_flow_image_circleci' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        $test->prompts[DataFlow::id()] = DataFlow::SANITIZED_PUSH_IMAGE;
        $test->prompts[CiProvider::id()] = CiProvider::CIRCLECI;
        $test->prompts[AiCodeInstructions::id()] = TRUE;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        static::assertSettings($test, [
          'VORTEX_DB_IMAGE' => 'star_wars_org/star_wars-database:latest',
          'VORTEX_DB_DEPOT2_REGISTRY_HOST' => 'docker.io',
          'VORTEX_DB_DEPOT2_REGISTRY_REPOSITORY' => 'star_wars_org/star_wars-database',
        ], []);
        static::assertVariableNames($test);
        $test->assertFileContainsString(static::$sut . '/.circleci/config.yml', 'VORTEX_CI_IMAGE_REPOSITORY');
        $test->assertFileDoesNotExist(static::$sut . '/.circleci/config.split.yml');
        $test->assertFileContainsString(static::$sut . '/tests/phpunit/CircleCiSplitConfigTest.php', "'/../../.circleci/config.yml'");
        $test->assertFileExists(static::$sut . '/tests/phpunit/CircleCiConfigTest.php');
      }),
    ];

    yield 'data_flow_raw_pull_origin' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        $test->prompts[DataFlow::id()] = DataFlow::RAW_PULL;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        static::assertSettings($test, [
          'VORTEX_DB_ORIGIN' => 'url',
          'VORTEX_DB_PULL_FROM' => 'origin',
          'VORTEX_DB_PULL_SANITIZE' => '0',
          'VORTEX_FILES_ORIGIN' => 'url',
          'VORTEX_FILES_PULL_FROM' => 'origin',
        ], ['VORTEX_DB_DEPOT', 'VORTEX_FILES_DEPOT', 'VORTEX_DB_IMAGE']);
        static::assertVariableNames($test);
      }),
    ];

    yield 'data_flow_existing_origin' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        $test->makeExistingProject("VORTEX_HOSTING=lagoon\nVORTEX_DB_ORIGIN=lagoon\nVORTEX_DB_ORIGIN_LAGOON_PROJECT=old_site\nVORTEX_DB_PULL_FROM=origin\nVORTEX_FILES_PULL_FROM=stage\n");
        $test->prompts[HostingProvider::id()] = HostingProvider::LAGOON;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        static::assertSettings($test, [
          'VORTEX_DB_ORIGIN' => 'lagoon',
          'VORTEX_DB_ORIGIN_LAGOON_PROJECT' => 'old_site',
          'VORTEX_DB_PULL_FROM' => 'origin',
          'VORTEX_FILES_PULL_FROM' => 'stage',
        ], ['VORTEX_DB_DEPOT', 'VORTEX_DB_ORIGIN_URL_ADDRESS', '_SANITIZE']);
        // Production makes no copies when nobody pulls them from there.
        static::assertNightly($test, []);
      }),
    ];

    yield 'data_flow_existing_origin_prod_files' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        $test->makeExistingProject("VORTEX_HOSTING=lagoon\nVORTEX_DB_ORIGIN=lagoon\nVORTEX_DB_PULL_FROM=origin\nVORTEX_FILES_PULL_FROM=prod\n");
        $test->prompts[HostingProvider::id()] = HostingProvider::LAGOON;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        static::assertSettings($test, ['VORTEX_DB_PULL_FROM' => 'origin', 'VORTEX_FILES_PULL_FROM' => 'prod'], ['VORTEX_FILES_DEPOT']);
        static::assertNightly($test, ['export db dump --sanitized --yes', 'export files --sanitized --yes']);
      }),
    ];

    yield 'data_flow_existing_depot' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        $test->makeExistingProject("VORTEX_HOSTING=lagoon\nVORTEX_DB_DEPOT=ftp\nVORTEX_DB_DEPOT_FTP_HOST=ftp.example.com\nVORTEX_DB_PULL_FROM=depot\nVORTEX_FILES_DEPOT=s3\nVORTEX_FILES_DEPOT_S3_BUCKET=own-files\nVORTEX_FILES_PULL_FROM=depot\n");
        $test->prompts[HostingProvider::id()] = HostingProvider::LAGOON;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        static::assertSettings($test, [
          'VORTEX_DB_DEPOT' => 'ftp',
          'VORTEX_DB_DEPOT_FTP_HOST' => 'ftp.example.com',
          'VORTEX_DB_PULL_FROM' => 'depot',
          'VORTEX_FILES_DEPOT' => 's3',
          'VORTEX_FILES_DEPOT_S3_BUCKET' => 'own-files',
        ], ['VORTEX_DB_DEPOT_S3', 'VORTEX_FILES_DEPOT_FTP']);
      }),
    ];
  }

  /**
   * Assert the values of settings, and that names are not in the file.
   */
  protected static function assertSettings(AbstractHandlerProcessTestCase $test, array $expected, array $absent): void {
    $settings = Env::parseDotenv(static::$sut . '/.env');

    $test->assertEquals($expected, array_intersect_key($settings, $expected));

    foreach ($absent as $name) {
      $test->assertFileNotContainsString(static::$sut . '/.env', $name);
    }
  }

  /**
   * Assert that every variable name follows the naming rules.
   */
  protected static function assertVariableNames(AbstractHandlerProcessTestCase $test): void {
    $paths = array_filter(['.env', '.env.local.example', '.lagoon.yml', 'hooks', '.github', '.circleci', 'docker-compose.yml'], static fn(string $path): bool => file_exists(static::$sut . '/' . $path));
    $paths = array_map(static fn(string $path): string => escapeshellarg(static::$sut . '/' . $path), $paths);

    exec(sprintf('%s %s %s 2>&1', escapeshellarg(PHP_BINARY), escapeshellarg(static::$root . '/.vortex/spec/check-variables.php'), implode(' ', $paths)), $output, $code);

    $test->assertSame(0, $code, implode(PHP_EOL, $output));
  }

  /**
   * Assert that the project has 1 pipeline, and that the badge is its own.
   */
  protected static function assertPipeline(AbstractHandlerProcessTestCase $test, bool $is_split): void {
    [$kept, $removed] = $is_split ? [self::SPLIT, self::COMBINED] : [self::COMBINED, self::SPLIT];

    $test->assertFileExists(static::$sut . $kept);
    $test->assertFileDoesNotExist(static::$sut . $removed);
    $test->assertFileNotContainsString(static::$sut . $kept, '(split)');
    $test->assertFileContainsString(static::$sut . '/README.md', basename($kept) . '/badge.svg');
    $test->assertFileNotContainsString(static::$sut . '/README.md', basename($removed));
  }

  /**
   * Assert the commands of Production's nightly.
   */
  protected static function assertNightly(AbstractHandlerProcessTestCase $test, array $commands): void {
    preg_match('/- name: export sanitized copies\n.*?service:/s', File::read(static::$sut . '/.lagoon.yml'), $matches);
    preg_match_all('/vortex (.+)$/m', $matches[0] ?? '', $found);

    $test->assertSame($commands, $found[1]);
  }

}
