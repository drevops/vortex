<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Command\ShowInfoCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for the 'show info' command.
 */
#[CoversClass(ShowInfoCommand::class)]
#[Group('cli')]
class ShowInfoCommandTest extends CommandTestCase {

  const LOGIN = 'drush -y user:login';

  protected function setUp(): void {
    parent::setUp();

    self::envSetMultiple([
      'VORTEX_PROJECT' => 'test_project',
      'COMPOSE_PROJECT_NAME' => 'test_compose',
      'LOCALDEV_URL' => 'test-project.docker.amazee.io',
      'WEBROOT' => 'web',
      'DATABASE_HOST' => 'database',
      'DATABASE_USERNAME' => 'drupal',
      'DATABASE_PASSWORD' => 'drupal',
      'DATABASE_PORT' => '3306',
      'VORTEX_HOST_DB_PORT' => '33060',
      'VORTEX_SHOW_LOGIN' => '',
    ]);
  }

  #[DataProvider('dataProviderInfo')]
  public function testInfo(array $env, bool $has_xdebug, array $responses, array $expected): void {
    self::envSetMultiple($env);
    // The stubs themselves need the PHP of this machine, not this one.
    unlink('bin/php');
    $this->createPrograms(['php', 'vendor/bin/drush'], $responses + ['php -v' => ["PHP 8.3.10 (cli)\n" . ($has_xdebug ? "    with Xdebug v3.3.2\n" : '')]]);

    $tester = $this->runCommand(['command' => 'show info']);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsOrNot($tester->getDisplay() . $tester->getErrorOutput(), $expected);
  }

  public static function dataProviderInfo(): array {
    $url = 'http://example.com/user/reset/1/abc123/login';

    return [
      'basic' => [
        [],
        FALSE,
        [],
        [
          '* Project name                : test_project',
          '* Docker Compose project name : test_compose',
          '* Site local URL              : http://test-project.docker.amazee.io',
          '* Path to web root            : ',
          '* /web',
          '* DB host                     : database',
          '* DB username                 : drupal',
          '* DB password                 : drupal',
          '* DB port                     : 3306',
          '* DB port on host             : 33060',
          '* Mailhog URL                 : http://mailhog.docker.amazee.io/',
          "* Xdebug                      : Disabled ('ahoy debug' to enable)",
          "* Use 'ahoy login' to generate Drupal login link.",
          '! DB-in-image',
          '! Solr URL',
          '! phpMyAdmin',
          '! Storybook',
          '! Selenium VNC',
          '! SequelAce',
        ],
      ],
      'several site addresses with a scheme' => [
        ['LOCALDEV_URL' => 'https://one.example.com,two.example.com', 'VORTEX_HOST_STORYBOOK_PORT' => '55197'],
        FALSE,
        [],
        ['* Site local URL              : https://one.example.com', '* Storybook library URL       : https://one.example.com/storybook', '! two.example.com'],
      ],
      'login link' => [
        ['VORTEX_SHOW_LOGIN' => '1'],
        FALSE,
        [self::LOGIN => [$url . "\n"]],
        ['* Site login link             : ' . $url, "! Use 'ahoy login' to generate Drupal login link."],
      ],
      'login link without unblocking user 1' => [
        ['VORTEX_SHOW_LOGIN' => '1', 'VORTEX_UNBLOCK_ADMIN' => '0'],
        FALSE,
        [self::LOGIN => [$url . "\n"]],
        ['* Site login link             : ' . $url, '! changes user 1'],
      ],
      'login link that fails' => [
        ['VORTEX_SHOW_LOGIN' => '1'],
        FALSE,
        [self::LOGIN => ['', 1]],
        ['* Project name                : test_project', '* Drush command "user:login" failed with exit code 1.'],
      ],
      'every optional line' => [
        [
          'VORTEX_DB_IMAGE' => 'myorg/db:latest',
          'VORTEX_HOST_SOLR_PORT' => '8983',
          'VORTEX_HOST_DBUI_PORT' => '8080',
          'VORTEX_HOST_STORYBOOK_PORT' => '55197',
          'VORTEX_HOST_SELENIUM_VNC_PORT' => '7900',
          'VORTEX_HOST_HAS_SEQUELACE' => '1',
        ],
        TRUE,
        [],
        [
          '* DB-in-image                 : myorg/db:latest',
          '* Solr URL on host            : http://127.0.0.1:8983',
          '* phpMyAdmin URL on host      : http://127.0.0.1:8080',
          '* Storybook library URL       : http://test-project.docker.amazee.io/storybook',
          "* Storybook dev server URL    : http://localhost:55197 ('ahoy run-storybook' to start)",
          '* Selenium VNC URL on host    : http://localhost:7900/?autoconnect=1&password=secret',
          "* DB port on host             : 33060 ('ahoy dbui' to start SequelAce)",
          "* Xdebug                      : Enabled ('ahoy up' to disable)",
          "! Disabled ('ahoy debug' to enable)",
        ],
      ],
    ];
  }

}
