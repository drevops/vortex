<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Unit\Downloader;

use AlexSkrypnyk\File\File;
use DrevOps\VortexCustomizer\Downloader\Archiver;
use DrevOps\VortexCustomizer\Downloader\Artifact;
use DrevOps\VortexCustomizer\Downloader\ArchiverInterface;
use DrevOps\VortexCustomizer\Downloader\CommitFetcher;
use DrevOps\VortexCustomizer\Downloader\Downloader;
use DrevOps\VortexCustomizer\Downloader\RepositoryDownloader;
use DrevOps\VortexCustomizer\Downloader\TemplateVerification;
use DrevOps\VortexCustomizer\Tests\Unit\UnitTestCase;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\RequestException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

#[CoversClass(RepositoryDownloader::class)]
#[CoversClass(TemplateVerification::class)]
class RepositoryDownloaderTest extends UnitTestCase {

  public function testDownloadWithMockedArchiver(): void {
    $mock_http_client = $this->stubHttpClient();
    /** @var \PHPUnit\Framework\MockObject\MockObject&\DrevOps\VortexCustomizer\Downloader\ArchiverInterface $mock_archiver */
    $mock_archiver = $this->createMockArchiver();
    $mock_archiver->expects($this->once())->method('validate');
    $mock_archiver->expects($this->once())->method('extract');
    $mock_file_downloader = $this->stubFileDownloader();
    $destination = self::$tmp . '/destination';
    File::mkdir($destination);
    File::dump($destination . '/composer.json', '{}');
    $downloader = (new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader))->allowUnverified(RepositoryDownloader::BYPASS_ENV);
    $version = $downloader->download(Artifact::create('https://github.com/user/repo', 'HEAD'), $destination);
    $this->assertEquals('develop', $version);
  }

  public function testDownloadThrowsExceptionWhenComposerJsonMissing(): void {
    $mock_http_client = $this->createStub(ClientInterface::class);
    $mock_archiver = $this->createStub(ArchiverInterface::class);
    $mock_file_downloader = $this->stubFileDownloader();

    $destination = self::$tmp . '/destination';
    File::mkdir($destination);

    $downloader = (new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader))->allowUnverified(RepositoryDownloader::BYPASS_ENV);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('The downloaded repository does not contain a composer.json file.');

    $downloader->download(Artifact::create('https://github.com/user/repo', 'HEAD'), $destination);
  }

  public function testDownloadFromRemoteCallsArchiverCorrectly(): void {
    $mock_http_client = $this->createStub(ClientInterface::class);
    $mock_archiver = $this->createMock(ArchiverInterface::class);
    $mock_file_downloader = $this->stubFileDownloader();

    $mock_archiver->expects($this->once())->method('validate')->with($this->stringContains('vortex_archive_'));
    $archive_path = NULL;
    $mock_archiver->expects($this->once())->method('extract')->with($this->stringContains('vortex_archive_'), $this->anything(), TRUE)->willReturnCallback(function (string $archive) use (&$archive_path): void {
      $archive_path = $archive;
    });

    $destination = self::$tmp . '/destination';
    File::mkdir($destination);
    File::dump($destination . '/composer.json', '{}');

    $downloader = (new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader))->allowUnverified(RepositoryDownloader::BYPASS_ENV);
    $downloader->download(Artifact::create('https://github.com/user/repo', 'HEAD'), $destination);

    $this->assertIsString($archive_path);
    $this->assertDirectoryDoesNotExist(dirname($archive_path), 'The archive directory is removed after extraction.');
  }

  public function testDownloadArchiveCreatesTemporaryFile(): void {
    $mock_http_client = $this->createStub(ClientInterface::class);
    $mock_archiver = $this->createStub(ArchiverInterface::class);
    $mock_file_downloader = $this->stubFileDownloader();
    $destination = self::$tmp . '/destination';
    File::mkdir($destination);
    File::dump($destination . '/composer.json', '{}');
    $downloader = (new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader))->allowUnverified(RepositoryDownloader::BYPASS_ENV);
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
    $downloader = (new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader))->allowUnverified(RepositoryDownloader::BYPASS_ENV);
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Failed to download archive from');
    $downloader->download(Artifact::create('https://github.com/user/repo', 'HEAD'), $destination);
  }

  public function testDownloadArchiveHandlesRequestException(): void {
    $mock_http_client = $this->createStub(ClientInterface::class);
    $mock_archiver = $this->createStub(ArchiverInterface::class);
    $mock_file_downloader = $this->createStub(Downloader::class);
    $mock_file_downloader->method('download')->willThrowException(new \RuntimeException('Network error'));
    $destination = self::$tmp . '/destination';
    File::mkdir($destination);
    $downloader = (new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader))->allowUnverified(RepositoryDownloader::BYPASS_ENV);
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Failed to download archive from');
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

        // Only the API call uses httpClient now.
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

    $downloader = (new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader))->allowUnverified(RepositoryDownloader::BYPASS_ENV);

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
    $downloader = (new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader))->allowUnverified(RepositoryDownloader::BYPASS_ENV);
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

    $downloader = (new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader))->allowUnverified(RepositoryDownloader::BYPASS_ENV);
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

    $downloader = (new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader))->allowUnverified(RepositoryDownloader::BYPASS_ENV);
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

  #[DataProvider('dataProviderDownloadFromLocal')]
  public function testDownloadFromLocal(string $ref, string $expected_version): void {
    $temp_repo_dir = $this->createGitRepo();
    $destination = self::$tmp . '/dest_' . uniqid();
    File::mkdir($destination);

    // Handle the special case where we need to get the actual commit hash.
    if ($ref === 'COMMIT_HASH') {
      $output = shell_exec('git -C ' . escapeshellarg($temp_repo_dir) . ' rev-parse HEAD');
      $this->assertIsString($output, 'Failed to get commit hash from git repository');
      $commit_hash = trim($output);
      $this->assertNotEmpty($commit_hash, 'Git rev-parse returned empty output');
      $ref = substr($commit_hash, 0, 7);
      $expected_version = $ref;
    }

    /** @var \PHPUnit\Framework\MockObject\MockObject&\DrevOps\VortexCustomizer\Downloader\ArchiverInterface $mock_archiver */
    $mock_archiver = $this->createMockArchiverWithExtract();
    $downloader = new RepositoryDownloader(NULL, $mock_archiver);
    $version = $downloader->download(Artifact::create($temp_repo_dir, $ref), $destination);
    $this->assertEquals($expected_version, $version);
    $this->removeGitRepo($temp_repo_dir);
  }

  public function testArchiveFromLocalHandlesGitFailure(): void {
    $temp_repo_dir = self::$tmp . '/test_git_repo_' . uniqid();
    $temp_dest_dir = self::$tmp . '/test_dest_' . uniqid();
    File::mkdir($temp_repo_dir);
    File::mkdir($temp_dest_dir);
    $original_dir = (string) getcwd();
    chdir($temp_repo_dir);
    exec('git init 2>&1');
    exec('git config user.email "test@example.com" 2>&1');
    exec('git config user.name "Test User" 2>&1');
    File::dump($temp_repo_dir . '/test.txt', 'test content');
    exec('git add . 2>&1');
    exec('git commit -m "Initial commit" 2>&1');
    $downloader = new RepositoryDownloader();
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Reference "nonexistent-ref" not found in local repository');
    try {
      $downloader->download(Artifact::create($temp_repo_dir, 'nonexistent-ref'), $temp_dest_dir);
    }
    finally {
      chdir($original_dir);
    }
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
    // File downloader should receive the token in headers.
    $mock_file_downloader = $this->createMock(Downloader::class);
    $mock_file_downloader->expects($this->once())->method('download')->willReturnCallback(function ($url, $dest, array $headers): void {
      $this->assertArrayHasKey('Authorization', $headers);
      $this->assertEquals('Bearer test_token_12345', $headers['Authorization']);
    });
    $destination = self::$tmp . '/destination';
    File::mkdir($destination);
    File::dump($destination . '/composer.json', '{}');
    $downloader = (new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader))->allowUnverified(RepositoryDownloader::BYPASS_ENV);
    $version = $downloader->download(Artifact::create('https://github.com/user/repo', 'stable'), $destination);
    $this->assertEquals('v1.5.0', $version);
  }

  public function testDownloadArchiveWithGithubToken(): void {
    static::envSet('GITHUB_TOKEN', 'test_token_67890');
    $mock_http_client = $this->createStub(ClientInterface::class);
    $mock_archiver = $this->createStub(ArchiverInterface::class);
    // File downloader should receive the token in headers.
    $mock_file_downloader = $this->createMock(Downloader::class);
    $mock_file_downloader->expects($this->once())->method('download')->willReturnCallback(function ($url, $dest, array $headers): void {
      $this->assertArrayHasKey('Authorization', $headers);
      $this->assertEquals('Bearer test_token_67890', $headers['Authorization']);
    });
    $destination = self::$tmp . '/destination';
    File::mkdir($destination);
    File::dump($destination . '/composer.json', '{}');
    $downloader = (new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader))->allowUnverified(RepositoryDownloader::BYPASS_ENV);
    $version = $downloader->download(Artifact::create('https://github.com/user/repo', 'HEAD'), $destination);
    $this->assertEquals('develop', $version);
  }

  #[DataProvider('dataProviderGithubTokenWithheld')]
  public function testGithubTokenWithheld(string $repo): void {
    static::envSet('GITHUB_TOKEN', 'test_token_withheld');
    $mock_http_client = $this->createStub(ClientInterface::class);
    $mock_archiver = $this->createStub(ArchiverInterface::class);
    $mock_file_downloader = $this->createMock(Downloader::class);
    $mock_file_downloader->expects($this->once())->method('download')->willReturnCallback(function ($url, $dest, array $headers): void {
      $this->assertArrayNotHasKey('Authorization', $headers);
    });
    $destination = self::$tmp . '/destination';
    File::mkdir($destination);
    File::dump($destination . '/composer.json', '{}');
    $downloader = (new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader))->allowUnverified(RepositoryDownloader::BYPASS_ENV);
    $downloader->download(Artifact::create($repo, 'HEAD'), $destination);
  }

  /**
   * Data provider for testGithubTokenWithheld().
   *
   * @return \Iterator<string, array<int, string>>
   *   Test data.
   */
  public static function dataProviderGithubTokenWithheld(): \Iterator {
    yield 'other host' => ['https://gitlab.com/user/repo'];
    yield 'plain http github' => ['http://github.com/user/repo'];
    yield 'lookalike host' => ['https://github.com.example.com/user/repo'];
  }

  /**
   * Data provider for testDiscoverLatestReleaseRemote().
   *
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

  /**
   * Data provider for testDownloadWithNullDestination().
   *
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

  /**
   * Data provider for testDownloadFromLocal().
   *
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

  #[DataProvider('dataProviderDownloadVerification')]
  public function testDownloadVerification(string $repo, string $ref, ?string $release_prefix, array $releases, ?int $tag_status, ?array $tag_release, ?string $tag_commit, ?string $bypass, ?string $fetch_error, ?string $expected_version, ?string $expected_status, string $expected_message, ?string $expected_fetch, ?string $expected_archive_url): void {
    $http_client = $this->createStub(ClientInterface::class);
    $http_client->method('request')->willReturnCallback(function (string $method, string $url) use ($releases, $tag_status, $tag_release): ResponseInterface {
      $is_tag = str_contains($url, '/releases/tags/');
      $body = $this->createStub(StreamInterface::class);
      $body->method('getContents')->willReturn((string) json_encode($is_tag ? $tag_release : $releases));
      $response = $this->createStub(ResponseInterface::class);
      $response->method('getBody')->willReturn($body);
      $response->method('getStatusCode')->willReturn($is_tag ? (int) $tag_status : 200);

      return $response;
    });

    $fetched = [];
    $commit_fetcher = $this->createStub(CommitFetcher::class);
    $commit_fetcher->method('resolveTag')->willReturn($tag_commit);
    $commit_fetcher->method('fetch')->willReturnCallback(function (string $fetch_repo, string $commit) use (&$fetched, $fetch_error): string {
      if ($fetch_error !== NULL) {
        throw new \RuntimeException($fetch_error);
      }

      $fetched[] = $fetch_repo . '#' . $commit;
      $archive = self::$tmp . '/commit_' . uniqid() . '/archive.tar';
      File::dump($archive, 'archive');

      return $archive;
    });

    $downloaded = [];
    $file_downloader = $this->createStub(Downloader::class);
    $file_downloader->method('download')->willReturnCallback(function (string $url) use (&$downloaded): void {
      $downloaded[] = $url;
    });

    $archiver = $this->createStub(ArchiverInterface::class);
    $archiver->method('extract')->willReturnCallback(function (string $archive, string $dest): void {
      File::dump($dest . '/composer.json', '{}');
    });

    $destination = self::$tmp . '/destination';
    File::mkdir($destination);

    $downloader = (new RepositoryDownloader($http_client, $archiver, NULL, $file_downloader, $commit_fetcher))->allowUnverified($bypass);

    if ($expected_version === NULL) {
      try {
        $downloader->download(Artifact::create($repo, $ref), $destination, $release_prefix);
        $this->fail('The download did not stop.');
      }
      catch (\RuntimeException $runtime_exception) {
        $this->assertStringContainsString($expected_message, $runtime_exception->getMessage());
      }

      $this->assertFileDoesNotExist($destination . '/composer.json');
      $this->assertSame([], $downloaded);
      $this->assertNull($downloader->getVerification());

      return;
    }

    $version = $downloader->download(Artifact::create($repo, $ref), $destination, $release_prefix);

    $this->assertSame($expected_version, $version);
    $this->assertSame($expected_fetch === NULL ? [] : [$expected_fetch], $fetched);
    $this->assertSame($expected_archive_url === NULL ? [] : [$expected_archive_url], $downloaded);

    $verification = $downloader->getVerification();
    $this->assertInstanceOf(TemplateVerification::class, $verification);
    $this->assertSame($expected_status, $verification->status);
    $this->assertStringContainsString($expected_message, $verification->message);
  }

  public static function dataProviderDownloadVerification(): \Iterator {
    $sha = str_repeat('a', 40);
    $default = 'https://github.com/drevops/vortex.git';
    $fork = 'https://github.com/acme/vortex-fork.git';
    $immutable = ['tag_name' => '2.0.0', 'draft' => FALSE, 'immutable' => TRUE];
    $mutable = ['tag_name' => '2.0.0-alpha1', 'draft' => FALSE, 'immutable' => FALSE];
    $bypass = RepositoryDownloader::BYPASS_ENV;
    $stop = 'Pin a full 40-character commit ID in the URI, or pass --allow-unverified-template or set VORTEX_CUSTOMIZER_ALLOW_UNVERIFIED_TEMPLATE=1';

    yield 'stable, immutable release' => [$default, 'stable', '2.', [$immutable], NULL, NULL, $sha, NULL, NULL, '2.0.0', TemplateVerification::VERIFIED, 'commit ' . $sha . ', pinned by the immutable release 2.0.0', $default . '#' . $sha, NULL];
    yield 'stable, newest release not immutable' => [$default, 'stable', '2.', [$mutable], NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Unable to verify the template: release "2.0.0-alpha1" is not immutable, so its tag could have been moved after it was published. ' . $stop, NULL, NULL];
    yield 'stable, newest release not immutable, bypassed' => [$default, 'stable', '2.', [$mutable], NULL, NULL, NULL, $bypass, NULL, '2.0.0-alpha1', TemplateVerification::BYPASSED, 'Installing an unverified template because ' . $bypass . ' is set: release "2.0.0-alpha1" is not immutable', NULL, 'https://github.com/drevops/vortex/archive/2.0.0-alpha1.tar.gz'];
    yield 'stable, no release of the major' => [$default, 'stable', '3.', [$immutable], NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'the 3.x line has no release yet, so the "3.x" branch is installed and nothing pins its content', NULL, NULL];
    yield 'stable, no release of the major, bypassed' => [$default, 'stable', '3.', [$immutable], NULL, NULL, NULL, '--allow-unverified-template', NULL, '3.x', TemplateVerification::BYPASSED, 'because --allow-unverified-template is set: the 3.x line has no release yet', NULL, 'https://github.com/drevops/vortex/archive/3.x.tar.gz'];
    yield 'tag, immutable release' => [$default, '2.0.0', NULL, [], 200, $immutable, $sha, NULL, NULL, '2.0.0', TemplateVerification::VERIFIED, 'pinned by the immutable release 2.0.0', $default . '#' . $sha, NULL];
    yield 'tag, release not immutable' => [$default, '2.0.0-alpha1', NULL, [], 200, $mutable, NULL, NULL, NULL, NULL, NULL, 'release "2.0.0-alpha1" is not immutable', NULL, NULL];
    yield 'tag, draft release' => [$default, '2.1.0', NULL, [], 200, ['tag_name' => '2.1.0', 'draft' => TRUE, 'immutable' => FALSE], NULL, NULL, NULL, NULL, NULL, '"2.1.0" is not a published release, so nothing pins its content', NULL, NULL];
    yield 'tag without a release' => [$default, 'v0.1', NULL, [], 404, NULL, NULL, NULL, NULL, NULL, NULL, '"v0.1" is not a published release', NULL, NULL];
    yield 'branch' => [$default, '2.x', NULL, [], 404, NULL, NULL, NULL, NULL, NULL, NULL, '"2.x" is not a published release', NULL, NULL];
    yield 'branch, bypassed' => [$default, '2.x', NULL, [], 404, NULL, NULL, $bypass, NULL, '2.x', TemplateVerification::BYPASSED, '"2.x" is not a published release', NULL, 'https://github.com/drevops/vortex/archive/2.x.tar.gz'];
    yield 'short commit ID' => [$default, 'abcd123', NULL, [], 404, NULL, NULL, NULL, NULL, NULL, NULL, '"abcd123" is not a published release', NULL, NULL];
    yield 'HEAD' => [$default, 'HEAD', NULL, [], NULL, NULL, NULL, NULL, NULL, NULL, NULL, '"HEAD" is the tip of a branch, so nothing pins its content', NULL, NULL];
    yield 'HEAD, bypassed' => [$default, 'HEAD', NULL, [], NULL, NULL, NULL, $bypass, NULL, 'develop', TemplateVerification::BYPASSED, '"HEAD" is the tip of a branch', NULL, 'https://github.com/drevops/vortex/archive/HEAD.tar.gz'];
    yield 'full commit ID' => [$default, $sha, NULL, [], NULL, NULL, NULL, NULL, NULL, $sha, TemplateVerification::VERIFIED, 'pinned by the full commit ID in the URI', $default . '#' . $sha, NULL];
    yield 'full commit ID, uppercase' => [$default, strtoupper($sha), NULL, [], NULL, NULL, NULL, NULL, NULL, strtoupper($sha), TemplateVerification::VERIFIED, 'pinned by the full commit ID in the URI', $default . '#' . $sha, NULL];
    yield 'full commit ID, bypass not used' => [$default, $sha, NULL, [], NULL, NULL, NULL, $bypass, NULL, $sha, TemplateVerification::VERIFIED, 'pinned by the full commit ID', $default . '#' . $sha, NULL];
    yield 'fork, full commit ID' => [$fork, $sha, NULL, [], NULL, NULL, NULL, NULL, NULL, $sha, TemplateVerification::VERIFIED, 'pinned by the full commit ID', $fork . '#' . $sha, NULL];
    yield 'fork, immutable release' => [$fork, '2.0.0', NULL, [], 200, $immutable, $sha, NULL, NULL, '2.0.0', TemplateVerification::VERIFIED, 'pinned by the immutable release 2.0.0', $fork . '#' . $sha, NULL];
    yield 'another host, full commit ID' => ['https://gitlab.example.com/user/repo.git', $sha, NULL, [], NULL, NULL, NULL, NULL, NULL, $sha, TemplateVerification::VERIFIED, 'pinned by the full commit ID', 'https://gitlab.example.com/user/repo.git#' . $sha, NULL];
    yield 'another host, tag' => ['https://gitlab.example.com/user/repo.git', '1.0.0', NULL, [], NULL, NULL, NULL, NULL, NULL, NULL, NULL, '"https://gitlab.example.com/user/repo.git" is not a GitHub repository, so only a full 40-character commit ID can pin its content', NULL, NULL];
    yield 'immutable release without its tag' => [$default, '2.0.0', NULL, [], 200, $immutable, NULL, NULL, NULL, NULL, NULL, 'The immutable release "2.0.0" has no tag in "https://github.com/drevops/vortex.git".', NULL, NULL];
    yield 'release API error' => [$default, '2.0.0', NULL, [], 500, NULL, NULL, NULL, NULL, NULL, NULL, 'Unable to read the release "2.0.0" from "https://api.github.com/repos/drevops/vortex/releases/tags/2.0.0" (HTTP 500).', NULL, NULL];
    yield 'fetched commit mismatch, bypass ignored' => [$default, $sha, NULL, [], NULL, NULL, NULL, $bypass, 'The fetched commit bbbb does not match the expected commit.', NULL, NULL, 'The fetched commit bbbb does not match the expected commit.', NULL, NULL];
  }

  #[DataProvider('dataProviderAssertVerifiable')]
  public function testAssertVerifiable(string $repo, string $ref, ?string $release_prefix, array $releases, ?int $tag_status, ?array $tag_release, ?string $bypass, ?string $expected_message): void {
    $http_client = $this->createStub(ClientInterface::class);
    $http_client->method('request')->willReturnCallback(function (string $method, string $url) use ($releases, $tag_status, $tag_release): ResponseInterface {
      $is_tag = str_contains($url, '/releases/tags/');
      $body = $this->createStub(StreamInterface::class);
      $body->method('getContents')->willReturn((string) json_encode($is_tag ? $tag_release : $releases));
      $response = $this->createStub(ResponseInterface::class);
      $response->method('getBody')->willReturn($body);
      $response->method('getStatusCode')->willReturn($is_tag ? (int) $tag_status : 200);

      return $response;
    });

    $commit_fetcher = $this->createMock(CommitFetcher::class);
    $commit_fetcher->expects($this->never())->method('resolveTag');
    $commit_fetcher->expects($this->never())->method('fetch');

    $file_downloader = $this->createMock(Downloader::class);
    $file_downloader->expects($this->never())->method('download');

    $downloader = (new RepositoryDownloader($http_client, $this->createStub(ArchiverInterface::class), NULL, $file_downloader, $commit_fetcher))->allowUnverified($bypass);

    if ($expected_message !== NULL) {
      $this->expectException(\RuntimeException::class);
      $this->expectExceptionMessage($expected_message);
    }

    $downloader->assertVerifiable(Artifact::create($repo, $ref), $release_prefix);

    $this->assertNull($downloader->getVerification());
  }

  public static function dataProviderAssertVerifiable(): \Iterator {
    $sha = str_repeat('a', 40);
    $default = 'https://github.com/drevops/vortex.git';
    $immutable = ['tag_name' => '2.0.0', 'draft' => FALSE, 'immutable' => TRUE];
    $mutable = ['tag_name' => '2.0.0-alpha1', 'draft' => FALSE, 'immutable' => FALSE];
    $bypass = RepositoryDownloader::BYPASS_ENV;

    yield 'stable, immutable release' => [$default, 'stable', '2.', [$immutable], NULL, NULL, NULL, NULL];
    yield 'stable, newest release not immutable' => [$default, 'stable', '2.', [$mutable], NULL, NULL, NULL, 'Unable to verify the template: release "2.0.0-alpha1" is not immutable'];
    yield 'stable, no release of the major' => [$default, 'stable', '3.', [$immutable], NULL, NULL, NULL, 'Unable to verify the template: the 3.x line has no release yet'];
    yield 'stable, no release of the major, bypassed' => [$default, 'stable', '3.', [$immutable], NULL, NULL, $bypass, NULL];
    yield 'tag, immutable release' => [$default, '2.0.0', NULL, [], 200, $immutable, NULL, NULL];
    yield 'branch' => [$default, '2.x', NULL, [], 404, NULL, NULL, '"2.x" is not a published release'];
    yield 'HEAD' => [$default, 'HEAD', NULL, [], NULL, NULL, NULL, '"HEAD" is the tip of a branch'];
    yield 'full commit ID' => [$default, $sha, NULL, [], NULL, NULL, NULL, NULL];
    yield 'another host, tag' => ['https://gitlab.example.com/user/repo.git', '1.0.0', NULL, [], NULL, NULL, NULL, 'is not a GitHub repository'];
    yield 'local repository' => ['/path/to/vortex', 'HEAD', NULL, [], NULL, NULL, NULL, NULL];
  }

  public function testDownloadVerificationCommitIdSkipsArchiveCheck(): void {
    $sha = str_repeat('d', 40);
    $repo = 'https://gitlab.example.com/user/repo.git';

    $requested = [];
    $http_client = $this->createStub(ClientInterface::class);
    $http_client->method('request')->willReturnCallback(function (string $method, string $url) use (&$requested): ResponseInterface {
      $requested[] = $url;
      $response = $this->createStub(ResponseInterface::class);
      $response->method('getStatusCode')->willReturn(str_contains($url, '/archive/') ? 404 : 200);

      return $response;
    });

    $commit_fetcher = $this->createMock(CommitFetcher::class);
    $commit_fetcher->expects($this->once())->method('fetch')->with($repo, $sha)->willReturnCallback(function (): string {
      $archive = self::$tmp . '/commit_' . uniqid() . '/archive.tar';
      File::dump($archive, 'archive');

      return $archive;
    });

    $archiver = $this->createStub(ArchiverInterface::class);
    $archiver->method('extract')->willReturnCallback(function (string $archive, string $dest): void {
      File::dump($dest . '/composer.json', '{}');
    });

    $destination = self::$tmp . '/destination';
    File::mkdir($destination);

    $downloader = new RepositoryDownloader($http_client, $archiver, NULL, $this->stubFileDownloader(), $commit_fetcher);
    $downloader->validate(Artifact::create($repo, $sha));
    $downloader->download(Artifact::create($repo, $sha), $destination);

    $this->assertSame(TemplateVerification::VERIFIED, $downloader->getVerification()?->status);
    $this->assertSame(['https://gitlab.example.com/user/repo', 'https://gitlab.example.com/user/repo'], $requested);
  }

  public function testDownloadVerificationReleaseApiNetworkError(): void {
    $http_client = $this->createStub(ClientInterface::class);
    $http_client->method('request')->willReturnCallback(function (string $method, string $url): ResponseInterface {
      if (str_contains($url, '/releases/tags/')) {
        throw new RequestException('Network error', $this->createStub(RequestInterface::class));
      }

      $response = $this->createStub(ResponseInterface::class);
      $response->method('getStatusCode')->willReturn(200);

      return $response;
    });
    $destination = self::$tmp . '/destination';
    File::mkdir($destination);

    $downloader = new RepositoryDownloader($http_client, $this->createStub(ArchiverInterface::class), NULL, $this->stubFileDownloader(), $this->createStub(CommitFetcher::class));

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Unable to read the release "2.0.0" from "https://api.github.com/repos/drevops/vortex/releases/tags/2.0.0": Network error.');
    $downloader->download(Artifact::create(RepositoryDownloader::DEFAULT_REPO, '2.0.0'), $destination);
  }

  public function testDownloadVerificationReleaseApiSendsGithubToken(): void {
    static::envSet('GITHUB_TOKEN', 'test_token_12345');

    $authorization = [];
    $http_client = $this->createStub(ClientInterface::class);
    $http_client->method('request')->willReturnCallback(function (string $method, string $url, array $options) use (&$authorization): ResponseInterface {
      if (str_contains($url, '/releases/tags/')) {
        $authorization[] = $options['headers']['Authorization'] ?? NULL;
      }

      $response = $this->createStub(ResponseInterface::class);
      $response->method('getStatusCode')->willReturn(str_contains($url, '/releases/tags/') ? 404 : 200);

      return $response;
    });
    $destination = self::$tmp . '/destination';
    File::mkdir($destination);

    $downloader = new RepositoryDownloader($http_client, $this->createStub(ArchiverInterface::class), NULL, $this->stubFileDownloader(), $this->createStub(CommitFetcher::class));

    try {
      $downloader->download(Artifact::create(RepositoryDownloader::DEFAULT_REPO, '2.0.0'), $destination);
      $this->fail('The download did not stop.');
    }
    catch (\RuntimeException $runtime_exception) {
      $this->assertStringContainsString('"2.0.0" is not a published release', $runtime_exception->getMessage());
    }

    $this->assertSame(['Bearer test_token_12345'], $authorization);
  }

  public function testDownloadWithoutVerification(): void {
    $release_json = (string) json_encode([['tag_name' => '2.0.0-alpha1', 'draft' => FALSE, 'immutable' => FALSE]]);
    $destination = self::$tmp . '/destination';
    File::mkdir($destination);
    File::dump($destination . '/composer.json', '{}');
    $commit_fetcher = $this->createMock(CommitFetcher::class);
    $commit_fetcher->expects($this->never())->method('fetch');

    $downloader = new RepositoryDownloader($this->stubHttpClient(200, $release_json), $this->createStub(ArchiverInterface::class), NULL, $this->stubFileDownloader(), $commit_fetcher);
    $version = $downloader->download(Artifact::create(RepositoryDownloader::DEFAULT_REPO, 'stable'), $destination, '2.', verify: FALSE);

    $this->assertSame('2.0.0-alpha1', $version);
    $this->assertNull($downloader->getVerification());
  }

  public function testDownloadFromLocalIsNotVerified(): void {
    $repo = $this->createGitRepo();
    $destination = self::$tmp . '/local_destination_' . uniqid();
    File::mkdir($destination);

    $downloader = new RepositoryDownloader(NULL, new Archiver());
    $downloader->download(Artifact::create($repo, 'HEAD'), $destination);
    $this->removeGitRepo($repo);

    $verification = $downloader->getVerification();
    $this->assertInstanceOf(TemplateVerification::class, $verification);
    $this->assertSame(TemplateVerification::LOCAL, $verification->status);
    $this->assertSame('local repository', $verification->label());
    $this->assertStringContainsString(sprintf('The template comes from the local repository "%s"', $repo), $verification->message);
  }

  public function testDownloadFromLocalWithoutVerification(): void {
    $repo = $this->createGitRepo();
    $destination = self::$tmp . '/local_destination_' . uniqid();
    File::mkdir($destination);

    $downloader = new RepositoryDownloader(NULL, new Archiver());
    $downloader->download(Artifact::create($repo, 'HEAD'), $destination, verify: FALSE);
    $this->removeGitRepo($repo);

    $this->assertNull($downloader->getVerification());
  }

  #[DataProvider('dataProviderVerificationLabel')]
  public function testVerificationLabel(TemplateVerification $verification, string $expected): void {
    $this->assertSame($expected, $verification->label());
  }

  public static function dataProviderVerificationLabel(): \Iterator {
    yield 'verified' => [TemplateVerification::verified(str_repeat('c', 40), 'the full commit ID in the URI'), 'commit ccccccc verified'];
    yield 'local' => [TemplateVerification::local('/path'), 'local repository'];
    yield 'bypassed' => [TemplateVerification::bypassed('reason', RepositoryDownloader::BYPASS_ENV), 'not verified'];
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

  protected function createGitRepo(): string {
    $temp_repo_dir = self::$tmp . '/test_git_repo_' . uniqid();
    File::mkdir($temp_repo_dir);
    $original_dir = (string) getcwd();
    chdir($temp_repo_dir);
    exec('git init 2>&1');
    exec('git config user.email "test@example.com" 2>&1');
    exec('git config user.name "Test User" 2>&1');
    File::dump($temp_repo_dir . '/test.txt', 'test content');
    exec('git add . 2>&1');
    exec('git commit -m "Initial commit" 2>&1');
    File::dump($temp_repo_dir . '/composer.json', '{}');
    exec('git add composer.json 2>&1');
    exec('git commit -m "Add composer.json" 2>&1');
    chdir($original_dir);
    return $temp_repo_dir;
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

  public function testValidateRemoteRepositoryExistsWithNotFoundError(): void {
    $mock_http_client = $this->createStub(ClientInterface::class);
    $mock_response = $this->createStub(ResponseInterface::class);
    $mock_response->method('getStatusCode')->willReturn(404);
    $mock_http_client->method('request')->willReturn($mock_response);
    $destination = self::$tmp . '/destination_' . uniqid();
    File::mkdir($destination);
    $downloader = (new RepositoryDownloader($mock_http_client))->allowUnverified(RepositoryDownloader::BYPASS_ENV);
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Repository not found or not accessible: "https://github.com/user/nonexistent" (HTTP 404)');
    $downloader->download(Artifact::create('https://github.com/user/nonexistent', '1.0.0'), $destination);
  }

  public function testValidateRemoteRefExistsWithNotFoundError(): void {
    $mock_http_client = $this->createStub(ClientInterface::class);
    $repo_response = $this->createStub(ResponseInterface::class);
    $repo_response->method('getStatusCode')->willReturn(200);
    $ref_response = $this->createStub(ResponseInterface::class);
    $ref_response->method('getStatusCode')->willReturn(404);
    $mock_http_client->method('request')->willReturnCallback(function ($method, $url) use ($repo_response, $ref_response): ResponseInterface {
      if (str_contains($url, '/archive/')) {
        return $ref_response;
      }
      return $repo_response;
    });
    $destination = self::$tmp . '/destination_' . uniqid();
    File::mkdir($destination);
    $downloader = (new RepositoryDownloader($mock_http_client))->allowUnverified(RepositoryDownloader::BYPASS_ENV);
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Reference "nonexistent-tag" not found in repository "https://github.com/user/repo"');
    $downloader->download(Artifact::create('https://github.com/user/repo', 'nonexistent-tag'), $destination);
  }

  public function testValidateLocalRepositoryExistsWithNonexistentPath(): void {
    $nonexistent_path = self::$tmp . '/nonexistent_repo_' . uniqid();
    $destination = self::$tmp . '/destination_' . uniqid();
    File::mkdir($destination);
    $downloader = new RepositoryDownloader();
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage(sprintf('Local repository path does not exist: "%s"', $nonexistent_path));
    $downloader->download(Artifact::create($nonexistent_path, 'main'), $destination);
  }

  public function testValidateLocalRepositoryExistsWithNonGitDirectory(): void {
    $non_git_path = self::$tmp . '/non_git_dir_' . uniqid();
    File::mkdir($non_git_path);
    $destination = self::$tmp . '/destination_' . uniqid();
    File::mkdir($destination);
    $downloader = new RepositoryDownloader();
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage(sprintf('Path is not a git repository: "%s"', $non_git_path));
    $downloader->download(Artifact::create($non_git_path, 'main'), $destination);
  }

  public function testValidateRemoteRepositoryExistsWithRequestException(): void {
    $mock_http_client = $this->createStub(ClientInterface::class);
    $mock_http_client->method('request')->willThrowException(new RequestException('Connection timeout', $this->createStub(RequestInterface::class)));
    $destination = self::$tmp . '/destination_' . uniqid();
    File::mkdir($destination);
    $downloader = (new RepositoryDownloader($mock_http_client))->allowUnverified(RepositoryDownloader::BYPASS_ENV);
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Unable to access repository: "https://github.com/user/repo" - Connection timeout');
    $downloader->download(Artifact::create('https://github.com/user/repo', '1.0.0'), $destination);
  }

  public function testValidateRemoteRefExistsWithRequestException(): void {
    $mock_http_client = $this->createStub(ClientInterface::class);
    $repo_response = $this->createStub(ResponseInterface::class);
    $repo_response->method('getStatusCode')->willReturn(200);
    $mock_http_client->method('request')->willReturnCallback(function ($method, $url) use ($repo_response): ResponseInterface {
      if (str_contains($url, '/archive/')) {
        throw new RequestException('Network error', $this->createStub(RequestInterface::class));
      }
      return $repo_response;
    });
    $destination = self::$tmp . '/destination_' . uniqid();
    File::mkdir($destination);
    $downloader = (new RepositoryDownloader($mock_http_client))->allowUnverified(RepositoryDownloader::BYPASS_ENV);
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Unable to verify reference "test-tag" in repository "https://github.com/user/repo" - Network error');
    $downloader->download(Artifact::create('https://github.com/user/repo', 'test-tag'), $destination);
  }

  public function testValidateRemoteArtifactWithStableRef(): void {
    $mock_http_client = $this->createStub(ClientInterface::class);
    $mock_response = $this->createStub(ResponseInterface::class);
    $mock_response->method('getStatusCode')->willReturn(200);
    $mock_http_client->method('request')->willReturn($mock_response);
    $downloader = new RepositoryDownloader($mock_http_client);
    $artifact = Artifact::create('https://github.com/user/repo', 'stable');
    $downloader->validate($artifact);
    $this->expectNotToPerformAssertions();
  }

  public function testValidateRemoteArtifactWithCustomRef(): void {
    $mock_http_client = $this->createStub(ClientInterface::class);
    $mock_response = $this->createStub(ResponseInterface::class);
    $mock_response->method('getStatusCode')->willReturn(200);
    $mock_http_client->method('request')->willReturn($mock_response);
    $downloader = new RepositoryDownloader($mock_http_client);
    $artifact = Artifact::create('https://github.com/user/repo', 'v1.0.0');
    $downloader->validate($artifact);
    $this->expectNotToPerformAssertions();
  }

  public function testValidateLocalArtifactWithHeadRef(): void {
    $temp_repo_dir = $this->createGitRepo();
    $downloader = new RepositoryDownloader();
    $artifact = Artifact::create($temp_repo_dir, 'HEAD');
    $downloader->validate($artifact);
    $this->expectNotToPerformAssertions();
    $this->removeGitRepo($temp_repo_dir);
  }

  public function testValidateLocalArtifactWithCustomRef(): void {
    $temp_repo_dir = $this->createGitRepo();
    $downloader = new RepositoryDownloader();
    $artifact = Artifact::create($temp_repo_dir, 'main');
    $downloader->validate($artifact);
    $this->expectNotToPerformAssertions();
    $this->removeGitRepo($temp_repo_dir);
  }

}
