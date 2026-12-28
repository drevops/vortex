<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Files;

use DrevOps\VortexTooling\Files\ZipReader;
use DrevOps\VortexTooling\Tests\Traits\ArchiveTrait;
use DrevOps\VortexTooling\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests reading zip archives.
 */
#[CoversClass(ZipReader::class)]
#[Group('cli')]
class ZipReaderTest extends UnitTestCase {

  use ArchiveTrait;

  #[DataProvider('dataProviderRead')]
  public function testRead(string $password): void {
    $files = ['a.txt' => str_repeat('A', 100000), 'b/c.txt' => 'C'];
    $path = $this->createZip($files, $password);
    $reader = new ZipReader($path, $password);

    $this->assertTrue(ZipReader::isZip($path));
    $this->assertSame($files, self::readSource($reader));
    $this->assertSame(1, $reader->countLinks());
  }

  public static function dataProviderRead(): array {
    return [
      'open' => [''],
      'with a password' => ['pass'],
    ];
  }

  public function testWrongPassword(): void {
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Unable to read a.txt from the zip archive. The password can be wrong.');

    self::readSource(new ZipReader($this->createZip(['a.txt' => 'A'], 'pass'), 'other'));
  }

  public function testUnsafePath(): void {
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('The archive has an unsafe path: "../a".');

    self::readSource(new ZipReader($this->createZip(['../a' => 'A'])));
  }

  public function testCut(): void {
    $path = $this->createZip(['a.txt' => 'A']);
    file_put_contents($path, substr((string) file_get_contents($path), 0, -30));

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('The zip archive is damaged or not complete.');

    self::readSource(new ZipReader($path));
  }

  public function testOtherFile(): void {
    file_put_contents(self::$tmp . '/a.tar', self::createTar(['a' => 'A']));

    $this->assertFalse(ZipReader::isZip(self::$tmp . '/a.tar'));
  }

  /**
   * Creates an archive that also has a directory and a link.
   *
   * @param array<string, string> $files
   *   Contents keyed by path.
   * @param string $password
   *   The password, or an empty string for none.
   *
   * @return string
   *   Path of the archive.
   */
  protected function createZip(array $files, string $password = ''): string {
    $path = self::$tmp . '/a.zip';
    $archive = new \ZipArchive();
    $archive->open($path, \ZipArchive::CREATE);
    $archive->addEmptyDir('b');
    $archive->addFromString('link', '/etc/passwd');
    $archive->setExternalAttributesName('link', \ZipArchive::OPSYS_UNIX, 0120777 << 16);

    foreach ($files as $name => $content) {
      $archive->addFromString($name, $content);

      if ($password !== '') {
        $archive->setEncryptionName($name, \ZipArchive::EM_AES_256, $password);
      }
    }

    $archive->close();

    return $path;
  }

}
