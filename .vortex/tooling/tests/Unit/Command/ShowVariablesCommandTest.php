<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Command\ShowVariablesCommand;
use DrevOps\VortexTooling\Redactor;
use DrevOps\VortexTooling\Setting;
use DrevOps\VortexTooling\Tests\Fixtures\Command\ExampleCommand;
use DrevOps\VortexTooling\Variable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests 'vortex show variables'.
 */
#[CoversClass(ShowVariablesCommand::class)]
#[CoversClass(Redactor::class)]
#[CoversClass(Setting::class)]
#[CoversClass(Variable::class)]
#[Group('cli')]
class ShowVariablesCommandTest extends CommandTestCase {

  public function testSources(): void {
    file_put_contents('.env', "VORTEX_TEST_A=a-env\nVORTEX_TEST_B=b-env\nVORTEX_TEST_C=c-env\nOTHER_NAME=other");
    file_put_contents('.env.local', "VORTEX_TEST_B=b-local\nVORTEX_TEST_C=c-local");
    self::envSet('VORTEX_TEST_C', 'c-shell');
    self::envSet('VORTEX_EXAMPLE_REGION', 'set-region');

    $this->assertSame([
      'VORTEX_CORRECTION_DELAY' => ['default', '3'],
      'VORTEX_DB_EXPORT_KEEP_DAYS' => ['default', '(empty)'],
      'VORTEX_DB_EXPORT_SANITIZE' => ['default', '1'],
      'VORTEX_DB_EXPORT_STRUCTURE_TABLES' => ['default', 'cache*'],
      'VORTEX_DB_IMAGE' => ['default', '(empty)'],
      'VORTEX_DB_IMPORT_SANITIZE' => ['default', '0'],
      'VORTEX_DB_ORIGIN' => ['default', '(empty)'],
      'VORTEX_DB_ORIGIN_LAGOON_SSH_HOST' => ['default', 'ssh.lagoon.amazeeio.cloud'],
      'VORTEX_DB_ORIGIN_LAGOON_SSH_PORT' => ['default', '32222'],
      'VORTEX_DB_PULL_FROM' => ['-', '(not set)'],
      'VORTEX_DB_PULL_MAX_AGE_HOURS' => ['default', '(empty)'],
      'VORTEX_DB_PULL_NEW' => ['default', '0'],
      'VORTEX_DB_PULL_SANITIZE' => ['default', '1'],
      'VORTEX_DB_PUSH_SANITIZE' => ['default', '1'],
      'VORTEX_DB_PUSH_TO' => ['default', '(empty)'],
      'VORTEX_DB_STORAGE' => ['default', 'dump'],
      'VORTEX_EXAMPLE_MAX_AGE' => ['default', '24'],
      'VORTEX_EXAMPLE_OVERRIDE' => ['default', '0'],
      'VORTEX_EXAMPLE_PIN' => ['default', '[redacted]'],
      'VORTEX_EXAMPLE_PLACE' => ['-', '(not set)'],
      'VORTEX_EXAMPLE_REGION' => ['shell', 'set-region'],
      'VORTEX_EXAMPLE_RETRIES' => ['default', '3'],
      'VORTEX_EXAMPLE_TABLES' => ['default', 'cache,sessions'],
      'VORTEX_FILES_DIR' => ['default', '(empty)'],
      'VORTEX_FILES_EXPORT_KEEP_DAYS' => ['default', '(empty)'],
      'VORTEX_FILES_EXPORT_SANITIZE' => ['default', '1'],
      'VORTEX_FILES_ORIGIN' => ['default', '(empty)'],
      'VORTEX_FILES_ORIGIN_LAGOON_SSH_HOST' => ['default', 'ssh.lagoon.amazeeio.cloud'],
      'VORTEX_FILES_ORIGIN_LAGOON_SSH_PORT' => ['default', '32222'],
      'VORTEX_FILES_PULL_EXCLUDE' => ['default', 'css,js,php,styles'],
      'VORTEX_FILES_PULL_FROM' => ['-', '(not set)'],
      'VORTEX_FILES_PULL_MAX_AGE_HOURS' => ['default', '(empty)'],
      'VORTEX_FILES_PULL_NEW' => ['default', '0'],
      'VORTEX_FILES_PULL_SANITIZE' => ['default', '1'],
      'VORTEX_FILES_PUSH_SANITIZE' => ['default', '1'],
      'VORTEX_FILES_PUSH_TO' => ['default', '(empty)'],
      'VORTEX_SANITIZER_PATH' => ['default', '.artifacts/tmp'],
      'VORTEX_SANITIZER_VERSION' => ['default', '0.1.0'],
      'VORTEX_SCRIPTS_DIR' => ['default', './scripts/vortex'],
      'VORTEX_TEST_A' => ['.env', 'a-env'],
      'VORTEX_TEST_B' => ['.env.local', 'b-local'],
      'VORTEX_TEST_C' => ['shell', 'c-shell'],
      'VORTEX_YES' => ['default', '0'],
    ], $this->showVariables(TRUE, new ExampleCommand()));
  }

  public function testSettingsOfChannels(): void {
    self::envSetMultiple(['VORTEX_NOTIFY_LABEL' => 'main', 'VORTEX_NOTIFY_SLACK_LABEL' => '', 'GITHUB_TOKEN' => 'hidden', 'VORTEX_NOTIFY_WEBHOOK_METHOD' => 'PUT']);

    $rows = $this->showVariables(FALSE);

    $this->assertSame(['shell', 'main'], $rows['VORTEX_NOTIFY_LABEL']);
    $this->assertSame(['VORTEX_NOTIFY_LABEL', 'main'], $rows['VORTEX_NOTIFY_SLACK_LABEL']);
    $this->assertSame(['VORTEX_NOTIFY_LABEL', 'main'], $rows['VORTEX_NOTIFY_GITHUB_ENVIRONMENT_TYPE']);
    $this->assertSame(['GITHUB_TOKEN', '[redacted]'], $rows['VORTEX_NOTIFY_GITHUB_TOKEN']);
    $this->assertSame(['shell', 'PUT'], $rows['VORTEX_NOTIFY_WEBHOOK_METHOD']);
    $this->assertSame(['default', '[redacted]'], $rows['VORTEX_NOTIFY_WEBHOOK_HEADERS']);
    $this->assertSame(['-', '(not set)'], $rows['VORTEX_NOTIFY_SLACK_WEBHOOK']);
  }

  #[DataProvider('dataProviderValues')]
  public function testValues(string $name, string $value, string $expected): void {
    self::envSet($name, $value);

    $this->assertSame(['shell', $expected], $this->showVariables(TRUE)[$name]);
  }

  public static function dataProviderValues(): array {
    return [
      'plain' => ['VORTEX_TEST_PLAIN', 'plain value', 'plain value'],
      'empty' => ['VORTEX_TEST_PLAIN', '', '(empty)'],
      'formatting is printed as it is' => ['VORTEX_TEST_PLAIN', '<info>text</info>', '<info>text</info>'],
      'password' => ['VORTEX_DB_DEPOT_FTP_PASS', 'hidden', '[redacted]'],
      'user' => ['VORTEX_DB_DEPOT_FTP_USER', 'hidden', '[redacted]'],
      'secret' => ['VORTEX_DB_DEPOT_S3_SECRET', 'hidden', '[redacted]'],
      'token' => ['VORTEX_TEST_TOKEN', 'hidden', '[redacted]'],
      'key' => ['VORTEX_DB_DEPOT_S3_KEY', 'hidden', '[redacted]'],
      'auth' => ['VORTEX_TEST_HTTP_AUTH', 'hidden', '[redacted]'],
      'webhook' => ['VORTEX_NOTIFY_SLACK_WEBHOOK', 'https://hooks.example.com/hidden', '[redacted]'],
      'origin URL' => ['VORTEX_DB_ORIGIN_URL_ADDRESS', 'https://example.com/hidden.sql', '[redacted]'],
      'fetch URL' => ['VORTEX_FETCH_DB_URL', 'https://example.com/hidden.sql', '[redacted]'],
      'empty secret' => ['VORTEX_TEST_TOKEN', '', '(empty)'],
      'URLs with credentials' => ['VORTEX_TEST_REMOTES', 'ssh://git@host/a,https://u:hidden@other/b', 'ssh://[redacted]@host/a,https://[redacted]@other/b'],
      'URL with an at sign in the password' => ['VORTEX_TEST_SITE', 'https://u:hidden@hidden@host/a', 'https://[redacted]@host/a'],
      'URL without credentials' => ['VORTEX_TEST_SITE', 'https://example.com/a@b', 'https://example.com/a@b'],
    ];
  }

  /**
   * Runs 'show variables' and reads its table.
   *
   * @param bool $only_set
   *   Whether to leave out the unset settings of the shipped commands.
   * @param \DrevOps\VortexTooling\Tests\Fixtures\Command\ExampleCommand ...$commands
   *   Commands to add to the application.
   *
   * @return array<string, array{string, string}>
   *   Source and value, keyed by variable name.
   */
  protected function showVariables(bool $only_set, ExampleCommand ...$commands): array {
    $tester = $this->runCommand(['command' => 'show variables'], ...$commands);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringNotContainsString('hidden', $tester->getDisplay());

    preg_match_all('/^\s*(VORTEX_\w+)\s+(shell|\.env\.local|\.env|default|-|[A-Z_]+)\s(.*)$/m', $tester->getDisplay(), $matches, PREG_SET_ORDER);

    $rows = [];

    foreach ($matches as $match) {
      if ($only_set && preg_match('/^VORTEX_(ACLI|CHECK|CI|CONVERT|CUSTOMIZER|DBUI|DEPLOY|FETCH|HOST|HOSTING|LAGOONCLI|LIGHTHOUSE|LOGIN|NOTIFY|PROVISION|PURGE|REMOVE|RESET|SETUP|SHOW|SSH|STORYBOOK)(_|$)/', $match[1]) === 1 && in_array($match[2], ['default', '-'], TRUE)) {
        continue;
      }

      $rows[$match[1]] = [$match[2], trim($match[3])];
    }

    return $rows;
  }

}
