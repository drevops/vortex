<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Unit\Downloader;

use DrevOps\VortexInstaller\Utils\File;
use DrevOps\VortexInstaller\Downloader\Archiver;
use DrevOps\VortexInstaller\Downloader\ArchiverInterface;
use DrevOps\VortexInstaller\Downloader\Artifact;
use DrevOps\VortexInstaller\Downloader\CommitFetcher;
use DrevOps\VortexInstaller\Downloader\Downloader;
use DrevOps\VortexInstaller\Downloader\RepositoryDownloader;
use DrevOps\VortexInstaller\Downloader\TemplatePackage;
use DrevOps\VortexInstaller\Downloader\TemplateVerification;
use DrevOps\VortexInstaller\Downloader\TemplateVerificationException;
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
    $downloader = (new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader, templatePackage: $this->createStub(TemplatePackage::class)))->allowUnverified(RepositoryDownloader::BYPASS_ENV);
    $version = $downloader->download(Artifact::create('https://github.com/user/repo', 'HEAD'), $destination);
    $this->assertEquals('develop', $version);
  }

  public function testDownloadThrowsExceptionWhenComposerJsonMissing(): void {
    $mock_http_client = $this->createStub(ClientInterface::class);
    $mock_archiver = $this->createStub(ArchiverInterface::class);
    $mock_file_downloader = $this->stubFileDownloader();

    $destination = self::$tmp . '/destination';
    File::mkdir($destination);

    $downloader = (new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader, templatePackage: $this->createStub(TemplatePackage::class)))->allowUnverified(RepositoryDownloader::BYPASS_ENV);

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

    $downloader = (new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader, templatePackage: $this->createStub(TemplatePackage::class)))->allowUnverified(RepositoryDownloader::BYPASS_ENV);
    $downloader->download(Artifact::create('https://github.com/user/repo', 'HEAD'), $destination);
  }

  public function testDownloadArchiveCreatesTemporaryFile(): void {
    $mock_http_client = $this->createStub(ClientInterface::class);
    $mock_archiver = $this->createStub(ArchiverInterface::class);
    $mock_file_downloader = $this->stubFileDownloader();
    $destination = self::$tmp . '/destination';
    File::mkdir($destination);
    File::dump($destination . '/composer.json', '{}');
    $downloader = (new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader, templatePackage: $this->createStub(TemplatePackage::class)))->allowUnverified(RepositoryDownloader::BYPASS_ENV);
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
    $downloader = (new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader, templatePackage: $this->createStub(TemplatePackage::class)))->allowUnverified(RepositoryDownloader::BYPASS_ENV);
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
    $downloader = (new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader, templatePackage: $this->createStub(TemplatePackage::class)))->allowUnverified(RepositoryDownloader::BYPASS_ENV);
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

    $downloader = (new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader, templatePackage: $this->createStub(TemplatePackage::class)))->allowUnverified(RepositoryDownloader::BYPASS_ENV);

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
    $downloader = (new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader, templatePackage: $this->createStub(TemplatePackage::class)))->allowUnverified(RepositoryDownloader::BYPASS_ENV);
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

    $downloader = (new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader, templatePackage: $this->createStub(TemplatePackage::class)))->allowUnverified(RepositoryDownloader::BYPASS_ENV);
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

    $downloader = (new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader, templatePackage: $this->createStub(TemplatePackage::class)))->allowUnverified(RepositoryDownloader::BYPASS_ENV);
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
    static::envSet('VORTEX_INSTALLER_GITHUB_TOKEN', 'test_token_12345');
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
    $downloader = (new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader, templatePackage: $this->createStub(TemplatePackage::class)))->allowUnverified(RepositoryDownloader::BYPASS_ENV);
    $version = $downloader->download(Artifact::create('https://github.com/user/repo', 'stable'), $destination);
    $this->assertEquals('v1.5.0', $version);
  }

  public function testDownloadArchiveWithGithubToken(): void {
    static::envSet('VORTEX_INSTALLER_GITHUB_TOKEN', 'test_token_67890');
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
    $downloader = (new RepositoryDownloader($mock_http_client, $mock_archiver, NULL, $mock_file_downloader, templatePackage: $this->createStub(TemplatePackage::class)))->allowUnverified(RepositoryDownloader::BYPASS_ENV);
    $version = $downloader->download(Artifact::create('https://github.com/user/repo', 'HEAD'), $destination);
    $this->assertEquals('develop', $version);
  }

  #[DataProvider('dataProviderRequestHeaders')]
  public function testRequestHeaders(string $url, ?string $token, bool $expect_authorization): void {
    if ($token !== NULL) {
      static::envSet('VORTEX_INSTALLER_GITHUB_TOKEN', $token);
    }
    else {
      static::envUnset('VORTEX_INSTALLER_GITHUB_TOKEN');
      static::envSet('GITHUB_TOKEN', 'generic');
    }

    $headers = static::callProtectedMethod(RepositoryDownloader::class, 'requestHeaders', [$url, ['Accept' => 'application/json']]);

    $expected = ['Accept' => 'application/json', 'User-Agent' => 'Vortex-Installer'];
    if ($expect_authorization) {
      $expected['Authorization'] = 'Bearer secret';
    }
    $this->assertSame($expected, $headers);
  }

  public static function dataProviderRequestHeaders(): \Iterator {
    yield 'GitHub repository with a token' => ['https://github.com/drevops/vortex.git', 'secret', TRUE];
    yield 'GitHub API with a token' => ['https://api.github.com/repos/drevops/vortex/releases', 'secret', TRUE];
    yield 'GitHub archive host with a token' => ['https://codeload.github.com/drevops/vortex/tar.gz/main', 'secret', TRUE];
    yield 'GitHub host in upper case with a token' => ['HTTPS://GitHub.com/drevops/vortex.git', 'secret', TRUE];
    yield 'GitHub without a token' => ['https://github.com/drevops/vortex.git', NULL, FALSE];
    yield 'another host with a token' => ['https://gitlab.example.com/user/repo.git', 'secret', FALSE];
    yield 'GitHub lookalike host with a token' => ['https://github.com.example.com/user/repo.git', 'secret', FALSE];
    yield 'GitHub subdomain lookalike with a token' => ['https://evilgithub.com/user/repo.git', 'secret', FALSE];
    yield 'userinfo before another host with a token' => ['https://github.com@example.com/user/repo.git', 'secret', FALSE];
    yield 'plain HTTP GitHub with a token' => ['http://github.com/drevops/vortex.git', 'secret', FALSE];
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

    $downloader = (new RepositoryDownloader($http_client, templatePackage: $this->createStub(TemplatePackage::class)))->allowUnverified(RepositoryDownloader::BYPASS_ENV);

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

  #[DataProvider('dataProviderValidateRemoteRepositoryUrl')]
  public function testValidateRemoteRepositoryUrl(string $repo, ?string $token, string $expected_url): void {
    if ($token !== NULL) {
      static::envSet('VORTEX_INSTALLER_GITHUB_TOKEN', $token);
    }
    else {
      static::envUnset('VORTEX_INSTALLER_GITHUB_TOKEN');
    }

    $response = $this->createStub(ResponseInterface::class);
    $response->method('getStatusCode')->willReturn(200);
    $http_client = $this->createMock(ClientInterface::class);
    $http_client->expects($this->once())->method('request')->with('HEAD', $expected_url)->willReturn($response);

    (new RepositoryDownloader($http_client))->validate(Artifact::create($repo, 'stable'));
  }

  public static function dataProviderValidateRemoteRepositoryUrl(): \Iterator {
    yield 'GitHub with a token' => ['https://github.com/user/repo', 'secret', 'https://api.github.com/repos/user/repo'];
    yield 'GitHub with a git suffix and a token' => ['https://github.com/user/repo.git', 'secret', 'https://api.github.com/repos/user/repo'];
    yield 'GitHub without a token' => ['https://github.com/user/repo', NULL, 'https://github.com/user/repo'];
    yield 'another host with a token' => ['https://gitlab.example.com/user/repo', 'secret', 'https://gitlab.example.com/user/repo'];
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
  public function testDownloadVerification(string $repo, string $ref, ?string $release_prefix, array $releases, ?int $tag_status, ?array $tag_release, ?string $tag_commit, ?string $bypass, ?string $fetch_error, ?string $expected_version, ?string $expected_status, string $expected_message, ?string $expected_fetch, ?string $expected_archive_url, int $commit_status = 422, ?array $commit_record = NULL): void {
    $http_client = $this->createStub(ClientInterface::class);
    $http_client->method('request')->willReturnCallback(function (string $method, string $url) use ($releases, $tag_status, $tag_release, $commit_status, $commit_record): ResponseInterface {
      $is_tag = str_contains($url, '/releases/tags/');
      $is_commit = str_contains($url, '/commits/');
      $body = $this->createStub(StreamInterface::class);
      $body->method('getContents')->willReturn((string) json_encode($is_commit ? $commit_record : ($is_tag ? $tag_release : $releases)));
      $response = $this->createStub(ResponseInterface::class);
      $response->method('getBody')->willReturn($body);
      $response->method('getStatusCode')->willReturn($is_commit ? $commit_status : ($is_tag ? (int) $tag_status : 200));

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

    $downloader = (new RepositoryDownloader($http_client, $archiver, NULL, $file_downloader, $commit_fetcher, $this->createStub(TemplatePackage::class)))->allowUnverified($bypass);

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
    $immutable = ['tag_name' => '1.43.0', 'draft' => FALSE, 'immutable' => TRUE];
    $mutable = ['tag_name' => '1.42.0', 'draft' => FALSE, 'immutable' => FALSE];
    $bypass = RepositoryDownloader::BYPASS_ENV;
    $unsigned = 'The template is not signed: it comes from commit ' . $sha . ', not from a published release.';
    $stop = 'Pin a full 40-character commit ID in the URI, or pass --allow-unverified-template or set VORTEX_INSTALLER_ALLOW_UNVERIFIED_TEMPLATE=1';

    yield 'fork, stable, immutable release' => [$fork, 'stable', '1.', [$immutable], NULL, NULL, $sha, NULL, NULL, '1.43.0', TemplateVerification::VERIFIED, 'commit ' . $sha . ', pinned by the immutable release 1.43.0', $fork . '#' . $sha, NULL];
    yield 'stable, newest release not immutable' => [$default, 'stable', '1.', [$mutable], NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Unable to verify the template: release "1.42.0" is not immutable, so its tag could have been moved after it was published. ' . $stop, NULL, NULL];
    yield 'stable, newest release not immutable, bypassed' => [$default, 'stable', '1.', [$mutable], NULL, NULL, NULL, $bypass, NULL, '1.42.0', TemplateVerification::BYPASSED, 'Installing an unverified template because ' . $bypass . ' is set: release "1.42.0" is not immutable', NULL, 'https://github.com/drevops/vortex/archive/1.42.0.tar.gz'];
    yield 'stable, no release of the major' => [$default, 'stable', '2.', [$immutable], NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'the 2.x line has no release yet, so the "2.x" branch is installed and nothing pins its content', NULL, NULL];
    yield 'stable, no release of the major, bypassed' => [$default, 'stable', '2.', [$immutable], NULL, NULL, NULL, '--allow-unverified-template', NULL, '2.x', TemplateVerification::BYPASSED, 'because --allow-unverified-template is set: the 2.x line has no release yet', NULL, 'https://github.com/drevops/vortex/archive/2.x.tar.gz'];
    yield 'tag, release not immutable' => [$default, '1.42.0', NULL, [], 200, $mutable, NULL, NULL, NULL, NULL, NULL, 'release "1.42.0" is not immutable', NULL, NULL];
    yield 'tag, draft release' => [$default, '1.44.0', NULL, [], 200, ['tag_name' => '1.44.0', 'draft' => TRUE, 'immutable' => FALSE], NULL, NULL, NULL, NULL, NULL, '"1.44.0" is not a published release, so nothing pins its content', NULL, NULL];
    yield 'tag without a release' => [$default, 'v0.1', NULL, [], 404, NULL, NULL, NULL, NULL, NULL, NULL, '"v0.1" is not a published release', NULL, NULL];
    yield 'branch' => [$default, 'main', NULL, [], 404, NULL, NULL, NULL, NULL, NULL, NULL, '"main" is not a published release', NULL, NULL];
    yield 'branch, bypassed' => [$default, 'main', NULL, [], 404, NULL, NULL, $bypass, NULL, 'main', TemplateVerification::BYPASSED, '"main" is not a published release', NULL, 'https://github.com/drevops/vortex/archive/main.tar.gz'];
    yield 'short commit ID' => [$default, 'aaaaaaa', NULL, [], 404, NULL, NULL, NULL, NULL, 'aaaaaaa', TemplateVerification::UNSIGNED, $unsigned, $default . '#' . $sha, NULL, 200, ['sha' => $sha]];
    yield 'short commit ID, uppercase' => [$default, 'AAAAAAAAA', NULL, [], 404, NULL, NULL, NULL, NULL, 'AAAAAAAAA', TemplateVerification::UNSIGNED, $unsigned, $default . '#' . $sha, NULL, 200, ['sha' => $sha]];
    yield 'short commit ID, bypass not used' => [$default, 'aaaaaaa', NULL, [], 404, NULL, NULL, $bypass, NULL, 'aaaaaaa', TemplateVerification::UNSIGNED, $unsigned, $default . '#' . $sha, NULL, 200, ['sha' => $sha]];
    yield 'fork, short commit ID' => [$fork, 'aaaaaaa', NULL, [], 404, NULL, NULL, NULL, NULL, 'aaaaaaa', TemplateVerification::UNSIGNED, $unsigned, $fork . '#' . $sha, NULL, 200, ['sha' => $sha]];
    yield 'another host, short commit ID' => ['https://gitlab.example.com/user/repo.git', 'aaaaaaa', NULL, [], NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'so only a full 40-character commit ID can pin its content', NULL, NULL];
    yield 'unknown short commit ID' => [$default, 'abcd123', NULL, [], 404, NULL, NULL, NULL, NULL, NULL, NULL, '"abcd123" is not a published release', NULL, NULL];
    yield 'commit API error' => [$default, 'abcd123', NULL, [], 404, NULL, NULL, NULL, NULL, NULL, NULL, 'Unable to read the commit "abcd123" from "https://api.github.com/repos/drevops/vortex/commits/abcd123?per_page=1" (HTTP 403).', NULL, NULL, 403];
    yield 'commit API answer without a commit' => [$default, 'abcd123', NULL, [], 404, NULL, NULL, NULL, NULL, NULL, NULL, '"abcd123" is not a published release', NULL, NULL, 200, []];
    yield 'branch with a hexadecimal name' => [$default, 'deadbeef', NULL, [], 404, NULL, NULL, NULL, NULL, NULL, NULL, '"deadbeef" is not a published release', NULL, NULL, 200, ['sha' => $sha]];
    yield 'fork, tag with a hexadecimal name, immutable release' => [$fork, '20261231', NULL, [], 200, ['tag_name' => '20261231', 'draft' => FALSE, 'immutable' => TRUE], $sha, NULL, NULL, '20261231', TemplateVerification::VERIFIED, 'pinned by the immutable release 20261231', $fork . '#' . $sha, NULL, 200, ['sha' => $sha]];
    yield 'HEAD' => [$default, 'HEAD', NULL, [], NULL, NULL, NULL, NULL, NULL, NULL, NULL, '"HEAD" is the tip of a branch, so nothing pins its content', NULL, NULL];
    yield 'HEAD, bypassed' => [$default, 'HEAD', NULL, [], NULL, NULL, NULL, $bypass, NULL, 'develop', TemplateVerification::BYPASSED, '"HEAD" is the tip of a branch', NULL, 'https://github.com/drevops/vortex/archive/HEAD.tar.gz'];
    yield 'full commit ID' => [$default, $sha, NULL, [], NULL, NULL, NULL, NULL, NULL, $sha, TemplateVerification::UNSIGNED, $unsigned, $default . '#' . $sha, NULL];
    yield 'full commit ID, uppercase' => [$default, strtoupper($sha), NULL, [], NULL, NULL, NULL, NULL, NULL, strtoupper($sha), TemplateVerification::UNSIGNED, $unsigned, $default . '#' . $sha, NULL];
    yield 'full commit ID, bypass not used' => [$default, $sha, NULL, [], NULL, NULL, NULL, $bypass, NULL, $sha, TemplateVerification::UNSIGNED, $unsigned, $default . '#' . $sha, NULL];
    yield 'fork, full commit ID' => [$fork, $sha, NULL, [], NULL, NULL, NULL, NULL, NULL, $sha, TemplateVerification::UNSIGNED, $unsigned, $fork . '#' . $sha, NULL];
    yield 'fork, immutable release' => [$fork, '2.0.0', NULL, [], 200, ['tag_name' => '2.0.0', 'draft' => FALSE, 'immutable' => TRUE], $sha, NULL, NULL, '2.0.0', TemplateVerification::VERIFIED, 'pinned by the immutable release 2.0.0', $fork . '#' . $sha, NULL];
    yield 'another host, full commit ID' => ['https://gitlab.example.com/user/repo.git', $sha, NULL, [], NULL, NULL, NULL, NULL, NULL, $sha, TemplateVerification::UNSIGNED, $unsigned, 'https://gitlab.example.com/user/repo.git#' . $sha, NULL];
    yield 'another host, tag' => ['https://gitlab.example.com/user/repo.git', '1.0.0', NULL, [], NULL, NULL, NULL, NULL, NULL, NULL, NULL, '"https://gitlab.example.com/user/repo.git" is not a GitHub repository, so only a full 40-character commit ID can pin its content', NULL, NULL];
    yield 'immutable release without its tag' => [$fork, '1.43.0', NULL, [], 200, $immutable, NULL, NULL, NULL, NULL, NULL, 'The immutable release "1.43.0" has no tag in "https://github.com/acme/vortex-fork.git".', NULL, NULL];
    yield 'release API error' => [$default, '1.43.0', NULL, [], 500, NULL, NULL, NULL, NULL, NULL, NULL, 'Unable to read the release "1.43.0" from "https://api.github.com/repos/drevops/vortex/releases/tags/1.43.0" (HTTP 500).', NULL, NULL];
    yield 'fetched commit mismatch, bypass ignored' => [$default, $sha, NULL, [], NULL, NULL, NULL, $bypass, 'The fetched commit bbbb does not match the expected commit.', NULL, NULL, 'The fetched commit bbbb does not match the expected commit.', NULL, NULL];
  }

  #[DataProvider('dataProviderDownloadVerificationCommitIdSkipsArchiveCheck')]
  public function testDownloadVerificationCommitIdSkipsArchiveCheck(string $repo, string $ref, array $expected_requests): void {
    static::envUnset('VORTEX_INSTALLER_GITHUB_TOKEN');
    $sha = str_repeat('d', 40);

    $requested = [];
    $http_client = $this->createStub(ClientInterface::class);
    $http_client->method('request')->willReturnCallback(function (string $method, string $url) use (&$requested, $sha): ResponseInterface {
      $requested[] = $url;
      $body = $this->createStub(StreamInterface::class);
      $body->method('getContents')->willReturn((string) json_encode(['sha' => $sha]));
      $response = $this->createStub(ResponseInterface::class);
      $response->method('getBody')->willReturn($body);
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
    $downloader->validate(Artifact::create($repo, $ref));
    $downloader->download(Artifact::create($repo, $ref), $destination);

    $this->assertSame(TemplateVerification::UNSIGNED, $downloader->getVerification()?->status);
    $this->assertSame($expected_requests, $requested);
  }

  public static function dataProviderDownloadVerificationCommitIdSkipsArchiveCheck(): \Iterator {
    $other = 'https://gitlab.example.com/user/repo';
    $github = 'https://github.com/acme/vortex-fork';
    $api = 'https://api.github.com/repos/acme/vortex-fork/commits/ddddddd?per_page=1';

    yield 'another host, full commit ID' => [$other . '.git', str_repeat('d', 40), [$other, $other]];
    yield 'GitHub, short commit ID' => [$github . '.git', 'ddddddd', [$github, $api, $github, $api]];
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
    $this->expectExceptionMessage('Unable to read the release "1.43.0" from "https://api.github.com/repos/drevops/vortex/releases/tags/1.43.0": Network error.');
    $downloader->download(Artifact::create(RepositoryDownloader::DEFAULT_REPO, '1.43.0'), $destination);
  }

  #[DataProvider('dataProviderDownloadPackage')]
  public function testDownloadPackage(string $repo, string $ref, bool $verify, bool $has_package, bool $has_gnupg, ?string $bypass, ?\Throwable $package_error, ?string $expected_error, ?string $expected_label, ?string $expected_archive_url, array $expected_warnings, bool $immutable = TRUE): void {
    $release = ['tag_name' => '1.43.0', 'draft' => FALSE, 'immutable' => $immutable];
    $http_client = $this->createStub(ClientInterface::class);
    $http_client->method('request')->willReturnCallback(function (string $method, string $url) use ($release): ResponseInterface {
      $body = $this->createStub(StreamInterface::class);
      $body->method('getContents')->willReturn((string) json_encode(str_contains($url, '/releases/tags/') ? $release : [$release]));
      $response = $this->createStub(ResponseInterface::class);
      $response->method('getBody')->willReturn($body);
      $response->method('getStatusCode')->willReturn(200);

      return $response;
    });

    $package = $this->createStub(TemplatePackage::class);
    $package->method('hasGnuPg')->willReturn($has_gnupg);
    $package->method('fetch')->willReturnCallback(function (string $version) use ($has_package, $package_error): ?string {
      $this->assertSame('1.43.0', $version);

      if ($package_error instanceof \Throwable) {
        throw $package_error;
      }

      if (!$has_package) {
        return NULL;
      }

      $archive = self::$tmp . '/package/archive.tar.gz';
      File::dump($archive, 'archive');

      return $archive;
    });

    $commit_fetcher = $this->createMock(CommitFetcher::class);
    $commit_fetcher->expects($this->never())->method('fetch');

    $downloaded = [];
    $file_downloader = $this->createStub(Downloader::class);
    $file_downloader->method('download')->willReturnCallback(function (string $url) use (&$downloaded): void {
      $downloaded[] = $url;
    });

    $stripped = [];
    $archiver = $this->createStub(ArchiverInterface::class);
    $archiver->method('extract')->willReturnCallback(function (string $archive, string $dest, bool $strip_first_level) use (&$stripped): void {
      $stripped[] = $strip_first_level;
      File::dump($dest . '/composer.json', '{}');
    });

    $destination = self::$tmp . '/destination';
    File::mkdir($destination);

    $downloader = (new RepositoryDownloader($http_client, $archiver, NULL, $file_downloader, $commit_fetcher, $package))->allowUnverified($bypass);

    $error = NULL;
    try {
      $downloader->download(Artifact::create($repo, $ref), $destination, '1.', $verify);
    }
    catch (\RuntimeException $runtime_exception) {
      $error = $runtime_exception;
    }

    $this->assertSame($expected_archive_url === NULL ? [] : [$expected_archive_url], $downloaded);
    $this->assertSame($expected_label, $downloader->getVerification()?->label());

    $warnings = $downloader->getWarnings();
    $this->assertCount(count($expected_warnings), $warnings);
    foreach ($expected_warnings as $index => $expected_warning) {
      $this->assertStringContainsString($expected_warning, $warnings[$index]);
    }

    if ($expected_error !== NULL) {
      $this->assertInstanceOf(\RuntimeException::class, $error);
      $this->assertStringContainsString($expected_error, $error->getMessage());
      $this->assertFileDoesNotExist($destination . '/composer.json');

      return;
    }

    $this->assertNotInstanceOf(\RuntimeException::class, $error);
    $this->assertSame([$expected_archive_url !== NULL], $stripped, 'Only a GitHub archive has a top-level directory.');
    $this->assertDirectoryDoesNotExist(self::$tmp . '/package', 'The downloaded package was removed.');
  }

  public static function dataProviderDownloadPackage(): \Iterator {
    $repo = 'https://github.com/drevops/vortex.git';
    $fork = 'https://github.com/acme/vortex-fork.git';
    $sha = str_repeat('a', 40);
    $bypass = RepositoryDownloader::BYPASS_ENV;
    $tag_archive = 'https://github.com/drevops/vortex/archive/1.43.0.tar.gz';
    $no_gnupg = 'the signature of the template package was not checked with GnuPG';
    $failed = new TemplateVerificationException('Wrong checksum.');
    $network = new \RuntimeException('Network error.');

    yield 'stable' => [$repo, 'stable', TRUE, TRUE, TRUE, NULL, NULL, NULL, 'package signature verified', NULL, []];
    yield 'tag' => [$repo, '1.43.0', TRUE, TRUE, TRUE, NULL, NULL, NULL, 'package signature verified', NULL, []];
    yield 'tag, without GnuPG' => [$repo, '1.43.0', TRUE, TRUE, FALSE, NULL, NULL, NULL, 'package checksum verified', NULL, [$no_gnupg]];
    yield 'tag, bypass not used' => [$repo, '1.43.0', TRUE, TRUE, TRUE, $bypass, NULL, NULL, 'package signature verified', NULL, []];
    yield 'no package' => [$repo, '1.43.0', TRUE, FALSE, TRUE, NULL, NULL, 'Unable to verify the template: release "1.43.0" has no signed template package.', NULL, NULL, []];
    yield 'no package, bypassed' => [$repo, '1.43.0', TRUE, FALSE, TRUE, $bypass, NULL, NULL, 'not verified', $tag_archive, []];
    yield 'failed check' => [$repo, '1.43.0', TRUE, TRUE, TRUE, NULL, $failed, 'Wrong checksum.', NULL, NULL, []];
    yield 'failed check, bypass ignored' => [$repo, '1.43.0', TRUE, TRUE, TRUE, $bypass, $failed, 'Wrong checksum.', NULL, NULL, []];
    yield 'not immutable, bypassed' => [$repo, '1.43.0', TRUE, TRUE, TRUE, $bypass, NULL, NULL, 'not verified', NULL, [], FALSE];
    yield 'not immutable, no package, bypassed' => [$repo, '1.43.0', TRUE, FALSE, TRUE, $bypass, NULL, NULL, 'not verified', $tag_archive, [], FALSE];
    yield 'not immutable, failed check, bypass ignored' => [$repo, '1.43.0', TRUE, TRUE, TRUE, $bypass, $failed, 'Wrong checksum.', 'not verified', NULL, [], FALSE];
    yield 'network error' => [$repo, '1.43.0', TRUE, TRUE, TRUE, NULL, $network, 'Network error.', NULL, NULL, []];
    yield 'previous version' => [$repo, '1.43.0', FALSE, TRUE, TRUE, NULL, NULL, NULL, NULL, NULL, []];
    yield 'previous version, without GnuPG' => [$repo, '1.43.0', FALSE, TRUE, FALSE, NULL, NULL, NULL, NULL, NULL, [$no_gnupg]];
    yield 'previous version, no package' => [$repo, '1.43.0', FALSE, FALSE, TRUE, NULL, NULL, NULL, NULL, $tag_archive, ['The previous version "1.43.0" has no signed template package, so it was not verified.']];
    yield 'previous version, failed check' => [$repo, '1.43.0', FALSE, TRUE, TRUE, NULL, $failed, 'Wrong checksum.', NULL, NULL, []];
    yield 'previous version, network error' => [$repo, '1.43.0', FALSE, TRUE, TRUE, NULL, $network, 'Network error.', NULL, NULL, ['The template package of the previous version "1.43.0" could not be checked']];
    yield 'previous version, commit' => [$repo, $sha, FALSE, TRUE, TRUE, NULL, NULL, NULL, NULL, 'https://github.com/drevops/vortex/archive/' . $sha . '.tar.gz', ['The previous version "' . $sha . '" is a commit, which has no signed template package']];
    yield 'previous version, fork' => [$fork, '1.43.0', FALSE, TRUE, TRUE, NULL, NULL, NULL, NULL, 'https://github.com/acme/vortex-fork/archive/1.43.0.tar.gz', ['The previous version "1.43.0" has no signed template package']];
  }

  public function testWarningsAreNotRepeated(): void {
    $package = $this->createStub(TemplatePackage::class);
    $package->method('hasGnuPg')->willReturn(FALSE);
    $package->method('fetch')->willReturnCallback(function (): string {
      $archive = self::$tmp . '/package/archive.tar.gz';
      File::dump($archive, 'archive');

      return $archive;
    });

    $destination = self::$tmp . '/destination';
    File::dump($destination . '/composer.json', '{}');

    $release_json = (string) json_encode(['tag_name' => '1.43.0', 'draft' => FALSE, 'immutable' => TRUE]);
    $downloader = new RepositoryDownloader($this->stubHttpClient(200, $release_json), $this->createStub(ArchiverInterface::class), NULL, $this->stubFileDownloader(), $this->createStub(CommitFetcher::class), $package);
    $downloader->download(Artifact::create(RepositoryDownloader::DEFAULT_REPO, '1.43.0'), $destination);
    $downloader->download(Artifact::create(RepositoryDownloader::DEFAULT_REPO, '1.43.0'), $destination, verify: FALSE);

    $this->assertCount(1, $downloader->getWarnings());
  }

  public function testDownloadWithoutVerification(): void {
    $release_json = (string) json_encode([['tag_name' => '1.42.0', 'draft' => FALSE, 'immutable' => FALSE]]);
    $destination = self::$tmp . '/destination';
    File::mkdir($destination);
    File::dump($destination . '/composer.json', '{}');
    $commit_fetcher = $this->createMock(CommitFetcher::class);
    $commit_fetcher->expects($this->never())->method('fetch');

    $downloader = new RepositoryDownloader($this->stubHttpClient(200, $release_json), $this->createStub(ArchiverInterface::class), NULL, $this->stubFileDownloader(), $commit_fetcher, $this->createStub(TemplatePackage::class));
    $version = $downloader->download(Artifact::create(RepositoryDownloader::DEFAULT_REPO, 'stable'), $destination, '1.', verify: FALSE);

    $this->assertSame('1.42.0', $version);
    $this->assertNull($downloader->getVerification());
  }

  public function testDownloadFromLocalIsNotVerified(): void {
    $repo = $this->createGitRepo();
    $destination = self::$tmp . '/local_destination_' . uniqid();
    File::mkdir($destination);

    $downloader = new RepositoryDownloader(NULL, new Archiver());
    $downloader->download(Artifact::create($repo, 'main'), $destination);
    $this->removeGitRepo($repo);

    $verification = $downloader->getVerification();
    $this->assertInstanceOf(TemplateVerification::class, $verification);
    $this->assertSame(TemplateVerification::LOCAL, $verification->status);
    $this->assertSame('local repository', $verification->label());
    $this->assertStringContainsString(sprintf('The template comes from the local repository "%s"', $repo), $verification->message);
  }

  #[DataProvider('dataProviderVerificationLabel')]
  public function testVerificationLabel(TemplateVerification $verification, string $expected, bool $expected_warning): void {
    $this->assertSame($expected, $verification->label());
    $this->assertSame($expected_warning, $verification->needsWarning());
  }

  public static function dataProviderVerificationLabel(): \Iterator {
    yield 'verified' => [TemplateVerification::verified(str_repeat('c', 40), 'the immutable release 1.43.0'), 'commit ccccccc verified', FALSE];
    yield 'package signature' => [TemplateVerification::package('1.43.0', TRUE), 'package signature verified', FALSE];
    yield 'package checksum' => [TemplateVerification::package('1.43.0', FALSE), 'package checksum verified', FALSE];
    yield 'unsigned' => [TemplateVerification::unsigned(str_repeat('c', 40)), 'commit ccccccc, not signed', TRUE];
    yield 'local' => [TemplateVerification::local('/path'), 'local repository', FALSE];
    yield 'bypassed' => [TemplateVerification::bypassed('reason', RepositoryDownloader::BYPASS_ENV), 'not verified', TRUE];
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
