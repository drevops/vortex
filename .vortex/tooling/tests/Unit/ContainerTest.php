<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\Container;
use DrevOps\VortexTooling\Variables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests entering the container from the host.
 */
#[CoversClass(Container::class)]
#[CoversClass(Variables::class)]
#[Group('cli')]
class ContainerTest extends UnitTestCase {

  protected function setUp(): void {
    parent::setUp();

    mkdir(self::$tmp . '/bin');
    self::envSet('PATH', self::$tmp . '/bin');
  }

  #[DataProvider('dataProviderHasDocker')]
  public function testHasDocker(bool $is_installed, array $shell, bool $expected): void {
    if ($is_installed) {
      $this->installDocker();
    }

    $container = new Container(new Variables($shell, [], []));

    $this->assertSame($expected, $container->hasDocker());
    $this->assertSame($expected, $container->wrap(['drush', 'status']) !== ['drush', 'status']);
  }

  public static function dataProviderHasDocker(): array {
    return [
      'host' => [TRUE, [], TRUE],
      'CI' => [TRUE, ['CI' => 'true'], TRUE],
      'container' => [FALSE, [], FALSE],
      'container in CI' => [FALSE, ['CI' => 'true'], FALSE],
      'Lagoon' => [FALSE, ['LAGOON_ENVIRONMENT_TYPE' => 'development'], FALSE],
      'Acquia' => [FALSE, ['AH_SITE_ENVIRONMENT' => 'prod'], FALSE],
      'hosting with a Docker client' => [TRUE, ['LAGOON_ENVIRONMENT_TYPE' => 'production'], FALSE],
    ];
  }

  #[DataProvider('dataProviderPassedVariables')]
  public function testPassedVariables(array $shell, array $env_local, array $env, array $expected): void {
    $this->installDocker();

    $command = (new Container(new Variables($shell, $env_local, $env)))->wrap(['drush', 'sql:query', 'SELECT 1']);

    $options = [];

    foreach ($expected as $name) {
      array_push($options, '-e', $name);
    }

    $this->assertSame(['docker', 'compose', 'exec', '-T', ...$options, 'cli', 'drush', 'sql:query', 'SELECT 1'], $command);
  }

  public static function dataProviderPassedVariables(): array {
    return [
      'none' => [[], [], [], []],
      'files' => [[], ['TZ' => 'UTC'], ['MY_SETTING' => '1'], ['MY_SETTING', 'TZ']],
      'a name in every source is passed once' => [['TZ' => 'a'], ['TZ' => 'b'], ['TZ' => 'c'], ['TZ']],
      'empty value' => [[], [], ['MY_SETTING' => ''], ['MY_SETTING']],
      'shell' => [['DRUPAL_THEME' => 'a', 'VORTEX_DB_DIR' => 'b', 'ENVIRONMENT_TYPE' => 'c', 'LOCALDEV_URL' => 'd'], [], [], ['DRUPAL_THEME', 'ENVIRONMENT_TYPE', 'LOCALDEV_URL', 'VORTEX_DB_DIR']],
      'shell of the host only' => [['HOME' => '/home', 'USER' => 'me', 'GITHUB_TOKEN' => 'secret', 'MY_DRUPAL_THEME' => 'a', 'LOCALDEV_URL_2' => 'b'], [], [], []],
      'values of the container' => [['PATH' => '/bin'], ['DATABASE_HOST' => 'localhost', 'DATABASE2_PORT' => '1'], ['PATH' => '/bin', 'HOME' => '/home', 'TMPDIR' => '/var'], []],
      'invalid names' => [[], ['A B' => '1', '' => '2', '7' => '3', "VORTEX_A\n" => '4'], [], []],
    ];
  }

  public function testMoreVariables(): void {
    $this->installDocker();
    $container = (new Container(new Variables([], [], [])))->withDatabaseHost('spare', ['DATABASE2_NAME'], 'DATABASE2_HOST');

    $this->assertSame(['docker', 'compose', 'exec', '-T', '-e', 'DATABASE2_NAME', '-e', 'SANITIZER_DB_PASSWORD', '-e', 'DATABASE2_HOST=spare', 'cli', 'sanitizer'], $container->wrap(['sanitizer'], ['SANITIZER_DB_PASSWORD']));
  }

  /**
   * Installs a Docker client that does nothing.
   */
  protected function installDocker(): void {
    file_put_contents(self::$tmp . '/bin/docker', "#!/bin/sh\n");
    chmod(self::$tmp . '/bin/docker', 0755);
  }

}
