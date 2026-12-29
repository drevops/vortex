<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\Curl;
use DrevOps\VortexTooling\HttpClient;
use DrevOps\VortexTooling\HttpResponse;
use DrevOps\VortexTooling\Tests\Traits\LocalServerTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Process\Process;

/**
 * Tests the HTTP client against a local server.
 */
#[CoversClass(Curl::class)]
#[CoversClass(HttpClient::class)]
#[CoversClass(HttpResponse::class)]
#[Group('cli')]
class HttpClientTest extends UnitTestCase {

  use LocalServerTrait;

  /**
   * The local server.
   */
  protected static Process $server;

  /**
   * URL of the local server.
   */
  protected static string $url;

  public static function setUpBeforeClass(): void {
    parent::setUpBeforeClass();

    $address = '127.0.0.1:' . self::findFreePort();
    self::$url = 'http://' . $address;
    self::$server = new Process([PHP_BINARY, '-S', $address, __DIR__ . '/../Fixtures/http-server.php']);
    self::$server->start();
    self::$server->waitUntil(static fn(string $type, string $output): bool => str_contains($output, 'started'));
  }

  public static function tearDownAfterClass(): void {
    self::$server->stop(0);

    parent::tearDownAfterClass();
  }

  #[DataProvider('dataProviderRequest')]
  public function testRequest(string $method, string $path, ?string $body, array $expected): void {
    $response = (new HttpClient())->request($method, self::$url . $path, ['Api-Key: secret', 'Content-Type: text/plain'], $body);

    $this->assertSame('', $response->error);
    $this->assertSame(200, $response->status);
    $this->assertTrue($response->isOk());
    $this->assertSame($expected + ['type' => 'text/plain', 'key' => 'secret'], array_intersect_key($response->decode(), $expected) + ['type' => $response->decode()['type'], 'key' => $response->decode()['key']]);
  }

  public static function dataProviderRequest(): array {
    return [
      'GET' => ['GET', '/a?b=c', NULL, ['method' => 'GET', 'uri' => '/a?b=c', 'body' => '']],
      'POST' => ['POST', '/a', 'text', ['method' => 'POST', 'uri' => '/a', 'body' => 'text']],
      'PUT in lowercase' => ['put', '/a', 'text', ['method' => 'PUT', 'uri' => '/a', 'body' => 'text']],
    ];
  }

  public function testSendJson(): void {
    $data = (new HttpClient())->sendJson('POST', self::$url, ['Api-Key: secret'], ['url' => 'https://example.com', 'text' => "a\xFFb"])->decode();

    $this->assertSame(['application/json', 'secret', '{"url":"https://example.com","text":"a\ufffdb"}'], [$data['type'], $data['key'], $data['body']]);
  }

  public function testFailedStatus(): void {
    $response = (new HttpClient())->request('GET', self::$url . '/missing');

    $this->assertFalse($response->isOk());
    $this->assertSame([], $response->decode());
    $this->assertSame('404', $response->describe());
  }

  public function testRedirectIsNotFollowed(): void {
    $response = (new HttpClient())->request('POST', self::$url . '/redirect', ['Api-Key: secret'], 'text');

    $this->assertFalse($response->isOk());
    $this->assertSame([307, ''], [$response->status, $response->body]);
  }

  public function testFetch(): void {
    $response = (new HttpClient())->fetch(self::$url . '/file?a=b');

    $this->assertTrue($response->isOk());
    $this->assertSame(['method' => 'GET', 'uri' => '/file?a=b', 'type' => NULL, 'key' => NULL, 'agent' => 'vortex', 'body' => ''], $response->decode());
  }

  public function testFetchFollowsOnlyHttps(): void {
    $response = (new HttpClient())->fetch(self::$url . '/redirect');

    $this->assertFalse($response->isOk());
    $this->assertSame(307, $response->status);
    $this->assertNotSame('', $response->error, 'The redirect was followed until its protocol was refused.');
  }

  #[DataProvider('dataProviderDownloadPublic')]
  public function testDownloadPublic(string $path, string $uri): void {
    $file = self::$tmp . '/downloaded';
    $response = (new HttpClient())->downloadPublic(self::$url . $path, $file, 10000);

    $this->assertTrue($response->isOk(), $response->describe());
    $this->assertSame('', $response->body);

    $data = json_decode((string) file_get_contents($file), TRUE);
    $this->assertIsArray($data);
    $this->assertSame($uri, $data['uri']);
  }

  public static function dataProviderDownloadPublic(): array {
    return [
      'file' => ['/a', '/a'],
      'redirect' => ['/redirect', '/target'],
    ];
  }

  #[DataProvider('dataProviderHead')]
  public function testHead(string $path, ?string $header, int $status, ?int $time): void {
    $response = (new HttpClient())->head(self::$url . $path, $header === NULL ? [] : [$header]);

    $this->assertSame([$status, '', $time], [$response->status, $response->body, $response->time?->getTimestamp()]);
  }

  public static function dataProviderHead(): array {
    return [
      'time' => ['/dated', NULL, 200, 1766628000],
      'time with headers' => ['/dated', 'Api-Key: secret', 200, 1766628000],
      'no time' => ['/a', NULL, 200, NULL],
      'missing' => ['/missing', NULL, 404, NULL],
      'redirect' => ['/redirect', NULL, 200, NULL],
      'redirect with headers' => ['/redirect', 'Api-Key: secret', 307, NULL],
    ];
  }

  #[DataProvider('dataProviderDownloadFile')]
  public function testDownloadFile(string $path, bool $expected, string $uri): void {
    $file = self::$tmp . '/downloaded';
    $response = (new HttpClient())->downloadFile(self::$url . $path, $file);

    $this->assertSame($expected, $response->isOk(), $response->describe());
    $data = json_decode((string) file_get_contents($file), TRUE);
    $this->assertIsArray($data);
    $this->assertSame([$uri, 'vortex'], [$data['uri'], $data['agent']]);
  }

  public static function dataProviderDownloadFile(): array {
    return [
      'file' => ['/a', TRUE, '/a'],
      'redirect' => ['/redirect', TRUE, '/target'],
      'missing' => ['/missing', FALSE, '/missing'],
    ];
  }

  #[DataProvider('dataProviderDownloadPublicFails')]
  public function testDownloadPublicFails(?string $url, int $max_bytes, string $expected): void {
    $file = self::$tmp . '/downloaded';
    $response = (new HttpClient())->downloadPublic($url ?? self::$url . '/a', $file, $max_bytes);

    $this->assertFalse($response->isOk());
    $this->assertStringContainsString($expected, $response->describe());
    $this->assertFileDoesNotExist($file);
  }

  public static function dataProviderDownloadPublicFails(): array {
    return [
      'too large' => [NULL, 5, 'The file is larger than 5 bytes'],
      'other protocol' => ['file://' . __FILE__, 10000, '0 ('],
    ];
  }

  public function testMissingPublicFileIsNotSaved(): void {
    $file = self::$tmp . '/downloaded';
    $response = (new HttpClient())->downloadPublic(self::$url . '/missing', $file, 10000);

    $this->assertSame('404', $response->describe());
    $this->assertFileDoesNotExist($file);
  }

  public function testNoResponse(): void {
    $response = (new HttpClient())->request('GET', 'http://127.0.0.1:' . self::findFreePort());

    $this->assertFalse($response->isOk());
    $this->assertSame([0, ''], [$response->status, $response->body]);
    $this->assertMatchesRegularExpression('/^0 \(.+\)$/', $response->describe());
  }

  public function testTimeout(): void {
    $response = (new HttpClient())->request('GET', self::$url . '/slow', timeout: 1);

    $this->assertFalse($response->isOk());
    $this->assertSame(0, $response->status);
    $this->assertStringContainsString('timed out', $response->error);
  }

  #[DataProvider('dataProviderDecode')]
  public function testDecode(string $body, array $expected): void {
    $this->assertSame($expected, (new HttpResponse(200, $body))->decode());
  }

  public static function dataProviderDecode(): array {
    return [
      'object' => ['{"a": 1}', ['a' => 1]],
      'list' => ['[1]', [1]],
      'text' => ['"a"', []],
      'not JSON' => ['ok', []],
      'empty' => ['', []],
    ];
  }

  public function testDownload(): void {
    $path = self::$tmp . '/file';
    $response = (new HttpClient())->download(self::$url . '/file', $path, ['Api-Key: secret']);

    $this->assertTrue($response->isOk(), $response->describe());
    $this->assertSame('', $response->body);

    $data = json_decode((string) file_get_contents($path), TRUE);
    $this->assertIsArray($data);
    $this->assertSame(['GET', '/file', 'secret'], [$data['method'], $data['uri'], $data['key']]);
  }

  public function testFailedDownload(): void {
    $response = (new HttpClient())->download(self::$url . '/missing', self::$tmp . '/file');

    $this->assertFalse($response->isOk());
    $this->assertSame('404', $response->describe());
    $this->assertStringContainsString('"uri":"\/missing"', $response->body);
  }

  public function testDownloadSignedNeedsHttps(): void {
    $response = (new HttpClient())->downloadSigned(self::$url . '/file?token=SECRET', self::$tmp . '/file', 10);

    $this->assertFalse($response->isOk());
    $this->assertSame(0, $response->status);
    $this->assertStringNotContainsString('SECRET', $response->describe());
  }

  #[DataProvider('dataProviderUpload')]
  public function testUpload(string $uri, bool $expected): void {
    file_put_contents(self::$tmp . '/file', 'content');
    $response = (new HttpClient())->upload(self::$url . $uri, self::$tmp . '/file', ['Api-Key: secret']);

    $this->assertSame($expected, $response->isOk(), $response->describe());

    $data = json_decode($response->body, TRUE);
    $this->assertIsArray($data);
    $this->assertSame(['PUT', $uri, 'secret', 'content'], [$data['method'], $data['uri'], $data['key'], $data['body']]);
  }

  public static function dataProviderUpload(): array {
    return [
      'accepted' => ['/file', TRUE],
      'refused' => ['/missing', FALSE],
    ];
  }

  #[DataProvider('dataProviderPut')]
  public function testPut(string $uri, int $expected_status, string $expected_etag): void {
    $data = str_repeat('0123456789', 200000);
    $response = (new HttpClient())->put(self::$url . $uri, $data, ['Api-Key: secret']);

    $this->assertSame([$expected_status, $expected_etag], [$response->status, $response->etag], $response->describe());

    if ($expected_status !== 307) {
      $sent = json_decode($response->body, TRUE);
      $this->assertIsArray($sent);
      $this->assertSame(['PUT', $uri, 'secret', $data], [$sent['method'], $sent['uri'], $sent['key'], $sent['body']]);
    }
  }

  public static function dataProviderPut(): array {
    return [
      'ETag' => ['/etag', 200, '"abc"'],
      'no ETag' => ['/file', 200, ''],
      'refused' => ['/missing', 404, ''],
      'redirect' => ['/redirect', 307, ''],
    ];
  }

  public function testUploadOfMissingFile(): void {
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Unable to read');

    (new HttpClient())->upload(self::$url . '/file', self::$tmp . '/missing');
  }

  public function testDownloadToMissingDirectory(): void {
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Unable to write to');

    (new HttpClient())->download(self::$url . '/file', self::$tmp . '/missing/file');
  }

}
