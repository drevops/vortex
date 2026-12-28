<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\Curl;
use DrevOps\VortexTooling\FtpClient;
use DrevOps\VortexTooling\Tests\Traits\LocalServerTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Process\Process;

/**
 * Tests the FTP client against a local server.
 */
#[CoversClass(Curl::class)]
#[CoversClass(FtpClient::class)]
#[Group('cli')]
class FtpClientTest extends UnitTestCase {

  use LocalServerTrait;

  /**
   * The local server.
   */
  protected Process $server;

  /**
   * Port of the local server.
   */
  protected string $port;

  protected function setUp(): void {
    parent::setUp();

    $this->createDirectoryStructure(self::$tmp . '/ftp', [
      'root.sql' => 'root',
      'my dir' => ['db' => ['a.sql' => 'content of a', 'b.sql' => 'content of b', 'b.sql.cut' => '']],
      'empty' => [],
    ]);

    $this->port = (string) self::findFreePort();
    $this->server = self::startFtpServer('127.0.0.1:' . $this->port, self::$tmp . '/ftp');
  }

  protected function tearDown(): void {
    $this->server->stop(0);

    parent::tearDown();
  }

  #[DataProvider('dataProviderListNames')]
  public function testListNames(string $dir, array $expected): void {
    $this->assertSame($expected, $this->createClient()->listNames($dir));
  }

  public static function dataProviderListNames(): array {
    return [
      'login directory' => ['', ['empty', 'my dir', 'root.sql']],
      'only a slash' => ['/', ['empty', 'my dir', 'root.sql']],
      'nested directory' => ['my dir/db', ['a.sql', 'b.sql', 'b.sql.cut']],
      'slashes around' => ['/my dir/db/', ['a.sql', 'b.sql', 'b.sql.cut']],
      'empty directory' => ['empty', []],
    ];
  }

  #[DataProvider('dataProviderDownload')]
  public function testDownload(string $dir, string $name, string $expected): void {
    $this->createClient()->download($dir, $name, self::$tmp . '/file');

    $this->assertStringEqualsFile(self::$tmp . '/file', $expected);
  }

  public static function dataProviderDownload(): array {
    return [
      'login directory' => ['', 'root.sql', 'root'],
      'nested directory' => ['/my dir/db/', 'a.sql', 'content of a'],
    ];
  }

  public function testFindTime(): void {
    touch(self::$tmp . '/ftp/my dir/db/a.sql', 1766628000);
    file_put_contents(self::$tmp . '/ftp/root.sql.timeless', '');

    $this->assertSame(1766628000, $this->createClient()->findTime('/my dir/db/', 'a.sql')?->getTimestamp());
    $this->assertNull($this->createClient()->findTime('', 'root.sql'));
    $this->assertStringNotContainsString('RETR', $this->server->getOutput());
  }

  #[DataProvider('dataProviderFailures')]
  public function testFailures(\Closure $run, string $expected): void {
    try {
      $run($this->createClient(), self::$tmp . '/file');
      $this->fail('Nothing was thrown.');
    }
    catch (\RuntimeException $exception) {
      $this->assertStringContainsString($expected, $exception->getMessage());
    }
  }

  public static function dataProviderFailures(): array {
    return [
      'missing directory' => [static fn(FtpClient $client): array => $client->listNames('missing'), 'Unable to list the directory "missing" on 127.0.0.1: FTP status 550'],
      'missing file' => [static fn(FtpClient $client, string $path) => $client->download('', 'missing.sql', $path), 'Unable to download missing.sql from 127.0.0.1: FTP status 550'],
      'time in a missing directory' => [static fn(FtpClient $client): ?\DateTimeImmutable => $client->findTime('missing', 'a.sql'), 'Unable to find a.sql on 127.0.0.1: FTP status 550'],
      'removal of a missing file' => [static fn(FtpClient $client) => $client->remove('my dir', 'missing.sql'), 'Unable to remove missing.sql from 127.0.0.1'],
      'interrupted download' => [static fn(FtpClient $client, string $path) => $client->download('my dir/db', 'b.sql', $path), 'Unable to download b.sql from 127.0.0.1'],
    ];
  }

  #[DataProvider('dataProviderUpload')]
  public function testUpload(string $dir, string $name, string $expected): void {
    file_put_contents(self::$tmp . '/file', 'new content');

    $this->createClient()->upload(self::$tmp . '/file', $dir, $name);

    $this->assertStringEqualsFile(self::$tmp . '/ftp/' . $expected, 'new content');
    $this->assertSame([], $this->findLeftovers());
    $this->assertMatchesRegularExpression('/STOR ' . preg_quote($name, '/') . '\.[0-9a-f]{8}\.uploading/', $this->server->getOutput());
  }

  public static function dataProviderUpload(): array {
    return [
      'login directory' => ['', 'c.sql', 'c.sql'],
      'nested directory' => ['/my dir/db/', 'c d.sql', 'my dir/db/c d.sql'],
      'new directories' => ['new/one', 'c.sql', 'new/one/c.sql'],
      'over another file' => ['my dir/db', 'a.sql', 'my dir/db/a.sql'],
    ];
  }

  #[DataProvider('dataProviderUploadParts')]
  public function testUploadParts(array $data): void {
    $parts = (static function () use ($data): \Generator {
      yield from $data;
    })();

    $this->createClient()->uploadParts($parts, 'new/one', 'c.tar.gz');

    $this->assertStringEqualsFile(self::$tmp . '/ftp/new/one/c.tar.gz', implode('', $data));
    $this->assertSame([], $this->findLeftovers());
    $this->assertMatchesRegularExpression('/STOR c\.tar\.gz\.[0-9a-f]{8}\.uploading/', $this->server->getOutput());
  }

  public static function dataProviderUploadParts(): array {
    return [
      'small parts' => [['a', '', 'b']],
      'large part' => [[str_repeat('0123456789', 100000), 'end']],
      'nothing' => [[]],
    ];
  }

  public function testUploadPartsStopsWhenDataFails(): void {
    $parts = (static function (): \Generator {
      yield 'new content';

      throw new \RuntimeException('No more data.');
    })();

    try {
      $this->createClient()->uploadParts($parts, '', 'root.sql');
      $this->fail('Nothing was thrown.');
    }
    catch (\RuntimeException $exception) {
      $this->assertSame('No more data.', $exception->getMessage());
    }

    $this->assertStringEqualsFile(self::$tmp . '/ftp/root.sql', 'root');
    $this->assertSame([], $this->findLeftovers());
  }

  public function testInterruptedUpload(): void {
    file_put_contents(self::$tmp . '/file', 'new content');
    file_put_contents(self::$tmp . '/ftp/root.sql.cut', '');

    try {
      $this->createClient()->upload(self::$tmp . '/file', '', 'root.sql');
      $this->fail('Nothing was thrown.');
    }
    catch (\RuntimeException $exception) {
      $this->assertStringContainsString('Unable to upload root.sql to 127.0.0.1: FTP status', $exception->getMessage());
    }

    $this->assertStringEqualsFile(self::$tmp . '/ftp/root.sql', 'root');
    $this->assertSame([], $this->findLeftovers());
  }

  #[DataProvider('dataProviderFailedReplacement')]
  public function testFailedReplacement(string $marker, bool $is_restored): void {
    file_put_contents(self::$tmp . '/file', 'new content');
    file_put_contents(self::$tmp . '/ftp/root.sql.' . $marker, '');

    try {
      $this->createClient()->upload(self::$tmp . '/file', '', 'root.sql');
      $this->fail('Nothing was thrown.');
    }
    catch (\RuntimeException $exception) {
      $this->assertStringContainsString('Unable to rename the uploaded file to root.sql on 127.0.0.1', $exception->getMessage());
    }

    $left = $this->findLeftovers();
    $this->assertCount($is_restored ? 0 : 1, $left);
    $path = $is_restored ? self::$tmp . '/ftp/root.sql' : $left[0];
    $this->assertStringEqualsFile($path, 'root');
    $this->assertSame(!$is_restored, str_contains($exception->getMessage(), 'is now ' . basename($path)));
  }

  public static function dataProviderFailedReplacement(): array {
    return [
      'replaced file is restored' => ['refused', TRUE],
      'replaced file keeps the other name' => ['locked', FALSE],
    ];
  }

  public function testRefusedRename(): void {
    file_put_contents(self::$tmp . '/file', 'new content');

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Unable to rename the uploaded file to empty on 127.0.0.1');

    $this->createClient()->upload(self::$tmp . '/file', '', 'empty');
  }

  public function testUploadWithWrongLogin(): void {
    file_put_contents(self::$tmp . '/file', 'new content');

    try {
      (new FtpClient('127.0.0.1', $this->port, 'user', 'SECRET', FALSE))->upload(self::$tmp . '/file', '', 'c.sql');
      $this->fail('Nothing was thrown.');
    }
    catch (\RuntimeException $exception) {
      $this->assertStringContainsString('FTP status 530', $exception->getMessage());
      $this->assertStringNotContainsString('SECRET', $exception->getMessage());
    }

    $this->assertSame(1, substr_count($this->server->getOutput(), 'PASS'), 'The wrong login is not repeated.');
  }

  #[DataProvider('dataProviderControlCharacters')]
  public function testControlCharacters(\Closure $run): void {
    file_put_contents(self::$tmp . '/file', 'new content');

    try {
      $run($this->createClient(), self::$tmp . '/file');
      $this->fail('Nothing was thrown.');
    }
    catch (\RuntimeException $exception) {
      $this->assertStringContainsString('cannot have control characters', $exception->getMessage());
    }

    $this->assertFileExists(self::$tmp . '/ftp/root.sql');
    $this->assertStringNotContainsString('USER', $this->server->getOutput());
  }

  public static function dataProviderControlCharacters(): array {
    return [
      'upload' => [static fn(FtpClient $client, string $path) => $client->upload($path, '', "a\r\nDELE root.sql")],
      'removal' => [static fn(FtpClient $client) => $client->remove('', "a\nDELE root.sql")],
      'directory' => [static fn(FtpClient $client) => $client->remove("a\r\nDELE root.sql\r\n", 'a')],
    ];
  }

  public function testRemove(): void {
    $this->createClient()->remove('/my dir/db/', 'a.sql');

    $this->assertFileDoesNotExist(self::$tmp . '/ftp/my dir/db/a.sql');
    $this->assertFileExists(self::$tmp . '/ftp/my dir/db/b.sql');
  }

  /**
   * Finds the files with a temporary name on the server.
   *
   * @return list<string>
   *   The paths.
   */
  protected function findLeftovers(): array {
    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::$tmp . '/ftp', \FilesystemIterator::SKIP_DOTS));
    $paths = [];

    foreach ($files as $file) {
      if ($file instanceof \SplFileInfo && in_array($file->getExtension(), ['uploading', 'replaced'], TRUE)) {
        $paths[] = $file->getPathname();
      }
    }

    return $paths;
  }

  public function testWrongLogin(): void {
    $client = new FtpClient('127.0.0.1', $this->port, 'user', 'SECRET', FALSE);

    try {
      $client->listNames('');
      $this->fail('Nothing was thrown.');
    }
    catch (\RuntimeException $exception) {
      $this->assertStringContainsString('FTP status 530', $exception->getMessage());
      $this->assertStringNotContainsString('SECRET', $exception->getMessage());
    }
  }

  public function testLoginIsNotSentWithoutTls(): void {
    try {
      (new FtpClient('127.0.0.1', $this->port, 'user', 'pass', TRUE))->listNames('');
      $this->fail('Nothing was thrown.');
    }
    catch (\RuntimeException $exception) {
      $this->assertStringContainsString('Unable to list the directory', $exception->getMessage());
    }

    $this->assertStringContainsString('AUTH', $this->server->getOutput());
    $this->assertStringNotContainsString('USER', $this->server->getOutput());
    $this->assertStringNotContainsString('PASS', $this->server->getOutput());
  }

  /**
   * Creates a client for the local server.
   */
  protected function createClient(): FtpClient {
    return new FtpClient('127.0.0.1', $this->port, 'user', 'pass', FALSE);
  }

}
