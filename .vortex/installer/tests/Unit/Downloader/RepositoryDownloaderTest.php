<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Unit\Downloader;

use DrevOps\VortexInstaller\Utils\File;
use DrevOps\VortexInstaller\Downloader\Archiver;
use DrevOps\VortexInstaller\Downloader\ArchiverInterface;
use DrevOps\VortexInstaller\Downloader\Artifact;
use DrevOps\VortexInstaller\Downloader\Downloader;
use DrevOps\VortexInstaller\Downloader\RepositoryDownloader;
use DrevOps\VortexInstaller\Downloader\TemplateVerification;
use DrevOps\VortexInstaller\Utils\Git;
use DrevOps\VortexInstaller\Runner\ProcessRunner;
use DrevOps\VortexInstaller\Tests\Unit\UnitTestCase;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\RequestException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use Symfony\Component\Console\Output\NullOutput;

#[CoversClass(RepositoryDownloader::class)]
#[CoversClass(TemplateVerification::class)]
class RepositoryDownloaderTest extends UnitTestCase {

  public function testDownloadWithMockedArchiver(): void {
    $mock_http_client = $this->stubHttpClient();
    /** @var \PHPUnit\Framework\MockObject\MockObject&\DrevOps\VortexInstaller\Downloader\ArchiverInterface $mock_archiver */
    $mock_archiver = $this->createMockArchiver();
    $mock_archiver->expects($this->once())->method('validate');
    $mock_archiver->expects($this->once())->method('extract');
    $mock_file_downloader = $this->stubFileDownloader();
    $destination = self::$tmp . '/destination';
    File::mkdir($destination);
    File::dump($destination . '/composer.json', '{}');
    $downloader = new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader);
    $version = $downloader->download(Artifact::create('https://github.com/user/repo', 'HEAD'), $destination);
    $this->assertEquals('develop', $version);
  }

  public function testDownloadThrowsExceptionWhenComposerJsonMissing(): void {
    $mock_http_client = $this->createStub(ClientInterface::class);
    $mock_archiver = $this->createStub(ArchiverInterface::class);
    $mock_file_downloader = $this->stubFileDownloader();

    $destination = self::$tmp . '/destination';
    File::mkdir($destination);

    $downloader = new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('The downloaded repository does not contain a composer.json file.');

    $downloader->download(Artifact::create('https://github.com/user/repo', 'HEAD'), $destination);
  }

  public function testDownloadFromRemoteCallsArchiverCorrectly(): void {
    $mock_http_client = $this->createStub(ClientInterface::class);
    $mock_archiver = $this->createMock(ArchiverInterface::class);
    $mock_file_downloader = $this->stubFileDownloader();

    $mock_archiver->expects($this->once())->method('validate')->with($this->stringContains('vortex_archive_'));
    $mock_archiver->expects($this->once())->method('extract')->with($this->stringContains('vortex_archive_'), $this->anything(), TRUE);

    $destination = self::$tmp . '/destination';
    File::mkdir($destination);
    File::dump($destination . '/composer.json', '{}');

    $downloader = new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader);
    $downloader->download(Artifact::create('https://github.com/user/repo', 'HEAD'), $destination);
  }

  public function testDownloadArchiveCreatesTemporaryFile(): void {
    $mock_http_client = $this->createStub(ClientInterface::class);
    $mock_archiver = $this->createStub(ArchiverInterface::class);
    $mock_file_downloader = $this->stubFileDownloader();
    $destination = self::$tmp . '/destination';
    File::mkdir($destination);
    File::dump($destination . '/composer.json', '{}');
    $downloader = new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader);
    $version = $downloader->download(Artifact::create('https://github.com/user/repo', 'HEAD'), $destination);
    $this->assertEquals('develop', $version);
  }

  public function testDownloadArchiveHandlesHttpError(): void {
    $mock_http_client = $this->createStub(ClientInterface::class);
    $mock_archiver = $this->createStub(ArchiverInterface::class);
    $mock_file_downloader = $this->createStub(Downloader::class);
    $mock_file_downloader->method('download')->willThrowException(new \RuntimeException('HTTP 404 error'));
    $destination = self::$tmp . '/destination';
    File::mkdir($destination);
    $downloader = new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader);
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Unable to download archive from');
    $downloader->download(Artifact::create('https://github.com/user/repo', 'HEAD'), $destination);
  }

  public function testDownloadArchiveHandlesRequestException(): void {
    $mock_http_client = $this->createStub(ClientInterface::class);
    $mock_archiver = $this->createStub(ArchiverInterface::class);
    $mock_file_downloader = $this->createStub(Downloader::class);
    $mock_file_downloader->method('download')->willThrowException(new \RuntimeException('Network error'));
    $destination = self::$tmp . '/destination';
    File::mkdir($destination);
    $downloader = new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader);
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Unable to download archive from');
    $downloader->download(Artifact::create('https://github.com/user/repo', 'HEAD'), $destination);
  }

  #[DataProvider('dataProviderDiscoverLatestReleaseRemote')]
  public function testDiscoverLatestReleaseRemote(string $repo, mixed $release_data, bool $throw_exception, bool $skip_mock_setup, ?string $expected_version, ?string $expected_exception, ?string $expected_message): void {
    $mock_http_client = $this->createStub(ClientInterface::class);

    if (!$skip_mock_setup) {
      if ($throw_exception) {
        $mock_http_client->method('request')->willThrowException(new RequestException('API error', $this->createStub(RequestInterface::class)));
      }
      else {
        $mock_response = $this->createStub(ResponseInterface::class);
        $mock_body = $this->createStub(StreamInterface::class);
        $mock_response->method('getBody')->willReturn($mock_body);

        $release_json = is_array($release_data) ? json_encode($release_data) : $release_data;

        $mock_body->method('getContents')->willReturn($release_json);
        $mock_response->method('getStatusCode')->willReturn(200);

        $mock_http_client->method('request')->willReturn($mock_response);
      }
    }

    $mock_archiver = $this->createStub(ArchiverInterface::class);
    $mock_file_downloader = $this->stubFileDownloader();
    $destination = self::$tmp . '/destination_' . uniqid();
    File::mkdir($destination);

    if ($expected_version !== NULL) {
      File::dump($destination . '/composer.json', '{}');
    }

    $downloader = new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader);

    if ($expected_exception !== NULL) {
      /** @var class-string<\Throwable> $expected_exception */
      $this->expectException($expected_exception);
      $this->expectExceptionMessage($expected_message);
    }

    $version = $downloader->download(Artifact::create($repo, 'stable'), $destination);

    if ($expected_version !== NULL) {
      $this->assertEquals($expected_version, $version);
    }
  }

  /**
   * @return \Iterator<string, array<string, mixed>>
   *   Test data.
   */
  public static function dataProviderDiscoverLatestReleaseRemote(): \Iterator {
    yield 'valid releases' => [
      'repo' => 'https://github.com/user/repo',
      'release_data' => [
        ['tag_name' => 'v2.0.0', 'draft' => FALSE],
        ['tag_name' => 'v1.0.0', 'draft' => FALSE],
      ],
      'throw_exception' => FALSE,
      'skip_mock_setup' => FALSE,
      'expected_version' => 'v2.0.0',
      'expected_exception' => NULL,
      'expected_message' => NULL,
    ];
    yield 'skips drafts' => [
      'repo' => 'https://github.com/user/repo',
      'release_data' => [
        ['tag_name' => 'v3.0.0', 'draft' => TRUE],
        ['tag_name' => 'v2.0.0', 'draft' => FALSE],
      ],
      'throw_exception' => FALSE,
      'skip_mock_setup' => FALSE,
      'expected_version' => 'v2.0.0',
      'expected_exception' => NULL,
      'expected_message' => NULL,
    ];
    yield 'no releases' => [
      'repo' => 'https://github.com/user/repo',
      'release_data' => [],
      'throw_exception' => FALSE,
      'skip_mock_setup' => FALSE,
      'expected_version' => NULL,
      'expected_exception' => \RuntimeException::class,
      'expected_message' => 'Unable to discover the latest release',
    ];
    yield 'request exception' => [
      'repo' => 'https://github.com/user/repo',
      'release_data' => NULL,
      'throw_exception' => TRUE,
      'skip_mock_setup' => FALSE,
      'expected_version' => NULL,
      'expected_exception' => \RuntimeException::class,
      'expected_message' => 'Unable to access repository',
    ];
    yield 'empty response' => [
      'repo' => 'https://github.com/user/repo',
      'release_data' => '',
      'throw_exception' => FALSE,
      'skip_mock_setup' => FALSE,
      'expected_version' => NULL,
      'expected_exception' => \RuntimeException::class,
      'expected_message' => 'Unable to download release information from',
    ];
    yield 'invalid url' => [
      'repo' => 'https://',
      'release_data' => NULL,
      'throw_exception' => FALSE,
      'skip_mock_setup' => TRUE,
      'expected_version' => NULL,
      'expected_exception' => \RuntimeException::class,
      'expected_message' => 'Local repository path does not exist',
    ];
    yield 'SemVer+CalVer format - single release' => [
      'repo' => str_replace('.git', '', RepositoryDownloader::DEFAULT_REPO),
      'release_data' => [
        ['tag_name' => '1.0.0+2025.11.0', 'draft' => FALSE],
      ],
      'throw_exception' => FALSE,
      'skip_mock_setup' => FALSE,
      'expected_version' => '1.0.0+2025.11.0',
      'expected_exception' => NULL,
      'expected_message' => NULL,
    ];
    yield 'SemVer+CalVer format - multiple releases' => [
      'repo' => str_replace('.git', '', RepositoryDownloader::DEFAULT_REPO),
      'release_data' => [
        ['tag_name' => '1.2.0+2025.12.0', 'draft' => FALSE],
        ['tag_name' => '1.1.0+2025.11.0', 'draft' => FALSE],
        ['tag_name' => '1.0.0+2025.10.0', 'draft' => FALSE],
      ],
      'throw_exception' => FALSE,
      'skip_mock_setup' => FALSE,
      'expected_version' => '1.2.0+2025.12.0',
      'expected_exception' => NULL,
      'expected_message' => NULL,
    ];
    yield 'SemVer+CalVer format - skip draft' => [
      'repo' => str_replace('.git', '', RepositoryDownloader::DEFAULT_REPO),
      'release_data' => [
        ['tag_name' => '2.0.0+2026.01.0', 'draft' => TRUE],
        ['tag_name' => '1.0.0+2025.11.0', 'draft' => FALSE],
      ],
      'throw_exception' => FALSE,
      'skip_mock_setup' => FALSE,
      'expected_version' => '1.0.0+2025.11.0',
      'expected_exception' => NULL,
      'expected_message' => NULL,
    ];
    yield 'Mixed format - SemVer+CalVer and CalVer' => [
      'repo' => str_replace('.git', '', RepositoryDownloader::DEFAULT_REPO),
      'release_data' => [
        ['tag_name' => '1.0.0+2025.11.0', 'draft' => FALSE],
        ['tag_name' => '25.10.0', 'draft' => FALSE],
        ['tag_name' => '25.9.0', 'draft' => FALSE],
      ],
      'throw_exception' => FALSE,
      'skip_mock_setup' => FALSE,
      'expected_version' => '1.0.0+2025.11.0',
      'expected_exception' => NULL,
      'expected_message' => NULL,
    ];
  }

  public function testDownloadFromRemoteWithGitSuffix(): void {
    $mock_http_client = $this->createStub(ClientInterface::class);
    $mock_response = $this->createStub(ResponseInterface::class);
    $mock_response->method('getStatusCode')->willReturn(200);
    $mock_http_client->method('request')->willReturn($mock_response);
    $mock_archiver = $this->createStub(ArchiverInterface::class);
    $mock_file_downloader = $this->stubFileDownloader();
    $destination = self::$tmp . '/destination';
    File::mkdir($destination);
    File::dump($destination . '/composer.json', '{}');
    $downloader = new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader);
    $version = $downloader->download(Artifact::create('https://github.com/user/repo.git', 'HEAD'), $destination);
    $this->assertEquals('develop', $version);
  }

  public function testDownloadStableWithReleasePrefixSelectsMajor(): void {
    $release_json = (string) json_encode([
      ['tag_name' => '2.0.0', 'draft' => FALSE],
      ['tag_name' => '1.40.0', 'draft' => FALSE],
      ['tag_name' => '1.39.0', 'draft' => FALSE],
    ]);

    $mock_http_client = $this->createStub(ClientInterface::class);
    $mock_http_client->method('request')->willReturnCallback(function (string $method, string $url) use ($release_json): ResponseInterface {
      $response = $this->createStub(ResponseInterface::class);
      $response->method('getStatusCode')->willReturn(200);
      $body = $this->createStub(StreamInterface::class);
      $body->method('getContents')->willReturn(str_contains($url, '/releases') ? $release_json : 'ok');
      $response->method('getBody')->willReturn($body);
      return $response;
    });

    $mock_archiver = $this->createStub(ArchiverInterface::class);
    $mock_file_downloader = $this->stubFileDownloader();
    $destination = self::$tmp . '/destination_' . uniqid();
    File::mkdir($destination);
    File::dump($destination . '/composer.json', '{}');

    $downloader = new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader);
    $version = $downloader->download(Artifact::create('https://github.com/user/repo', 'stable'), $destination, '1.');
    $this->assertEquals('1.40.0', $version);
  }

  public function testDownloadStableWithReleasePrefixFallsBackToBranch(): void {
    $release_json = (string) json_encode([
      ['tag_name' => '1.40.0', 'draft' => FALSE],
    ]);

    $mock_http_client = $this->createStub(ClientInterface::class);
    $mock_http_client->method('request')->willReturnCallback(function (string $method, string $url) use ($release_json): ResponseInterface {
      $response = $this->createStub(ResponseInterface::class);
      $response->method('getStatusCode')->willReturn(200);
      $body = $this->createStub(StreamInterface::class);
      $body->method('getContents')->willReturn(str_contains($url, '/releases') ? $release_json : 'ok');
      $response->method('getBody')->willReturn($body);
      return $response;
    });

    $mock_archiver = $this->createStub(ArchiverInterface::class);
    $mock_file_downloader = $this->stubFileDownloader();
    $destination = self::$tmp . '/destination_' . uniqid();
    File::mkdir($destination);
    File::dump($destination . '/composer.json', '{}');

    $downloader = new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader);
    $version = $downloader->download(Artifact::create('https://github.com/user/repo', 'stable'), $destination, '2.');
    $this->assertEquals('2.x', $version);
  }

  #[DataProvider('dataProviderDownloadWithNullDestination')]
  public function testDownloadWithNullDestination(string $repo, string $expected_message): void {
    $downloader = new RepositoryDownloader();
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage($expected_message);
    $downloader->download(Artifact::create($repo, 'HEAD'));
  }

  /**
   * @return \Iterator<string, array<string, string>>
   *   Test data.
   */
  public static function dataProviderDownloadWithNullDestination(): \Iterator {
    yield 'remote repository' => [
      'repo' => 'https://github.com/user/repo',
      'expected_message' => 'Destination cannot be null for remote downloads',
    ];
    yield 'local repository' => [
      'repo' => '/path/to/repo',
      'expected_message' => 'Destination cannot be null for local downloads',
    ];
  }

  #[DataProvider('dataProviderDownloadFromLocal')]
  public function testDownloadFromLocal(string $ref, string $expected_version): void {
    $temp_repo_dir = $this->createGitRepo();
    $destination = self::$tmp . '/dest_' . uniqid();
    File::mkdir($destination);

    // The 'COMMIT_HASH' sentinel resolves to the repository's actual commit
    // hash at run time.
    if ($ref === 'COMMIT_HASH') {
      $output = self::gitRunner($temp_repo_dir)->run('git rev-parse HEAD', output: new NullOutput())->getOutput();
      $this->assertIsString($output, 'Failed to get commit hash from git repository');
      $commit_hash = trim($output);
      $this->assertNotEmpty($commit_hash, 'Git rev-parse returned empty output');
      $ref = substr($commit_hash, 0, 7);
      $expected_version = $ref;
    }

    /** @var \PHPUnit\Framework\MockObject\MockObject&\DrevOps\VortexInstaller\Downloader\ArchiverInterface $mock_archiver */
    $mock_archiver = $this->createMockArchiverWithExtract();
    $downloader = new RepositoryDownloader(NULL, $mock_archiver);
    $version = $downloader->download(Artifact::create($temp_repo_dir, $ref), $destination);
    $this->assertEquals($expected_version, $version);
    $this->removeGitRepo($temp_repo_dir);
  }

  /**
   * @return \Iterator<string, array<string, string>>
   *   Test data.
   */
  public static function dataProviderDownloadFromLocal(): \Iterator {
    yield 'HEAD ref' => [
      'ref' => 'HEAD',
      'expected_version' => 'develop',
    ];
    yield 'stable ref' => [
      'ref' => 'stable',
      'expected_version' => 'develop',
    ];
    yield 'commit hash' => [
      'ref' => 'COMMIT_HASH',
      'expected_version' => 'COMMIT_HASH',
    ];
  }

  public function testArchiveFromLocalHandlesGitFailure(): void {
    $temp_repo_dir = $this->createGitRepo(with_composer_json: FALSE);
    $temp_dest_dir = self::$tmp . '/test_dest_' . uniqid();
    File::mkdir($temp_dest_dir);

    $downloader = new RepositoryDownloader();

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Reference "nonexistent-ref" not found in local repository');

    $downloader->download(Artifact::create($temp_repo_dir, 'nonexistent-ref'), $temp_dest_dir);
  }

  public function testDiscoverLatestReleaseRemoteWithGithubToken(): void {
    static::envSet('GITHUB_TOKEN', 'test_token_12345');
    $release_json = json_encode([
      ['tag_name' => 'v1.5.0', 'draft' => FALSE],
    ]);
    $mock_http_client = $this->createMock(ClientInterface::class);
    $mock_response = $this->createStub(ResponseInterface::class);
    $mock_body = $this->createStub(StreamInterface::class);
    $mock_response->method('getBody')->willReturn($mock_body);
    $mock_body->method('getContents')->willReturn($release_json);
    $mock_response->method('getStatusCode')->willReturn(200);
    // Two calls: HEAD for repo validation, GET for releases API.
    $mock_http_client->expects($this->exactly(2))->method('request')->willReturnCallback(function ($method, $url, array|\ArrayAccess $options) use ($mock_response): ResponseInterface {
      $this->assertArrayHasKey('headers', $options);
      $this->assertArrayHasKey('Authorization', $options['headers']);
      $this->assertEquals('Bearer test_token_12345', $options['headers']['Authorization']);
      return $mock_response;
    });
    $mock_archiver = $this->createStub(ArchiverInterface::class);
    $mock_file_downloader = $this->createMock(Downloader::class);
    $mock_file_downloader->expects($this->once())->method('download')->willReturnCallback(function ($url, $dest, array $headers): void {
      $this->assertArrayHasKey('Authorization', $headers);
      $this->assertEquals('Bearer test_token_12345', $headers['Authorization']);
    });
    $destination = self::$tmp . '/destination';
    File::mkdir($destination);
    File::dump($destination . '/composer.json', '{}');
    $downloader = new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader);
    $version = $downloader->download(Artifact::create('https://github.com/user/repo', 'stable'), $destination);
    $this->assertEquals('v1.5.0', $version);
  }

  public function testDownloadArchiveWithGithubToken(): void {
    static::envSet('GITHUB_TOKEN', 'test_token_67890');
    $mock_http_client = $this->createStub(ClientInterface::class);
    $mock_archiver = $this->createStub(ArchiverInterface::class);
    $mock_file_downloader = $this->createMock(Downloader::class);
    $mock_file_downloader->expects($this->once())->method('download')->willReturnCallback(function ($url, $dest, array $headers): void {
      $this->assertArrayHasKey('Authorization', $headers);
      $this->assertEquals('Bearer test_token_67890', $headers['Authorization']);
    });
    $destination = self::$tmp . '/destination';
    File::mkdir($destination);
    File::dump($destination . '/composer.json', '{}');
    $downloader = new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader);
    $version = $downloader->download(Artifact::create('https://github.com/user/repo', 'HEAD'), $destination);
    $this->assertEquals('develop', $version);
  }

  /**
   * @param \Closure(self):array{0:?\GuzzleHttp\ClientInterface,1:string} $setup
   *   Builds the HTTP client (NULL for a local repository) and the repository
   *   to download from.
   * @param string $ref
   *   Reference to download.
   * @param string $expected_message
   *   Substring the thrown message must contain.
   */
  #[DataProvider('dataProviderValidateFailure')]
  public function testValidateFailure(\Closure $setup, string $ref, string $expected_message): void {
    [$http_client, $repo] = $setup($this);

    $destination = self::$tmp . '/destination_' . uniqid();
    File::mkdir($destination);

    $downloader = new RepositoryDownloader($http_client);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage($expected_message);

    $downloader->download(Artifact::create($repo, $ref), $destination);
  }

  public static function dataProviderValidateFailure(): \Iterator {
    yield 'remote repository not found' => [
      static fn(self $test): array => [$test->stubStatusClient(404), 'https://github.com/user/nonexistent'],
      '1.0.0',
      'Repository not found or not accessible: "https://github.com/user/nonexistent" (HTTP 404)',
    ];

    yield 'remote ref not found' => [
      static fn(self $test): array => [$test->stubRefClient(404), 'https://github.com/user/repo'],
      'nonexistent-tag',
      'Reference "nonexistent-tag" not found in repository "https://github.com/user/repo"',
    ];

    yield 'remote repository unreachable' => [
      static fn(self $test): array => [$test->stubThrowingClient('Connection timeout'), 'https://github.com/user/repo'],
      '1.0.0',
      'Unable to access repository "https://github.com/user/repo": Connection timeout.',
    ];

    yield 'remote ref unverifiable' => [
      static fn(self $test): array => [$test->stubRefClient(NULL, 'Network error'), 'https://github.com/user/repo'],
      'test-tag',
      'Unable to verify reference "test-tag" in repository "https://github.com/user/repo": Network error.',
    ];

    yield 'local path missing' => [
      static function (self $test): array {
        $path = self::$tmp . '/nonexistent_repo_' . uniqid();

        return [NULL, $path];
      },
      'main',
      'Local repository path does not exist: ',
    ];

    yield 'local path not a git repository' => [
      static function (self $test): array {
        $path = self::$tmp . '/non_git_dir_' . uniqid();
        File::mkdir($path);

        return [NULL, $path];
      },
      'main',
      'Path is not a git repository: ',
    ];
  }

  /**
   * Stub a client answering every request with a single status code.
   */
  protected function stubStatusClient(int $status_code): ClientInterface {
    $client = $this->createStub(ClientInterface::class);
    $response = $this->createStub(ResponseInterface::class);
    $response->method('getStatusCode')->willReturn($status_code);
    $client->method('request')->willReturn($response);

    return $client;
  }

  /**
   * Stub a client where the repository resolves and the archive request fails.
   *
   * @param int|null $status_code
   *   Status code for the archive request, or NULL to throw instead.
   * @param string|null $exception_message
   *   Message for the thrown request exception when no status code is given.
   */
  protected function stubRefClient(?int $status_code, ?string $exception_message = NULL): ClientInterface {
    $client = $this->createStub(ClientInterface::class);
    $repo_response = $this->createStub(ResponseInterface::class);
    $repo_response->method('getStatusCode')->willReturn(200);

    $ref_response = NULL;
    if ($status_code !== NULL) {
      $ref_response = $this->createStub(ResponseInterface::class);
      $ref_response->method('getStatusCode')->willReturn($status_code);
    }

    $request = $this->createStub(RequestInterface::class);
    $client->method('request')->willReturnCallback(function ($method, $url) use ($repo_response, $ref_response, $exception_message, $request): ResponseInterface {
      if (!str_contains($url, '/archive/')) {
        return $repo_response;
      }

      if (!$ref_response instanceof ResponseInterface) {
        throw new RequestException((string) $exception_message, $request);
      }

      return $ref_response;
    });

    return $client;
  }

  /**
   * Stub a client that fails every request with a transport error.
   */
  protected function stubThrowingClient(string $message): ClientInterface {
    $client = $this->createStub(ClientInterface::class);
    $client->method('request')->willThrowException(new RequestException($message, $this->createStub(RequestInterface::class)));

    return $client;
  }

  #[DataProvider('dataProviderValidateRemoteArtifact')]
  public function testValidateRemoteArtifact(string $ref): void {
    $mock_http_client = $this->createStub(ClientInterface::class);
    $mock_response = $this->createStub(ResponseInterface::class);
    $mock_response->method('getStatusCode')->willReturn(200);
    $mock_http_client->method('request')->willReturn($mock_response);
    $downloader = new RepositoryDownloader($mock_http_client);

    $downloader->validate(Artifact::create('https://github.com/user/repo', $ref));

    $this->expectNotToPerformAssertions();
  }

  public static function dataProviderValidateRemoteArtifact(): \Iterator {
    yield 'stable ref' => ['stable'];
    yield 'custom ref' => ['v1.0.0'];
  }

  #[DataProvider('dataProviderValidateLocalArtifact')]
  public function testValidateLocalArtifact(string $ref): void {
    $temp_repo_dir = $this->createGitRepo();
    $downloader = new RepositoryDownloader();

    $downloader->validate(Artifact::create($temp_repo_dir, $ref));

    $this->expectNotToPerformAssertions();
    $this->removeGitRepo($temp_repo_dir);
  }

  public static function dataProviderValidateLocalArtifact(): \Iterator {
    yield 'HEAD ref' => ['HEAD'];
    yield 'custom ref' => ['main'];
  }

  #[DataProvider('dataProviderDownloadVerification')]
  public function testDownloadVerification(string $repo, string $ref, ?string $release_version, ?string $release_sha256, array $env, int $asset_status, ?string $expected_url, ?string $expected_version, ?bool $expected_verified, string $expected_message): void {
    if (isset($env[RepositoryDownloader::ENV_TEMPLATE_ARCHIVE]) && $env[RepositoryDownloader::ENV_TEMPLATE_ARCHIVE] === 'LOCAL_FIXTURE') {
      $fixture = self::$tmp . '/fixture/vortex-1.43.0.tar.gz';
      File::dump($fixture, 'release archive');
      $env[RepositoryDownloader::ENV_TEMPLATE_ARCHIVE] = $fixture;
    }
    static::envSetMultiple($env);

    $release_json = (string) json_encode([['tag_name' => '1.42.0', 'draft' => FALSE]]);
    $http_client = $this->createStub(ClientInterface::class);
    $http_client->method('request')->willReturnCallback(function (string $method, string $url) use ($release_json, $asset_status): ResponseInterface {
      $body = $this->createStub(StreamInterface::class);
      $body->method('getContents')->willReturn($release_json);
      $response = $this->createStub(ResponseInterface::class);
      $response->method('getBody')->willReturn($body);
      $response->method('getStatusCode')->willReturn(str_contains($url, '/releases/download/') ? $asset_status : 200);

      return $response;
    });

    $downloaded_urls = [];
    $file_downloader = $this->createStub(Downloader::class);
    $file_downloader->method('download')->willReturnCallback(function (string $url, string $destination) use (&$downloaded_urls): void {
      $downloaded_urls[] = $url;
      File::dump($destination, str_contains($url, '/releases/download/') ? 'release archive' : 'github archive');
    });

    $extracted = FALSE;
    $archiver = $this->createStub(ArchiverInterface::class);
    $archiver->method('extract')->willReturnCallback(function (string $archive, string $dest) use (&$extracted): void {
      $extracted = TRUE;
      File::dump($dest . '/composer.json', '{}');
    });

    $destination = self::$tmp . '/destination';
    File::mkdir($destination);

    $downloader = new RepositoryDownloader($http_client, $archiver, NULL, $file_downloader, $release_version, $release_sha256);

    if ($expected_version === NULL) {
      try {
        $downloader->download(Artifact::create($repo, $ref), $destination, '1.');
        $this->fail('The download did not stop.');
      }
      catch (\RuntimeException $runtime_exception) {
        $this->assertStringContainsString($expected_message, $runtime_exception->getMessage());
      }

      $this->assertFalse($extracted, 'The archive was extracted.');
      $this->assertFileDoesNotExist($destination . '/composer.json');
      $this->assertNull($downloader->getVerification());
      if ($expected_url !== NULL) {
        $this->assertSame([$expected_url], $downloaded_urls);
      }

      return;
    }

    $version = $downloader->download(Artifact::create($repo, $ref), $destination, '1.');

    $this->assertSame($expected_version, $version);
    $this->assertTrue($extracted);
    $this->assertSame($expected_url === NULL ? [] : [$expected_url], $downloaded_urls);

    $verification = $downloader->getVerification();
    $this->assertInstanceOf(TemplateVerification::class, $verification);
    $this->assertSame($expected_verified, $verification->verified);
    $this->assertStringContainsString($expected_message, $verification->message);
  }

  public static function dataProviderDownloadVerification(): \Iterator {
    $release_sha256 = hash('sha256', 'release archive');
    $github_sha256 = hash('sha256', 'github archive');
    $other_sha256 = str_repeat('a', 64);
    $default = 'https://github.com/drevops/vortex.git';
    $release_url = 'https://github.com/drevops/vortex/releases/download/1.43.0/vortex-1.43.0.tar.gz';
    $release_url_old = 'https://github.com/drevops/vortex/releases/download/1.42.0/vortex-1.42.0.tar.gz';

    yield 'stamped, stable, matching checksum' => [$default, 'stable', '1.43.0', $release_sha256, [], 200, $release_url, '1.43.0', TRUE, 'checksum of installer release 1.43.0'];
    yield 'stamped, own version, matching checksum' => [$default, '1.43.0', '1.43.0', $release_sha256, [], 200, $release_url, '1.43.0', TRUE, 'checksum of installer release 1.43.0'];
    yield 'stamped, repository without .git' => ['https://github.com/drevops/vortex', 'stable', '1.43.0', $release_sha256, [], 200, $release_url, '1.43.0', TRUE, 'checksum of installer release 1.43.0'];
    yield 'stamped, stable, mismatch stops' => [$default, 'stable', '1.43.0', $other_sha256, [], 200, $release_url, NULL, NULL, sprintf('does not match the checksum of installer release 1.43.0: expected %s, got %s. Nothing was installed.', $other_sha256, $release_sha256)];
    yield 'stamped, env checksum is ignored' => [$default, 'stable', '1.43.0', $release_sha256, [RepositoryDownloader::ENV_TEMPLATE_SHA256 => $other_sha256], 200, $release_url, '1.43.0', TRUE, 'installer release 1.43.0'];
    yield 'stamped, local archive override' => [$default, 'stable', '1.43.0', $release_sha256, [RepositoryDownloader::ENV_TEMPLATE_ARCHIVE => 'LOCAL_FIXTURE'], 200, NULL, '1.43.0', TRUE, 'installer release 1.43.0'];
    yield 'stamped, URL archive override' => [$default, 'stable', '1.43.0', $release_sha256, [RepositoryDownloader::ENV_TEMPLATE_ARCHIVE => 'https://example.com/releases/download/x/vortex.tar.gz'], 200, 'https://example.com/releases/download/x/vortex.tar.gz', '1.43.0', TRUE, 'installer release 1.43.0'];
    yield 'stamped, missing archive override' => [$default, 'stable', '1.43.0', $release_sha256, [RepositoryDownloader::ENV_TEMPLATE_ARCHIVE => '/nonexistent/vortex.tar.gz'], 200, NULL, NULL, NULL, 'The template archive set in VORTEX_INSTALLER_TEMPLATE_ARCHIVE does not exist: "/nonexistent/vortex.tar.gz".'];
    yield 'stamped, older ref without env checksum' => [$default, '1.42.0', '1.43.0', $release_sha256, [], 200, 'https://github.com/drevops/vortex/archive/1.42.0.tar.gz', '1.42.0', FALSE, 'no checksum is known for "https://github.com/drevops/vortex.git" at "1.42.0"'];
    yield 'unstamped, stable' => [$default, 'stable', 'development', 'development', [], 200, 'https://github.com/drevops/vortex/archive/1.42.0.tar.gz', '1.42.0', FALSE, 'this installer is a development build'];
    yield 'unstamped source, stable' => [$default, 'stable', '@vortex-installer-version@', '@vortex-installer-template-sha256@', [], 200, 'https://github.com/drevops/vortex/archive/1.42.0.tar.gz', '1.42.0', FALSE, 'development build'];
    yield 'version without checksum' => [$default, 'stable', '1.43.0', NULL, [], 200, 'https://github.com/drevops/vortex/archive/1.42.0.tar.gz', '1.42.0', FALSE, 'development build'];
    yield 'checksum without version' => [$default, 'stable', NULL, $release_sha256, [], 200, 'https://github.com/drevops/vortex/archive/1.42.0.tar.gz', '1.42.0', FALSE, 'development build'];
    yield 'env checksum, ref with asset' => [$default, '1.42.0', NULL, NULL, [RepositoryDownloader::ENV_TEMPLATE_SHA256 => $release_sha256], 200, $release_url_old, '1.42.0', TRUE, 'checksum of VORTEX_INSTALLER_TEMPLATE_SHA256'];
    yield 'env checksum, uppercase' => [$default, '1.42.0', NULL, NULL, [RepositoryDownloader::ENV_TEMPLATE_SHA256 => ' ' . strtoupper($release_sha256) . ' '], 200, $release_url_old, '1.42.0', TRUE, 'VORTEX_INSTALLER_TEMPLATE_SHA256'];
    yield 'env checksum, ref without asset falls back' => [$default, '1.41.0', NULL, NULL, [RepositoryDownloader::ENV_TEMPLATE_SHA256 => $github_sha256], 404, 'https://github.com/drevops/vortex/archive/1.41.0.tar.gz', '1.41.0', TRUE, 'VORTEX_INSTALLER_TEMPLATE_SHA256'];
    yield 'env checksum, branch falls back' => ['https://github.com/user/fork.git', 'main', NULL, NULL, [RepositoryDownloader::ENV_TEMPLATE_SHA256 => $github_sha256], 404, 'https://github.com/user/fork/archive/main.tar.gz', 'main', TRUE, 'VORTEX_INSTALLER_TEMPLATE_SHA256'];
    yield 'env checksum, HEAD skips release lookup' => ['https://github.com/user/fork', 'HEAD', NULL, NULL, [RepositoryDownloader::ENV_TEMPLATE_SHA256 => $github_sha256], 200, 'https://github.com/user/fork/archive/HEAD.tar.gz', 'develop', TRUE, 'VORTEX_INSTALLER_TEMPLATE_SHA256'];
    yield 'env checksum, non-GitHub host skips release lookup' => ['https://gitlab.example.com/user/repo', '1.0.0', NULL, NULL, [RepositoryDownloader::ENV_TEMPLATE_SHA256 => $github_sha256], 200, 'https://gitlab.example.com/user/repo/archive/1.0.0.tar.gz', '1.0.0', TRUE, 'VORTEX_INSTALLER_TEMPLATE_SHA256'];
    yield 'env checksum, mismatch stops' => ['https://github.com/user/fork', 'main', NULL, NULL, [RepositoryDownloader::ENV_TEMPLATE_SHA256 => $other_sha256], 404, 'https://github.com/user/fork/archive/main.tar.gz', NULL, NULL, 'does not match the checksum of VORTEX_INSTALLER_TEMPLATE_SHA256'];
    yield 'env checksum, invalid value stops' => ['https://github.com/user/fork', 'main', NULL, NULL, [RepositoryDownloader::ENV_TEMPLATE_SHA256 => 'not-a-checksum'], 404, NULL, NULL, NULL, 'VORTEX_INSTALLER_TEMPLATE_SHA256 must be a SHA-256 checksum of 64 hexadecimal characters.'];
    yield 'custom repository, no env checksum' => ['https://github.com/user/fork', 'main', '1.43.0', $release_sha256, [], 200, 'https://github.com/user/fork/archive/main.tar.gz', 'main', FALSE, 'no checksum is known for "https://github.com/user/fork" at "main"'];
    yield 'custom repository, stable is discovered' => ['https://github.com/user/fork', 'stable', '1.43.0', $release_sha256, [], 200, 'https://github.com/user/fork/archive/1.42.0.tar.gz', '1.42.0', FALSE, 'no checksum is known'];
  }

  public function testDownloadVerificationStampedDownloadFailureStops(): void {
    $file_downloader = $this->createStub(Downloader::class);
    $file_downloader->method('download')->willThrowException(new \RuntimeException('HTTP 404 error'));
    $archiver = $this->createMock(ArchiverInterface::class);
    $archiver->expects($this->never())->method('extract');
    $destination = self::$tmp . '/destination';
    File::mkdir($destination);

    $downloader = new RepositoryDownloader($this->stubHttpClient(), $archiver, NULL, $file_downloader, '1.43.0', hash('sha256', 'release archive'));

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Unable to download archive from "https://github.com/drevops/vortex/releases/download/1.43.0/vortex-1.43.0.tar.gz"');
    $downloader->download(Artifact::create(RepositoryDownloader::DEFAULT_REPO, 'stable'), $destination);
  }

  public function testDownloadVerificationReleaseLookupErrorFallsBack(): void {
    static::envSet(RepositoryDownloader::ENV_TEMPLATE_SHA256, hash('sha256', 'github archive'));
    $http_client = $this->createStub(ClientInterface::class);
    $http_client->method('request')->willReturnCallback(function (string $method, string $url): ResponseInterface {
      if (str_contains($url, '/releases/download/')) {
        throw new RequestException('Network error', $this->createStub(RequestInterface::class));
      }
      $response = $this->createStub(ResponseInterface::class);
      $response->method('getStatusCode')->willReturn(200);

      return $response;
    });
    $file_downloader = $this->createStub(Downloader::class);
    $file_downloader->method('download')->willReturnCallback(function (string $url, string $destination): void {
      File::dump($destination, 'github archive');
    });
    $destination = self::$tmp . '/destination';
    File::mkdir($destination);
    File::dump($destination . '/composer.json', '{}');

    $downloader = new RepositoryDownloader($http_client, $this->createStub(ArchiverInterface::class), NULL, $file_downloader);
    $downloader->download(Artifact::create('https://github.com/user/repo', '1.0.0'), $destination);

    $this->assertTrue($downloader->getVerification()?->verified);
  }

  public function testDownloadWithoutVerification(): void {
    static::envSet(RepositoryDownloader::ENV_TEMPLATE_SHA256, str_repeat('a', 64));
    $requested_urls = [];
    $http_client = $this->createStub(ClientInterface::class);
    $http_client->method('request')->willReturnCallback(function (string $method, string $url) use (&$requested_urls): ResponseInterface {
      $requested_urls[] = $url;

      return $this->createStub(ResponseInterface::class);
    });
    $file_downloader = $this->createMock(Downloader::class);
    $file_downloader->expects($this->once())->method('download')->with('https://github.com/drevops/vortex/archive/1.42.0.tar.gz')->willReturnCallback(function (string $url, string $destination): void {
      File::dump($destination, 'github archive');
    });
    $destination = self::$tmp . '/destination';
    File::mkdir($destination);
    File::dump($destination . '/composer.json', '{}');

    $downloader = new RepositoryDownloader($http_client, $this->createStub(ArchiverInterface::class), NULL, $file_downloader, '1.43.0', hash('sha256', 'release archive'));
    $version = $downloader->download(Artifact::create(RepositoryDownloader::DEFAULT_REPO, '1.42.0'), $destination, verify: FALSE);

    $this->assertSame('1.42.0', $version);
    $this->assertNull($downloader->getVerification());
    $this->assertSame(['https://github.com/drevops/vortex', 'https://github.com/drevops/vortex/archive/1.42.0.tar.gz'], $requested_urls);
  }

  #[DataProvider('dataProviderDownloadFromLocalVerification')]
  public function testDownloadFromLocalVerification(?string $env_sha256, ?bool $expected_verified, string $expected_message): void {
    $repo = $this->createGitRepo();
    $destination = self::$tmp . '/local_destination_' . uniqid();
    File::mkdir($destination);

    $git = new Git($repo);
    $archive = self::$tmp . '/local_archive_' . uniqid() . '.tar';
    $git->run('archive', '--format=tar', 'main', '-o', $archive);
    $actual_sha256 = (string) hash_file('sha256', $archive);

    if ($env_sha256 !== NULL) {
      static::envSet(RepositoryDownloader::ENV_TEMPLATE_SHA256, $env_sha256 === 'ACTUAL' ? $actual_sha256 : $env_sha256);
    }

    $downloader = new RepositoryDownloader(NULL, new Archiver());
    $error = NULL;

    try {
      $downloader->download(Artifact::create($repo, 'main'), $destination);
    }
    catch (\RuntimeException $runtime_exception) {
      $error = $runtime_exception->getMessage();
    }

    $this->removeGitRepo($repo);

    if ($expected_verified === NULL) {
      $this->assertStringContainsString($expected_message, (string) $error);
      $this->assertFileDoesNotExist($destination . '/composer.json');

      return;
    }

    $this->assertNull($error);
    $this->assertFileExists($destination . '/composer.json');
    $verification = $downloader->getVerification();
    $this->assertInstanceOf(TemplateVerification::class, $verification);
    $this->assertSame($expected_verified, $verification->verified);
    $this->assertStringContainsString($expected_message, $verification->message);
  }

  public static function dataProviderDownloadFromLocalVerification(): \Iterator {
    yield 'no env checksum' => [NULL, FALSE, 'no checksum is known for'];
    yield 'matching env checksum' => ['ACTUAL', TRUE, 'checksum of VORTEX_INSTALLER_TEMPLATE_SHA256'];
    yield 'mismatching env checksum' => [str_repeat('b', 64), NULL, 'does not match the checksum of VORTEX_INSTALLER_TEMPLATE_SHA256'];
    yield 'invalid env checksum' => ['not-a-checksum', NULL, 'VORTEX_INSTALLER_TEMPLATE_SHA256 must be a SHA-256 checksum'];
  }

  protected function stubHttpClient(int $status_code = 200, string $body_content = 'mock content'): ClientInterface {
    $mock_client = $this->createStub(ClientInterface::class);
    $mock_response = $this->createStub(ResponseInterface::class);
    $mock_body = $this->createStub(StreamInterface::class);
    $mock_response->method('getBody')->willReturn($mock_body);
    $mock_body->method('getContents')->willReturn($body_content);
    $mock_response->method('getStatusCode')->willReturn($status_code);
    $mock_client->method('request')->willReturn($mock_response);
    return $mock_client;
  }

  protected function createMockArchiver(): MockObject {
    return $this->createMock(ArchiverInterface::class);
  }

  protected function createGitRepo(bool $with_composer_json = TRUE): string {
    $temp_repo_dir = self::$tmp . '/test_git_repo_' . uniqid();
    File::mkdir($temp_repo_dir);

    $runner = self::gitRunner($temp_repo_dir);
    $runner->run('git init', output: new NullOutput());
    $runner->run('git', args: ['config', 'user.email', 'test@example.com'], output: new NullOutput());
    $runner->run('git', args: ['config', 'user.name', 'Test User'], output: new NullOutput());

    File::dump($temp_repo_dir . '/test.txt', 'test content');
    $runner->run('git add .', output: new NullOutput());
    $runner->run('git', args: ['commit', '-m', 'Initial commit'], output: new NullOutput());

    // 'git init' names the first branch after the machine's
    // 'init.defaultBranch', so the tests that resolve 'main' pin it here.
    $runner->run('git', args: ['branch', '-M', 'main'], output: new NullOutput());

    if ($with_composer_json) {
      File::dump($temp_repo_dir . '/composer.json', '{}');
      $runner->run('git add composer.json', output: new NullOutput());
      $runner->run('git', args: ['commit', '-m', 'Add composer.json'], output: new NullOutput());
    }

    return $temp_repo_dir;
  }

  protected static function gitRunner(string $repo_dir): ProcessRunner {
    $runner = new ProcessRunner();
    $runner->getLogger()->disable();

    return $runner->setCwd($repo_dir);
  }

  protected function removeGitRepo(string $repo_dir): void {
    static::removeGitRepository($repo_dir);
  }

  protected function createMockArchiverWithExtract(): MockObject {
    $mock_archiver = $this->createMockArchiver();
    $mock_archiver->expects($this->once())->method('validate');
    $mock_archiver->expects($this->once())->method('extract')->willReturnCallback(function ($archive, string $dest): void {
      File::dump($dest . '/composer.json', '{}');
    });
    return $mock_archiver;
  }

  protected function stubFileDownloader(): Downloader {
    return $this->createStub(Downloader::class);
  }

}
