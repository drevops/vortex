<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[Group('utility')]
#[RunTestsInSeparateProcesses]
class ShowVariablesTest extends UnitTestCase {

  #[DataProvider('dataProviderShowVariables')]
  public function testShowVariables(string $name, string $value, string $expected): void {
    $this->envSet($name, $value);

    $output = $this->runScript('src/vortex-show-variables');

    $this->assertStringContainsString('Vortex variables:', $output);
    $this->assertStringContainsString('       ' . $name . '=' . $expected . PHP_EOL, $output);
  }

  public static function dataProviderShowVariables(): array {
    return [
      'plain value' => ['VORTEX_TEST_PLAIN', 'plain-value', 'plain-value'],
      'empty value' => ['VORTEX_TEST_EMPTY', '', ''],
      'password' => ['VORTEX_TEST_DB_PASSWORD', 'secret', '[redacted]'],
      'secret' => ['VORTEX_TEST_ACQUIA_SECRET', 'secret', '[redacted]'],
      'token' => ['VORTEX_TEST_GITHUB_TOKEN', 'secret', '[redacted]'],
      'key' => ['VORTEX_TEST_ACQUIA_KEY', 'secret', '[redacted]'],
      'auth' => ['VORTEX_TEST_HTTP_AUTH', 'user:pass', '[redacted]'],
      'webhook' => ['VORTEX_TEST_WEBHOOK_URL', 'https://hooks.example.com/abc', '[redacted]'],
      'fetch URL' => ['VORTEX_FETCH_DB_URL', 'https://example.com/db.sql', '[redacted]'],
      'origin URL' => ['VORTEX_DB_ORIGIN_URL_ADDRESS', 'https://example.com/db.sql?signature=abc', '[redacted]'],
      'user' => ['VORTEX_DB_DEPOT_FTP_USER', 'user', '[redacted]'],
      'URL with credentials' => ['VORTEX_TEST_REMOTE', 'https://user:pass@example.com/path', 'https://[redacted]@example.com/path'],
      'several URLs with credentials' => ['VORTEX_TEST_REMOTES', 'ssh://git@host/a,https://u:p@other/b', 'ssh://[redacted]@host/a,https://[redacted]@other/b'],
      'URL without credentials' => ['VORTEX_TEST_SITE', 'https://example.com/a@b', 'https://example.com/a@b'],
    ];
  }

  public function testOnlyVortexVariablesSorted(): void {
    $this->envSetMultiple([
      'VORTEX_TEST_ZULU' => 'z',
      'VORTEX_TEST_ALPHA' => 'a',
      'OTHER_TEST_VARIABLE' => 'other',
    ]);

    $output = $this->runScript('src/vortex-show-variables');

    $this->assertStringNotContainsString('OTHER_TEST_VARIABLE', $output);
    $this->assertLessThan((int) strpos($output, 'VORTEX_TEST_ZULU=z'), (int) strpos($output, 'VORTEX_TEST_ALPHA=a'));
  }

}
