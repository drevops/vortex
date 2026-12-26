<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Unit\Downloader;

use DrevOps\VortexCustomizer\Downloader\Artifact;
use DrevOps\VortexCustomizer\Downloader\RepositoryDownloader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for Artifact class.
 */
#[CoversClass(Artifact::class)]
class ArtifactTest extends TestCase {

  #[DataProvider('dataProviderFromUri')]
  public function testFromUri(?string $uri, string $expected_repo, string $expected_ref, ?string $expected_exception = NULL, ?string $expected_message = NULL): void {
    if ($expected_exception !== NULL) {
      /** @var class-string<\Throwable> $expected_exception */
      $this->expectException($expected_exception);
      $this->expectExceptionMessage($expected_message);
    }

    $artifact = Artifact::fromUri($uri);

    if ($expected_exception === NULL) {
      $this->assertEquals($expected_repo, $artifact->getRepo());
      $this->assertEquals($expected_ref, $artifact->getRef());
    }
  }

  /**
   * Data provider for testFromUri().
   */
  public static function dataProviderFromUri(): \Iterator {
    // Default URI cases.
    yield 'null uri defaults to default repo and stable ref' => [
      NULL,
      RepositoryDownloader::DEFAULT_REPO,
      RepositoryDownloader::REF_STABLE,
    ];
    yield 'empty string defaults to default repo and stable ref' => [
      '',
      RepositoryDownloader::DEFAULT_REPO,
      RepositoryDownloader::REF_STABLE,
    ];
    // GitHub HTTPS patterns.
    yield 'https url with #ref' => [
      'https://github.com/drevops/vortex.git#1.0.0',
      'https://github.com/drevops/vortex.git',
      '1.0.0',
    ];
    yield 'https url without #ref defaults to HEAD' => [
      'https://github.com/drevops/vortex.git',
      'https://github.com/drevops/vortex.git',
      'HEAD',
    ];
    yield 'https url with release tag pattern' => [
      'https://github.com/drevops/vortex/releases/tag/25.11.0',
      'https://github.com/drevops/vortex',
      '25.11.0',
    ];
    yield 'https url with tree pattern' => [
      'https://github.com/drevops/vortex/tree/feature-branch',
      'https://github.com/drevops/vortex',
      'feature-branch',
    ];
    yield 'https url with commit pattern' => [
      'https://github.com/drevops/vortex/commit/abc123def',
      'https://github.com/drevops/vortex',
      'abc123def',
    ];
    // Git SSH patterns.
    yield 'git@ scp-style with #ref' => [
      'git@github.com:drevops/vortex#stable',
      'git@github.com:drevops/vortex',
      'stable',
    ];
    yield 'git@ scp-style without #ref defaults to HEAD' => [
      'git@github.com:drevops/vortex',
      'git@github.com:drevops/vortex',
      'HEAD',
    ];
    // SSH and Git protocol URLs.
    yield 'ssh:// url with #ref' => [
      'ssh://git@github.com/drevops/vortex#develop',
      'ssh://git@github.com/drevops/vortex',
      'develop',
    ];
    yield 'ssh:// url without #ref defaults to HEAD' => [
      'ssh://git@github.com/drevops/vortex',
      'ssh://git@github.com/drevops/vortex',
      'HEAD',
    ];
    yield 'git:// url with #ref' => [
      'git://github.com/drevops/vortex#main',
      'git://github.com/drevops/vortex',
      'main',
    ];
    yield 'git:// url without #ref defaults to HEAD' => [
      'git://github.com/drevops/vortex',
      'git://github.com/drevops/vortex',
      'HEAD',
    ];
    yield 'http:// url with #ref' => [
      'http://github.com/drevops/vortex#feature',
      'http://github.com/drevops/vortex',
      'feature',
    ];
    yield 'http:// url without #ref defaults to HEAD' => [
      'http://github.com/drevops/vortex',
      'http://github.com/drevops/vortex',
      'HEAD',
    ];
    // Local path patterns.
    yield 'local path with #ref' => [
      '/path/to/repo#develop',
      '/path/to/repo',
      'develop',
    ];
    yield 'local path without #ref defaults to HEAD' => [
      '/path/to/repo',
      '/path/to/repo',
      'HEAD',
    ];
    yield 'local path with trailing slash removed' => [
      '/path/to/repo/',
      '/path/to/repo',
      'HEAD',
    ];
    yield 'file:// url with #ref' => [
      'file:///path/to/repo#main',
      '/path/to/repo',
      'main',
    ];
    yield 'file:// url without #ref' => [
      'file:///path/to/repo',
      '/path/to/repo',
      'HEAD',
    ];
    // Invalid ref format.
    yield 'invalid ref with space' => [
      'https://github.com/drevops/vortex.git#invalid ref',
      '',
      '',
      \RuntimeException::class,
      'Invalid git reference: "invalid ref"',
    ];
    yield 'invalid ref with trailing slash' => [
      'https://github.com/drevops/vortex.git#feature/',
      '',
      '',
      \RuntimeException::class,
      'Invalid git reference: "feature/"',
    ];
    yield 'invalid ref with consecutive slashes' => [
      'https://github.com/drevops/vortex.git#feature//name',
      '',
      '',
      \RuntimeException::class,
      'Invalid git reference: "feature//name"',
    ];
    // Invalid URI formats.
    yield 'invalid https format - missing path structure' => [
      'https://github.com',
      '',
      '',
      \RuntimeException::class,
      'Invalid remote repository format',
    ];
    yield 'invalid ssh format - missing colon' => [
      'git@github.com',
      '',
      '',
      \RuntimeException::class,
      'Invalid remote repository format',
    ];
    yield 'invalid file:// format - empty path' => [
      'file://',
      '',
      '',
      \RuntimeException::class,
      'Invalid local repository format',
    ];
    yield 'non-github https with invalid ref' => [
      'https://gitlab.com/user/repo#invalid ref',
      '',
      '',
      \RuntimeException::class,
      'Invalid git reference: "invalid ref"',
    ];
    // Deprecated @ref syntax (supported until 1.1.0).
    yield 'deprecated @ref with https' => [
      'https://github.com/drevops/vortex.git@1.0.0',
      'https://github.com/drevops/vortex.git',
      '1.0.0',
    ];
    yield 'deprecated @ref with http' => [
      'http://github.com/drevops/vortex.git@stable',
      'http://github.com/drevops/vortex.git',
      'stable',
    ];
    yield 'deprecated @ref with ssh://' => [
      'ssh://git@github.com/drevops/vortex@main',
      'ssh://git@github.com/drevops/vortex',
      'main',
    ];
    yield 'deprecated @ref with git://' => [
      'git://github.com/drevops/vortex@develop',
      'git://github.com/drevops/vortex',
      'develop',
    ];
    yield 'deprecated @ref with git@ scp-style' => [
      'git@github.com:drevops/vortex@feature',
      'git@github.com:drevops/vortex',
      'feature',
    ];
  }

  #[DataProvider('dataProviderCreate')]
  public function testCreate(string $repo, string $ref, ?string $expected_exception = NULL, ?string $expected_message = NULL): void {
    if ($expected_exception !== NULL) {
      /** @var class-string<\Throwable> $expected_exception */
      $this->expectException($expected_exception);
      $this->expectExceptionMessage($expected_message);
    }

    $artifact = Artifact::create($repo, $ref);

    if ($expected_exception === NULL) {
      $this->assertEquals($repo, $artifact->getRepo());
      $this->assertEquals($ref, $artifact->getRef());
    }
  }

  /**
   * Data provider for testCreate().
   */
  public static function dataProviderCreate(): \Iterator {
    yield 'valid remote repo and ref' => [
      'https://github.com/drevops/vortex.git',
      '1.0.0',
    ];
    yield 'valid local repo and ref' => [
      '/path/to/repo',
      'main',
    ];
    yield 'invalid ref with space' => [
      'https://github.com/drevops/vortex.git',
      'invalid ref',
      \RuntimeException::class,
      'Invalid git reference: "invalid ref"',
    ];
    yield 'invalid ref with trailing slash' => [
      '/path/to/repo',
      'feature/',
      \RuntimeException::class,
      'Invalid git reference: "feature/"',
    ];
  }

  #[DataProvider('dataProviderIsRemote')]
  public function testIsRemote(string $repo, bool $expected): void {
    $artifact = Artifact::create($repo, 'HEAD');
    $this->assertEquals($expected, $artifact->isRemote());
  }

  /**
   * Data provider for testIsRemote().
   */
  public static function dataProviderIsRemote(): \Iterator {
    yield 'https url' => ['https://github.com/drevops/vortex.git', TRUE];
    yield 'http url' => ['http://github.com/drevops/vortex.git', TRUE];
    yield 'ssh:// url' => ['ssh://git@github.com/drevops/vortex.git', TRUE];
    yield 'git:// url' => ['git://github.com/drevops/vortex.git', TRUE];
    yield 'git@ scp-style url' => ['git@github.com:drevops/vortex', TRUE];
    yield 'local absolute path' => ['/path/to/repo', FALSE];
    yield 'local relative path' => ['./repo', FALSE];
    yield 'file:// url treated as local' => ['file:///path/to/repo', FALSE];
  }

  #[DataProvider('dataProviderIsLocal')]
  public function testIsLocal(string $repo, bool $expected): void {
    $artifact = Artifact::create($repo, 'HEAD');
    $this->assertEquals($expected, $artifact->isLocal());
  }

  /**
   * Data provider for testIsLocal().
   */
  public static function dataProviderIsLocal(): \Iterator {
    yield 'https url' => ['https://github.com/drevops/vortex.git', FALSE];
    yield 'http url' => ['http://github.com/drevops/vortex.git', FALSE];
    yield 'ssh:// url' => ['ssh://git@github.com/drevops/vortex.git', FALSE];
    yield 'git:// url' => ['git://github.com/drevops/vortex.git', FALSE];
    yield 'git@ scp-style url' => ['git@github.com:drevops/vortex', FALSE];
    yield 'local absolute path' => ['/path/to/repo', TRUE];
    yield 'local relative path' => ['./repo', TRUE];
    yield 'file:// url treated as local' => ['file:///path/to/repo', TRUE];
  }

  #[DataProvider('dataProviderIsDefault')]
  public function testIsDefault(string $repo, string $ref, bool $expected): void {
    $artifact = Artifact::create($repo, $ref);
    $this->assertEquals($expected, $artifact->isDefault());
  }

  /**
   * Data provider for testIsDefault().
   */
  public static function dataProviderIsDefault(): \Iterator {
    yield 'default repo with stable ref' => [
      RepositoryDownloader::DEFAULT_REPO,
      RepositoryDownloader::REF_STABLE,
      TRUE,
    ];
    yield 'default repo without .git with stable ref' => [
      'https://github.com/drevops/vortex',
      RepositoryDownloader::REF_STABLE,
      TRUE,
    ];
    yield 'default repo with HEAD ref' => [
      RepositoryDownloader::DEFAULT_REPO,
      RepositoryDownloader::REF_HEAD,
      TRUE,
    ];
    yield 'default repo with custom ref' => [
      RepositoryDownloader::DEFAULT_REPO,
      'custom-branch',
      FALSE,
    ];
    yield 'custom repo with stable ref' => [
      'https://github.com/custom/repo.git',
      RepositoryDownloader::REF_STABLE,
      FALSE,
    ];
    yield 'custom repo with custom ref' => [
      'https://github.com/custom/repo.git',
      'custom-branch',
      FALSE,
    ];
  }

  #[DataProvider('dataProviderGetRepoUrl')]
  public function testGetRepoUrl(string $repo, string $expected_url): void {
    $artifact = Artifact::create($repo, 'HEAD');
    $this->assertEquals($expected_url, $artifact->getRepoUrl());
  }

  /**
   * Data provider for testGetRepoUrl().
   */
  public static function dataProviderGetRepoUrl(): \Iterator {
    yield 'https url with .git' => [
      'https://github.com/drevops/vortex.git',
      'https://github.com/drevops/vortex',
    ];
    yield 'https url without .git' => [
      'https://github.com/drevops/vortex',
      'https://github.com/drevops/vortex',
    ];
    yield 'ssh url with .git' => [
      'git@github.com:drevops/vortex.git',
      'git@github.com:drevops/vortex',
    ];
    yield 'local path not affected' => [
      '/path/to/repo',
      '/path/to/repo',
    ];
  }

  #[DataProvider('dataProviderIsStable')]
  public function testIsStable(string $repo, string $ref, bool $expected): void {
    $artifact = Artifact::create($repo, $ref);
    $this->assertEquals($expected, $artifact->isStable());
  }

  /**
   * Data provider for testIsStable().
   */
  public static function dataProviderIsStable(): \Iterator {
    yield 'stable ref' => ['https://github.com/drevops/vortex.git', 'stable', TRUE];
    yield 'HEAD ref' => ['https://github.com/drevops/vortex.git', 'HEAD', FALSE];
    yield 'custom ref' => ['https://github.com/drevops/vortex.git', '1.0.0', FALSE];
    yield 'branch ref' => ['https://github.com/drevops/vortex.git', 'feature-branch', FALSE];
  }

  #[DataProvider('dataProviderIsDevelopment')]
  public function testIsDevelopment(string $repo, string $ref, bool $expected): void {
    $artifact = Artifact::create($repo, $ref);
    $this->assertEquals($expected, $artifact->isDevelopment());
  }

  /**
   * Data provider for testIsDevelopment().
   */
  public static function dataProviderIsDevelopment(): \Iterator {
    yield 'HEAD ref' => ['https://github.com/drevops/vortex.git', 'HEAD', TRUE];
    yield 'stable ref' => ['https://github.com/drevops/vortex.git', 'stable', FALSE];
    yield 'custom ref' => ['https://github.com/drevops/vortex.git', '1.0.0', FALSE];
    yield 'branch ref' => ['https://github.com/drevops/vortex.git', 'feature-branch', FALSE];
  }

}
