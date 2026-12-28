<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\LoadedCopy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the name of the copy that a database remembers.
 */
#[CoversClass(LoadedCopy::class)]
#[Group('cli')]
class LoadedCopyTest extends UnitTestCase {

  /**
   * The name in the stand-in for the database, or NULL without the table.
   */
  protected ?string $stored = NULL;

  /**
   * The comment of the table in the stand-in for the database.
   */
  protected string $comment = '';

  /**
   * Whether the stand-in for the database has the procedure.
   */
  protected bool $hasProcedure = FALSE;

  #[DataProvider('dataProviderRemember')]
  public function testRemember(string $name): void {
    $loaded = $this->createLoadedCopy();

    $this->assertNull($loaded->recall());

    $loaded->remember('db.stage.raw.20200101-000000.sql');
    $loaded->remember($name);

    $this->assertSame($name, $loaded->recall());
  }

  public static function dataProviderRemember(): array {
    return [
      'copy' => ['db.prod.raw.20261225-020000.sql'],
      'other name' => ['client.sql'],
      'characters with a meaning in SQL' => ["x'); DROP TABLE users; -- \\ é.sql"],
    ];
  }

  public function testRecallEmptyTable(): void {
    $this->stored = '';

    $this->assertNull($this->createLoadedCopy()->recall());
  }

  #[DataProvider('dataProviderMarkSanitized')]
  public function testMarkSanitized(?string $stored, string $expected): void {
    $this->stored = $stored;
    $loaded = $this->createLoadedCopy();

    $loaded->markSanitized(new Copy(Dataset::Db, 'local', FALSE, new \DateTimeImmutable('2026-12-26 09:00:00 UTC'), 'sql'));

    $this->assertSame($expected, $loaded->recall());
  }

  public static function dataProviderMarkSanitized(): array {
    $fallback = 'db.local.sanitized.20261226-090000.sql';

    return [
      'raw copy' => ['db.prod.raw.20261225-020000.sql', 'db.prod.sanitized.20261225-020000.sql'],
      'sanitized copy' => ['db.prod.sanitized.20261225-020000.sql', 'db.prod.sanitized.20261225-020000.sql'],
      'other name' => ['client.sql', $fallback],
      'nothing remembered' => [NULL, $fallback],
    ];
  }

  public function testPending(): void {
    $loaded = $this->createLoadedCopy();
    $this->assertFalse($loaded->isPending());

    $loaded->remember('db.prod.raw.20261225-020000.sql');
    $this->assertFalse($loaded->isPending());

    $loaded->setPending(TRUE);
    $this->assertTrue($loaded->isPending());

    $loaded->setPending(FALSE);
    $this->assertFalse($loaded->isPending());
  }

  public function testClean(): void {
    $loaded = $this->createLoadedCopy();
    $loaded->remember('db.prod.sanitized.20261225-020000.sql');
    $this->assertFalse($loaded->isClean());

    $loaded->setClean();
    $this->assertTrue($loaded->isClean());
    $this->assertFalse($loaded->isPending());

    $loaded->markSanitized(new Copy(Dataset::Db, 'local', FALSE, new \DateTimeImmutable('2026-12-26 09:00:00 UTC'), 'sql'));
    $this->assertFalse($loaded->isClean(), 'A sanitization in place removes the record.');
  }

  public function testOtherData(): void {
    $loaded = $this->createLoadedCopy();
    $this->assertFalse($loaded->hasOtherData());

    $loaded->setOtherData();
    $this->assertTrue($loaded->hasOtherData());

    $loaded->remember('db.prod.sanitized.20261225-020000.sql');
    $this->assertTrue($loaded->hasOtherData(), 'Another copy keeps the record.');

    $loaded->setClean();
    $this->assertFalse($loaded->isClean());
  }

  /**
   * Creates a loaded copy that works with the stand-in for the database.
   */
  protected function createLoadedCopy(): LoadedCopy {
    return new LoadedCopy(function (string ...$arguments): string {
      $this->assertCount(2, $arguments);
      $this->assertSame('sql:query', $arguments[0]);

      if (preg_match('/^DROP TABLE IF EXISTS vortex_copy; CREATE TABLE vortex_copy \(.+\); INSERT INTO vortex_copy \(name\) VALUES \(CONVERT\(0x([0-9a-f]+) USING utf8mb4\)\);$/D', $arguments[1], $matches) === 1) {
        $this->stored = (string) hex2bin($matches[1]);
        $this->comment = '';

        return '';
      }

      if (preg_match("/^ALTER TABLE vortex_copy COMMENT = '([^']*)'$/D", $arguments[1], $matches) === 1) {
        $this->comment = $matches[1];

        return '';
      }

      if ($arguments[1] === 'CREATE PROCEDURE vortex_other_data() SELECT 1') {
        $this->hasProcedure = TRUE;

        return '';
      }

      return match ($arguments[1]) {
        "SELECT COUNT(*) FROM information_schema.routines WHERE routine_schema = DATABASE() AND routine_name = 'vortex_other_data'" => $this->hasProcedure ? "1\n" : "0\n",
        "SELECT table_comment FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'vortex_copy'" => $this->comment . "\n",
        "SHOW TABLES LIKE 'vortex_copy'" => $this->stored === NULL ? '' : "vortex_copy\n",
        'SELECT HEX(name) FROM vortex_copy' => strtoupper(bin2hex((string) $this->stored)) . "\n",
        default => throw new \LogicException('Unexpected query: ' . $arguments[1]),
      };
    });
  }

}
