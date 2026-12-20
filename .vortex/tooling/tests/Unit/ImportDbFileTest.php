<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

#[Group('scripts')]
class ImportDbFileTest extends UnitTestCase {

  protected function setUp(): void {
    parent::setUp();

    $this->envSet('VORTEX_IMPORT_DB_FILE_DIR', self::$tmp);
    $this->envUnset('VORTEX_DB_DIR');
    $this->envSet('VORTEX_IMPORT_DB_FILE', 'db.sql');
    $this->envUnset('VORTEX_DB_FILE');

    // Reset argv to prevent PHPUnit arguments from leaking into the script.
    $GLOBALS['argv'] = ['import-db-file'];
  }

  public function testImportFromArgument(): void {
    $dump_file = self::$tmp . '/db_custom.sql';
    file_put_contents($dump_file, 'SQL DUMP');

    $GLOBALS['argv'] = ['import-db-file', $dump_file];

    $this->mockImportSequence($dump_file);

    $output = $this->runScript('src/vortex-import-db-file');

    $this->assertStringContainsString('Started database file import.', $output);
    $this->assertStringContainsString('Imported database from the dump file.', $output);
    $this->assertStringContainsString('Finished database file import.', $output);
  }

  public function testImportFromDefaultLocation(): void {
    $dump_file = self::$tmp . '/db.sql';
    file_put_contents($dump_file, 'SQL DUMP');

    $this->mockImportSequence($dump_file);

    $output = $this->runScript('src/vortex-import-db-file');

    $this->assertStringContainsString('Imported database from the dump file.', $output);
    $this->assertStringContainsString('Finished database file import.', $output);
  }

  public function testImportFromDbDirFallback(): void {
    $this->envUnset('VORTEX_IMPORT_DB_FILE_DIR');
    $this->envSet('VORTEX_DB_DIR', self::$tmp);
    $this->envUnset('VORTEX_IMPORT_DB_FILE');
    $this->envSet('VORTEX_DB_FILE', 'db.sql');

    $dump_file = self::$tmp . '/db.sql';
    file_put_contents($dump_file, 'SQL DUMP');

    $this->mockImportSequence($dump_file);

    $output = $this->runScript('src/vortex-import-db-file');

    $this->assertStringContainsString('Imported database from the dump file.', $output);
  }

  public function testFileMissing(): void {
    $dump_file = self::$tmp . '/missing.sql';

    $GLOBALS['argv'] = ['import-db-file', $dump_file];

    $this->runScriptError('src/vortex-import-db-file', 'Unable to import database from file.');
  }

  public function testFileNotReadable(): void {
    if (posix_getuid() === 0) {
      $this->markTestSkipped('Root bypasses file read permissions.');
    }

    $dump_file = self::$tmp . '/db.sql';
    file_put_contents($dump_file, 'SQL DUMP');
    chmod($dump_file, 0000);

    $GLOBALS['argv'] = ['import-db-file', $dump_file];

    try {
      $this->runScriptError('src/vortex-import-db-file', 'is not readable.');
    }
    finally {
      chmod($dump_file, 0644);
    }
  }

  public function testImportFails(): void {
    $dump_file = self::$tmp . '/db.sql';
    file_put_contents($dump_file, 'SQL DUMP');

    $GLOBALS['argv'] = ['import-db-file', $dump_file];

    // Drush sql:drop.
    $this->mockPassthru([
      'cmd' => './vendor/bin/drush -y sql:drop',
      'result_code' => 0,
    ]);

    // Drush sql:connect.
    $this->mockPassthru([
      'cmd' => './vendor/bin/drush -y sql:connect',
      'output' => 'mysql -u root -p test_db',
      'result_code' => 0,
    ]);

    // Database client options.
    $this->mockShellExec('');

    // SQL import fails.
    $this->mockPassthru([
      'cmd' => 'mysql -u root -p test_db <' . escapeshellarg($dump_file),
      'result_code' => 1,
    ]);

    $this->runScriptError('src/vortex-import-db-file', 'Failed to import database from dump file.');
  }

  #[DataProvider('dataProviderClientSandbox')]
  public function testClientSandbox(string $client_help, string $expected_option, ?string $expected_note): void {
    $dump_file = self::$tmp . '/db.sql';
    file_put_contents($dump_file, 'SQL DUMP');

    $this->mockImportSequence($dump_file, $client_help, $expected_option);

    $output = $this->runScript('src/vortex-import-db-file');

    if ($expected_note !== NULL) {
      $this->assertStringContainsString($expected_note, $output);
    }
    $this->assertStringContainsString('Imported database from the dump file.', $output);
  }

  public static function dataProviderClientSandbox(): array {
    return [
      'mariadb client' => ["  --sandbox  Disallow commands that access the file system\n", ' --sandbox', 'Importing with the database client in sandbox mode.'],
      'mysql client' => ["  --system-command  Enable (by default) or disable the system mysql command\n", ' --system-command=OFF', 'Importing with the database client system commands disabled.'],
      'older client' => ["  --force  Continue even if we get an SQL error.\n", '', NULL],
    ];
  }

  protected function mockImportSequence(string $dump_file, string $client_help = '', string $expected_option = ''): void {
    // Drush sql:drop.
    $this->mockPassthru([
      'cmd' => './vendor/bin/drush -y sql:drop',
      'result_code' => 0,
    ]);

    // Drush sql:connect.
    $this->mockPassthru([
      'cmd' => './vendor/bin/drush -y sql:connect',
      'output' => 'mysql -u root -p test_db',
      'result_code' => 0,
    ]);

    // Database client options.
    $this->mockShellExec($client_help);

    // SQL import via piped command.
    $this->mockPassthru([
      'cmd' => 'mysql -u root -p test_db' . $expected_option . ' <' . escapeshellarg($dump_file),
      'result_code' => 0,
    ]);
  }

}
