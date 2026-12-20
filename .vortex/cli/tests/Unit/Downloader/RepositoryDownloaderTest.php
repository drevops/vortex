<?php

declare(strict_types=1);

namespace DrevOps\VortexCli\Tests\Unit\Downloader;

use AlexSkrypnyk\File\File;
use DrevOps\VortexCli\Downloader\Artifact;
use DrevOps\VortexCli\Downloader\ArchiverInterface;
use DrevOps\VortexCli\Downloader\Downloader;
use DrevOps\VortexCli\Downloader\RepositoryDownloader;
use DrevOps\VortexCli\Tests\Unit\UnitTestCase;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\RequestException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

#[CoversClass(RepositoryDownloader::class)]
class RepositoryDownloaderTest extends UnitTestCase {

  public function testDownloadWithMockedArchiver(): void {
    $mock_http_client = $this->stubHttpClient();
    /** @var \PHPUnit\Framework\MockObject\MockObject&\DrevOps\VortexCli\Downloader\ArchiverInterface $mock_archiver */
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
    $archive_path = NULL;
    $mock_archiver->expects($this->once())->method('extract')->with($this->stringContains('vortex_archive_'), $this->anything(), TRUE)->willReturnCallback(function (string $archive) use (&$archive_path): void {
      $archive_path = $archive;
    });

    $destination = self::$tmp . '/destination';
    File::mkdir($destination);
    File::dump($destination . '/composer.json', '{}');

    $downloader = new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader);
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
    $downloader = new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader);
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

    /** @var \PHPUnit\Framework\MockObject\MockObject&\DrevOps\VortexCli\Downloader\ArchiverInterface $mock_archiver */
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
    $downloader = new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader);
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
    $downloader = new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader);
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
    $downloader = new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader);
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
    $downloader = new RepositoryDownloader($mock_http_client);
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
    $downloader = new RepositoryDownloader($mock_http_client);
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
    $downloader = new RepositoryDownloader($mock_http_client);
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
    $downloader = new RepositoryDownloader($mock_http_client);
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
