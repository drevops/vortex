<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Unit\Downloader;

use DrevOps\VortexCustomizer\Downloader\CommitFetcher;
use DrevOps\VortexCustomizer\Tests\Unit\UnitTestCase;
use DrevOps\VortexCustomizer\Utils\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;

#[CoversClass(CommitFetcher::class)]
class CommitFetcherTest extends UnitTestCase {

  #[DataProvider('dataProviderResolveTag')]
  public function testResolveTag(string $tag, ?string $expected): void {
    $repo = $this->createRepo();
    $commits = $this->commits($repo);

    $this->assertSame($expected === NULL ? NULL : $commits[$expected], (new CommitFetcher())->resolveTag('file://' . $repo, $tag));
  }

  public static function dataProviderResolveTag(): \Iterator {
    yield 'lightweight tag' => ['1.0.0', 'first'];
    yield 'annotated tag resolves to its commit' => ['2.0.0', 'second'];
    yield 'missing tag' => ['3.0.0', NULL];
  }

  public function testResolveTagFailsOnMissingRepository(): void {
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('git ls-remote failed');

    (new CommitFetcher())->resolveTag('file://' . self::$tmp . '/missing', '1.0.0');
  }

  public function testFetch(): void {
    $repo = $this->createRepo();
    $commits = $this->commits($repo);

    $archive = (new CommitFetcher())->fetch('file://' . $repo, $commits['first']);

    $this->assertFileExists($archive);
    $this->assertDirectoryDoesNotExist(dirname($archive) . '/repo');

    $extracted = self::$tmp . '/extracted';
    File::mkdir($extracted);
    $this->runCommand(['tar', '-xf', $archive, '-C', $extracted], $extracted);
    $this->assertSame('first', trim((string) file_get_contents($extracted . '/file.txt')));

    File::remove(dirname($archive));
  }

  public function testFetchFailsOnUnknownCommit(): void {
    $repo = $this->createRepo();

    $fetcher = new class() extends CommitFetcher {

      public string $workDir = '';

      protected function git(array $args, string $repo): string {
        if ($args[0] === 'init') {
          $this->workDir = $args[2];
        }

        return parent::git($args, $repo);
      }

    };

    try {
      $fetcher->fetch('file://' . $repo, str_repeat('a', 40));
      $this->fail('The fetch did not fail.');
    }
    catch (\RuntimeException $runtime_exception) {
      $this->assertStringContainsString('git fetch failed', $runtime_exception->getMessage());
    }

    $this->assertNotSame('', $fetcher->workDir);
    $this->assertDirectoryDoesNotExist(dirname($fetcher->workDir));
  }

  public function testFetchFailsOnCommitMismatch(): void {
    $repo = $this->createRepo();
    $commits = $this->commits($repo);

    $fetcher = new class() extends CommitFetcher {

      protected function git(array $args, string $repo): string {
        return in_array('rev-parse', $args, TRUE) ? str_repeat('b', 40) . "\n" : parent::git($args, $repo);
      }

    };

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage(sprintf('The fetched commit %s does not match the expected commit %s. Nothing was installed.', str_repeat('b', 40), $commits['first']));

    $fetcher->fetch('file://' . $repo, $commits['first']);
  }

  public function testRemoveDirectory(): void {
    $dir = self::$tmp . '/readonly';
    File::dump($dir . '/objects/pack/pack.rev', 'object');
    chmod($dir . '/objects/pack/pack.rev', 0444);

    static::callProtectedMethod(CommitFetcher::class, 'removeDirectory', [$dir]);
    $this->assertDirectoryDoesNotExist($dir);

    static::callProtectedMethod(CommitFetcher::class, 'removeDirectory', [$dir]);
    $this->assertDirectoryDoesNotExist($dir);
  }

  #[DataProvider('dataProviderEnvironment')]
  public function testEnvironment(string $repo, ?string $token, array $expected): void {
    if ($token !== NULL) {
      static::envSet('GITHUB_TOKEN', $token);
    }
    else {
      static::envUnset('GITHUB_TOKEN');
    }

    $this->assertSame($expected, static::callProtectedMethod(CommitFetcher::class, 'environment', [$repo]));
  }

  public static function dataProviderEnvironment(): \Iterator {
    $base = ['GIT_TERMINAL_PROMPT' => '0', 'GIT_HTTP_LOW_SPEED_LIMIT' => '1000', 'GIT_HTTP_LOW_SPEED_TIME' => '30'];
    $header = $base + ['GIT_CONFIG_COUNT' => '1', 'GIT_CONFIG_KEY_0' => 'http.https://github.com/.extraheader', 'GIT_CONFIG_VALUE_0' => 'AUTHORIZATION: basic ' . base64_encode('x-access-token:secret')];

    yield 'GitHub with a token' => ['https://github.com/drevops/vortex.git', 'secret', $header];
    yield 'GitHub without a token' => ['https://github.com/drevops/vortex.git', NULL, $base];
    yield 'another host with a token' => ['https://gitlab.example.com/user/repo.git', 'secret', $base];
    yield 'plain HTTP GitHub with a token' => ['http://github.com/drevops/vortex.git', 'secret', $base];
  }

  /**
   * Create a repository with a lightweight and an annotated tag.
   */
  protected function createRepo(): string {
    $repo = self::$tmp . '/repo_' . uniqid();
    File::mkdir($repo);

    $this->runCommand(['git', 'init', '--quiet'], $repo);
    $this->runCommand(['git', 'config', 'user.email', 'test@example.com'], $repo);
    $this->runCommand(['git', 'config', 'user.name', 'Test User'], $repo);
    $this->runCommand(['git', 'config', 'commit.gpgsign', 'false'], $repo);
    $this->runCommand(['git', 'config', 'tag.gpgsign', 'false'], $repo);

    File::dump($repo . '/file.txt', "first\n");
    $this->runCommand(['git', 'add', '.'], $repo);
    $this->runCommand(['git', 'commit', '--quiet', '-m', 'First'], $repo);
    $this->runCommand(['git', 'tag', '1.0.0'], $repo);

    File::dump($repo . '/file.txt', "second\n");
    $this->runCommand(['git', 'commit', '--quiet', '-am', 'Second'], $repo);
    $this->runCommand(['git', 'tag', '-a', '2.0.0', '-m', 'Release 2.0.0'], $repo);

    File::dump($repo . '/file.txt', "third\n");
    $this->runCommand(['git', 'commit', '--quiet', '-am', 'Third'], $repo);

    return $repo;
  }

  /**
   * Get the commit IDs of the first and second commits.
   *
   * @return array<string, string>
   *   The commit IDs keyed by 'first' and 'second'.
   */
  protected function commits(string $repo): array {
    return [
      'first' => trim($this->runCommand(['git', 'rev-parse', 'HEAD~2'], $repo)),
      'second' => trim($this->runCommand(['git', 'rev-parse', 'HEAD~1'], $repo)),
    ];
  }

  /**
   * Run a command and return its standard output.
   *
   * @param array<int, string> $command
   *   The command and its arguments.
   * @param string $cwd
   *   The working directory.
   */
  protected function runCommand(array $command, string $cwd): string {
    $process = new Process($command, $cwd);
    $process->mustRun();

    return $process->getOutput();
  }

}
