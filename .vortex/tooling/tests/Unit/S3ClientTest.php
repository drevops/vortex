<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\HttpResponse;
use DrevOps\VortexTooling\S3Client;
use DrevOps\VortexTooling\Tests\Fixtures\RecordingHttpClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the S3 client.
 */
#[CoversClass(S3Client::class)]
#[Group('cli')]
class S3ClientTest extends UnitTestCase {

  /**
   * The HTTP client.
   */
  protected RecordingHttpClient $http;

  protected function setUp(): void {
    parent::setUp();

    $this->http = new RecordingHttpClient();
  }

  /**
   * Tests the signature against the example that AWS publishes.
   */
  public function testSign(): void {
    $client = new S3Client($this->http, 'examplebucket', 'us-east-1', 'AKIAIOSFODNN7EXAMPLE', 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY');
    $empty_hash = 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855';

    $this->assertSame([
      'x-amz-content-sha256: ' . $empty_hash,
      'x-amz-date: 20130524T000000Z',
      'Authorization: AWS4-HMAC-SHA256 Credential=AKIAIOSFODNN7EXAMPLE/20130524/us-east-1/s3/aws4_request, SignedHeaders=host;x-amz-content-sha256;x-amz-date, Signature=34b48302e7b5fa45bde8084f4b7868a86f0a534bc59db6670ed5711ef69dc6f7',
    ], $client->sign('examplebucket.s3.amazonaws.com', '/', 'max-keys=2&prefix=J', new \DateTimeImmutable('2013-05-24T10:00:00+10:00')));
  }

  /**
   * Tests the signature of an upload against the example that AWS publishes.
   */
  public function testSignUpload(): void {
    $client = new S3Client($this->http, 'examplebucket', 'us-east-1', 'AKIAIOSFODNN7EXAMPLE', 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY');
    $hash = hash('sha256', 'Welcome to Amazon S3.');
    $headers = ['x-amz-storage-class' => 'REDUCED_REDUNDANCY', 'date' => 'Fri, 24 May 2013 00:00:00 GMT'];

    $this->assertSame([
      'date: Fri, 24 May 2013 00:00:00 GMT',
      'x-amz-content-sha256: ' . $hash,
      'x-amz-date: 20130524T000000Z',
      'x-amz-storage-class: REDUCED_REDUNDANCY',
      'Authorization: AWS4-HMAC-SHA256 Credential=AKIAIOSFODNN7EXAMPLE/20130524/us-east-1/s3/aws4_request, SignedHeaders=date;host;x-amz-content-sha256;x-amz-date;x-amz-storage-class, Signature=98ad721746da40c64f1a55b78f14c238d841ea1380cd77a1b5971af0ece108bd',
    ], $client->sign('examplebucket.s3.amazonaws.com', '/test%24file.text', '', new \DateTimeImmutable('2013-05-24T00:00:00Z'), 'PUT', $hash, $headers));
  }

  #[DataProvider('dataProviderUpload')]
  public function testUpload(string $storage_class, array $expected): void {
    $this->http->responses = [new HttpResponse(200)];
    file_put_contents(self::$tmp . '/file', 'content');

    $this->createClient()->upload(self::$tmp . '/file', 'my dir/db.sql', $storage_class);

    $request = $this->http->requests[0];
    $this->assertSame(['PUT', 'https://my-bucket.s3.my-region.amazonaws.com/my%20dir/db.sql', 'content'], [$request['method'], $request['url'], $request['body']]);
    $this->assertContains('x-amz-content-sha256: ' . hash('sha256', 'content'), $request['headers']);
    $this->assertSame($expected, array_values(preg_grep('/^x-amz-s/', $request['headers']) ?: []));
  }

  public static function dataProviderUpload(): array {
    $encryption = 'x-amz-server-side-encryption: AES256';

    return [
      'storage class' => ['STANDARD_IA', [$encryption, 'x-amz-storage-class: STANDARD_IA']],
      'no storage class' => ['', [$encryption]],
    ];
  }

  public function testFindTime(): void {
    $time = new \DateTimeImmutable('2025-12-25T02:00:00Z');
    $this->http->responses = [new HttpResponse(200, time: $time)];

    $this->assertSame($time, $this->createClient()->findTime('my dir/db.sql'));
    $this->assertSame(['HEAD', 'https://my-bucket.s3.my-region.amazonaws.com/my%20dir/db.sql'], [$this->http->requests[0]['method'], $this->http->requests[0]['url']]);
  }

  public function testRemove(): void {
    $this->http->responses = [new HttpResponse(204)];

    $this->createClient()->remove('my dir/db.sql');

    $this->assertSame(['DELETE', 'https://my-bucket.s3.my-region.amazonaws.com/my%20dir/db.sql'], [$this->http->requests[0]['method'], $this->http->requests[0]['url']]);
  }

  #[DataProvider('dataProviderChangeFailures')]
  public function testChangeFailures(\Closure $run, string $expected): void {
    $this->http->responses = [new HttpResponse(403, '<Error><Code>AccessDenied</Code></Error>')];
    file_put_contents(self::$tmp . '/file', 'content');
    // A sparse file takes no space on the disk.
    $large = fopen(self::$tmp . '/large', 'w');
    $this->assertIsResource($large);
    ftruncate($large, S3Client::MAX_UPLOAD + 1);
    fclose($large);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage($expected);

    $run($this->createClient(), self::$tmp);
  }

  public static function dataProviderChangeFailures(): array {
    return [
      'refused upload' => [static fn(S3Client $client, string $dir) => $client->upload($dir . '/file', 'db.sql'), 'Unable to upload db.sql to the bucket my-bucket: HTTP status 403 AccessDenied.'],
      'missing file' => [static fn(S3Client $client, string $dir) => $client->upload($dir . '/missing', 'db.sql'), 'Unable to read '],
      'large file' => [static fn(S3Client $client, string $dir) => $client->upload($dir . '/large', 'db.sql'), 'Unable to upload db.sql to the bucket my-bucket: it has 5368709121 bytes'],
      'refused time' => [static fn(S3Client $client): ?\DateTimeImmutable => $client->findTime('db.sql'), 'Unable to find db.sql in the bucket my-bucket: HTTP status 403 AccessDenied.'],
      'refused removal' => [static fn(S3Client $client) => $client->remove('db.sql'), 'Unable to remove db.sql from the bucket my-bucket: HTTP status 403 AccessDenied.'],
    ];
  }

  public function testListKeys(): void {
    $this->http->responses = [
      new HttpResponse(200, self::createList(['a/db.1', 'a/db.2'], 'to+ken/=')),
      new HttpResponse(200, self::createList(['a/db.3'])),
    ];

    $this->assertSame(['a/db.1', 'a/db.2', 'a/db.3'], $this->createClient()->listKeys('a/db.'));
    $this->assertSame([
      'https://my-bucket.s3.my-region.amazonaws.com/?delimiter=%2F&list-type=2&prefix=a%2Fdb.',
      'https://my-bucket.s3.my-region.amazonaws.com/?continuation-token=to%2Bken%2F%3D&delimiter=%2F&list-type=2&prefix=a%2Fdb.',
    ], array_column($this->http->requests, 'url'));
    $this->assertStringContainsString('Credential=my-key/', implode(' ', $this->http->requests[0]['headers']));
    $this->assertStringNotContainsString('my-secret', implode(' ', $this->http->requests[0]['headers']));
  }

  public function testListKeysWithoutKeys(): void {
    $this->http->responses = [new HttpResponse(200, self::createList([]))];

    $this->assertSame([], $this->createClient()->listKeys('a/'));
  }

  #[DataProvider('dataProviderListKeysFailures')]
  public function testListKeysFailures(string $expected, HttpResponse ...$responses): void {
    $this->http->responses = array_values($responses);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage($expected);

    $this->createClient()->listKeys('a/');
  }

  public static function dataProviderListKeysFailures(): array {
    return [
      'refused' => ['Unable to list the bucket my-bucket: HTTP status 403 AccessDenied.', new HttpResponse(403, '<Error><Code>AccessDenied</Code></Error>')],
      'redirected to another region' => ['HTTP status 301.', new HttpResponse(301)],
      'no response' => ['HTTP status 0 (Timeout).', new HttpResponse(0, error: 'Timeout')],
      'not XML' => ['the response is not a list.', new HttpResponse(200, 'text')],
      'other XML' => ['the response is not a list.', new HttpResponse(200, '<html/>')],
      'cut without a token' => ['the list is not complete.', new HttpResponse(200, '<ListBucketResult><IsTruncated>true</IsTruncated></ListBucketResult>')],
      'the same token again' => ['the list is not complete.', new HttpResponse(200, self::createList(['a'], 'token')), new HttpResponse(200, self::createList(['a'], 'token'))],
    ];
  }

  public function testDownload(): void {
    $this->http->responses = [new HttpResponse(200, 'content')];

    $this->createClient()->download('my dir/db.sql', self::$tmp . '/file');

    $this->assertSame('https://my-bucket.s3.my-region.amazonaws.com/my%20dir/db.sql', $this->http->requests[0]['url']);
    $this->assertStringEqualsFile(self::$tmp . '/file', 'content');
  }

  public function testBucketWithDots(): void {
    $this->http->responses = [new HttpResponse(200, self::createList(['db.sql'])), new HttpResponse(200, 'content')];
    $client = new S3Client($this->http, 'my.bucket', 'my-region', 'my-key', 'my-secret');

    $client->listKeys('db.');
    $client->download('db.sql', self::$tmp . '/file');

    $this->assertSame([
      'https://s3.my-region.amazonaws.com/my.bucket/?delimiter=%2F&list-type=2&prefix=db.',
      'https://s3.my-region.amazonaws.com/my.bucket/db.sql',
    ], array_column($this->http->requests, 'url'));
  }

  public function testFailedDownload(): void {
    $this->http->responses = [new HttpResponse(404, '<Error><Code>NoSuchKey</Code></Error>')];

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Unable to download db.sql from the bucket my-bucket: HTTP status 404 NoSuchKey.');

    $this->createClient()->download('db.sql', self::$tmp . '/file');
  }

  /**
   * Creates a page of a list, as S3 returns it.
   *
   * @param list<string> $keys
   *   The keys.
   * @param string $token
   *   The token of the next page, or an empty string for the last page.
   *
   * @return string
   *   The XML.
   */
  public static function createList(array $keys, string $token = ''): string {
    $contents = implode('', array_map(static fn(string $key): string => sprintf('<Contents><Key>%s</Key><Size>1</Size></Contents>', $key), $keys));

    return sprintf('<?xml version="1.0" encoding="UTF-8"?><ListBucketResult xmlns="http://s3.amazonaws.com/doc/2006-03-01/"><IsTruncated>%s</IsTruncated>%s%s</ListBucketResult>', $token === '' ? 'false' : 'true', $contents, $token === '' ? '' : sprintf('<NextContinuationToken>%s</NextContinuationToken>', $token));
  }

  /**
   * Creates a client.
   */
  protected function createClient(): S3Client {
    return new S3Client($this->http, 'my-bucket', 'my-region', 'my-key', 'my-secret');
  }

}
