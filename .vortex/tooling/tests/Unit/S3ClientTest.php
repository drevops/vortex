<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\HttpResponse;
use DrevOps\VortexTooling\S3Client;
use DrevOps\VortexTooling\Tests\Fixtures\BucketHttpClient;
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

  #[DataProvider('dataProviderUploadParts')]
  public function testUploadParts(array $data, array $expected_methods, array $expected_bodies): void {
    $http = new BucketHttpClient();

    $this->createClient($http, 10)->uploadParts($this->createParts(...$data), 'my dir/a.tar.gz', 'STANDARD_IA');

    $url = 'https://my-bucket.s3.my-region.amazonaws.com/my%20dir/a.tar.gz';
    $this->assertSame([$url => implode('', $data)], $http->objects);
    $this->assertSame([], $http->uploads);
    $this->assertSame($expected_methods, array_column($http->requests, 'method'));
    $this->assertSame($expected_bodies, array_column(array_filter($http->requests, static fn(array $request): bool => $request['method'] === 'PUT'), 'body'));

    foreach ($http->requests as $index => $request) {
      $this->assertContains('x-amz-content-sha256: ' . hash('sha256', (string) $request['body']), $request['headers']);
      // The headers of the object belong to the first request.
      $this->assertCount($index === 0 ? 2 : 0, preg_grep('/^x-amz-(server|storage)/', $request['headers']) ?: []);
      $types = $request['method'] === 'PUT' ? [] : ['content-type: application/' . ($index === 0 ? 'octet-stream' : 'xml')];
      $this->assertSame($types, array_values(preg_grep('/^content-type:/', $request['headers']) ?: []));
    }
  }

  public static function dataProviderUploadParts(): array {
    return [
      'nothing' => [[], ['PUT'], ['']],
      'less than a part' => [['aaa', 'bbb'], ['PUT'], ['aaabbb']],
      'exactly a part' => [['aaaaa', 'bbbbb'], ['PUT'], ['aaaaabbbbb']],
      'more than a part' => [['aaaaaa', 'bbbbbb', 'c'], ['POST', 'PUT', 'PUT', 'POST'], ['aaaaaabbbbbb', 'c']],
      'exactly 2 parts' => [['aaaaaaaaaa', 'bbbbbbbbbb'], ['POST', 'PUT', 'PUT', 'POST'], ['aaaaaaaaaa', 'bbbbbbbbbb']],
      'empty data between' => [['aaaaaaaaaa', '', 'b'], ['POST', 'PUT', 'PUT', 'POST'], ['aaaaaaaaaa', 'b']],
    ];
  }

  public function testUploadPartsUrls(): void {
    $http = new BucketHttpClient();

    $this->createClient($http, 1)->uploadParts($this->createParts('a', 'b'), 'a.tar.gz');

    $this->assertSame(['?uploads=', '?partNumber=1&uploadId=id%2F0', '?partNumber=2&uploadId=id%2F0', '?uploadId=id%2F0'], array_map(static fn(array $request): string => (string) strstr($request['url'], '?'), $http->requests));
  }

  public function testUploadPartsStopsWhenDataFails(): void {
    foreach ([['a'], ['aaaaaaaaaa', 'b']] as $data) {
      $http = new BucketHttpClient();
      $parts = (static function () use ($data): \Generator {
        yield from $data;

        throw new \RuntimeException('No more data.');
      })();

      try {
        $this->createClient($http, 10)->uploadParts($parts, 'a.tar.gz');
        $this->fail('Nothing was thrown.');
      }
      catch (\RuntimeException $exception) {
        $this->assertSame('No more data.', $exception->getMessage());
      }

      $this->assertSame([[], []], [$http->objects, $http->uploads]);
      $this->assertSame(count($data) === 1 ? [] : ['POST', 'PUT', 'DELETE'], array_column($http->requests, 'method'));
    }
  }

  public function testUploadPartsIsTriedAgain(): void {
    $this->mockSleep();
    $this->http->responses = [
      new HttpResponse(200, '<R><UploadId>1</UploadId></R>'),
      new HttpResponse(503),
      new HttpResponse(0, error: 'Timeout'),
      new HttpResponse(200, etag: '"a"'),
      new HttpResponse(200, etag: '"b"'),
      new HttpResponse(200, '<CompleteMultipartUploadResult/>'),
    ];

    $this->createClient(NULL, 1)->uploadParts($this->createParts('a', 'b'), 'a.tar.gz');

    $this->assertSame(['', 'a', 'a', 'a', 'b'], array_slice(array_column($this->http->requests, 'body'), 0, 5));
    $this->assertStringContainsString('<Part><PartNumber>1</PartNumber><ETag>&quot;a&quot;</ETag></Part><Part><PartNumber>2</PartNumber><ETag>&quot;b&quot;</ETag></Part>', (string) $this->http->requests[5]['body']);
  }

  #[DataProvider('dataProviderUploadPartsFailures')]
  public function testUploadPartsFailures(array $data, string $expected, array $expected_methods, HttpResponse ...$responses): void {
    $this->mockSleep();
    $this->http->responses = array_values($responses);

    try {
      $this->createClient(NULL, 1, 2)->uploadParts($this->createParts(...$data), 'a.tar.gz');
      $this->fail('Nothing was thrown.');
    }
    catch (\RuntimeException $exception) {
      $this->assertSame('Unable to upload a.tar.gz to the bucket my-bucket: ' . $expected, $exception->getMessage());
    }

    $this->assertSame($expected_methods, array_column($this->http->requests, 'method'));
  }

  public static function dataProviderUploadPartsFailures(): array {
    $refused = new HttpResponse(403, '<Error><Code>AccessDenied</Code></Error>');
    $started = new HttpResponse(200, '<R><UploadId>1</UploadId></R>');
    $down = new HttpResponse(503, '<Error><Code>SlowDown</Code></Error>');
    $ok = new HttpResponse(200, etag: '"a"');

    return [
      'refused data that fits into 1 part' => [['a'], 'HTTP status 403 AccessDenied.', ['PUT'], $refused],
      'refused start' => [['a', 'b'], 'HTTP status 403 AccessDenied.', ['POST'], $refused],
      'no ID' => [['a', 'b'], 'HTTP status 200.', ['POST'], new HttpResponse(200, 'text')],
      'refused part' => [['a', 'b'], 'HTTP status 403 AccessDenied.', ['POST', 'PUT', 'DELETE'], $started, $refused, $ok],
      'part that fails each time' => [['a', 'b'], 'HTTP status 503 SlowDown.', ['POST', 'PUT', 'PUT', 'PUT', 'DELETE'], $started, $down, $down, $down, $ok],
      'parts that are removed at the second attempt' => [['a', 'b'], 'HTTP status 403 AccessDenied.', ['POST', 'PUT', 'DELETE', 'DELETE'], $started, $refused, $down, $ok],
      'parts that are gone already' => [['a', 'b'], 'HTTP status 403 AccessDenied.', ['POST', 'PUT', 'DELETE'], $started, $refused, new HttpResponse(404)],
      'parts that cannot be removed' => [
        ['a', 'b'],
        'HTTP status 403 AccessDenied. The bucket my-bucket still has the parts of a.tar.gz, and charges for them. Abort the upload with the ID 1.',
        ['POST', 'PUT', 'DELETE'],
        $started,
        $refused,
        $refused,
      ],
      'too many parts' => [['a', 'b', 'c'], 'it has more than 2 bytes.', ['POST', 'PUT', 'PUT', 'DELETE'], $started, $ok, $ok, $ok],
      'error with status 200' => [['a', 'b'], 'HTTP status 200 InternalError.', ['POST', 'PUT', 'PUT', 'POST', 'DELETE'], $started, $ok, $ok, new HttpResponse(200, '<Error><Code>InternalError</Code></Error>'), $ok],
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
   *
   * @param \DrevOps\VortexTooling\Tests\Fixtures\RecordingHttpClient|null $http
   *   The HTTP client, or NULL for the usual one.
   * @param int $part_size
   *   Bytes of a part: 1 or 10. The usual size for any other number.
   * @param int $max_parts
   *   The most parts of an upload: 2, or the usual number.
   *
   * @return \DrevOps\VortexTooling\S3Client
   *   The client.
   */
  protected function createClient(?RecordingHttpClient $http = NULL, int $part_size = 0, int $max_parts = 0): S3Client {
    $arguments = [$http ?? $this->http, 'my-bucket', 'my-region', 'my-key', 'my-secret'];

    return match (TRUE) {
      $max_parts === 2 => new class(...$arguments) extends S3Client {

        const PART_SIZE = 1;

        const MAX_PARTS = 2;

      },
      $part_size === 1 => new class(...$arguments) extends S3Client {

        const PART_SIZE = 1;

      },
      $part_size === 10 => new class(...$arguments) extends S3Client {

        const PART_SIZE = 10;

      },
      default => new S3Client(...$arguments),
    };
  }

  /**
   * Creates data that arrives in parts.
   *
   * @param string ...$data
   *   The parts.
   *
   * @return \Generator<int, string>
   *   The parts.
   */
  protected function createParts(string ...$data): \Generator {
    yield from array_values($data);
  }

}
