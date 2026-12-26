<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Functional\Command;

use DrevOps\VortexCustomizer\Command\InstallCommand;
use DrevOps\VortexCustomizer\Downloader\Archiver;
use DrevOps\VortexCustomizer\Downloader\CommitFetcher;
use DrevOps\VortexCustomizer\Downloader\Downloader;
use DrevOps\VortexCustomizer\Downloader\RepositoryDownloader;
use DrevOps\VortexCustomizer\Prompts\InstallPresenter;
use DrevOps\VortexCustomizer\Schema\AgentHelp;
use DrevOps\VortexCustomizer\Tests\Functional\FunctionalTestCase;
use DrevOps\VortexCustomizer\Tests\Helpers\TuiOutput;
use DrevOps\VortexCustomizer\Utils\Config;
use DrevOps\VortexCustomizer\Utils\Env;
use DrevOps\VortexCustomizer\Utils\File;
use DrevOps\VortexCustomizer\Utils\FileManager;
use DrevOps\VortexCustomizer\Utils\OptionsResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use GuzzleHttp\ClientInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Functional tests for InstallCommand.
 */
#[CoversClass(InstallCommand::class)]
#[CoversClass(InstallPresenter::class)]
#[CoversClass(OptionsResolver::class)]
#[CoversClass(FileManager::class)]
#[CoversClass(AgentHelp::class)]
class InstallCommandTest extends FunctionalTestCase {

  /**
   * Test install command with mocked runner.
   */
  #[DataProvider('dataProviderInstallCommand')]
  public function testInstallCommand(
    array $command_inputs,
    \Closure $install_executable_finder_find_callback,
    bool $expect_failure,
    array $output_assertions,
    bool $download_should_fail = FALSE,
    array $env = [],
  ): void {
    // Scenarios share a process, so both prefixes are cleared up front to stop
    // one scenario's variables resolving in the next.
    static::envUnsetPrefix('VORTEX_CUSTOMIZER');
    static::envUnsetPrefix('VORTEX_INSTALLER');
    Env::resetLegacyUsed();

    foreach ($env as $name => $value) {
      static::envSet($name, $value);
    }

    // Mock ExecutableFinder for the requirements check.
    $executable_finder = $this->createStub(ExecutableFinder::class);
    $executable_finder->method('find')
      ->willReturnCallback(fn(string $name) => $install_executable_finder_find_callback($name));

    // Create and configure InstallCommand.
    $install_command = new InstallCommand();
    $install_command->setExecutableFinder($executable_finder);

    if ($download_should_fail) {
      $mock_downloader = $this->createStub(RepositoryDownloader::class);
      $mock_downloader->method('download')->willThrowException(new \RuntimeException('Failed to download Vortex.'));
      $install_command->setRepositoryDownloader($mock_downloader);
    }
    else {
      // Download from root as a real repository. This is long, but there is
      // no other way to test the rest of the installation process without
      // having all files in place.
      $command_inputs['--' . InstallCommand::OPTION_URI] = File::dir(static::$root);
    }

    static::applicationInitFromCommand($install_command);

    $command_inputs['--' . InstallCommand::OPTION_DESTINATION] = self::$sut;

    // Skip the demo database fetch as it is not needed for these tests and
    // would otherwise attempt a real network fetch.
    Env::put(Config::IS_DEMO_DB_FETCH_SKIP, '1');

    $output = $this->applicationRun($command_inputs, [], $expect_failure);

    if (!empty($output_assertions)) {
      $this->assertApplicationAnyOutputContainsOrNot($output_assertions);
    }

    $this->assertLessThanOrEqual(1, substr_count($output, TuiOutput::INSTALL_ERROR_PREFIX), 'The error of a failed run is printed once.');
  }

  /**
   * Data provider for testInstallCommand.
   *
   * @return \Iterator<string, array{command_inputs: array<string, mixed>, install_executable_finder_find_callback: \Closure, expect_failure: bool, output_assertions: array<string>, download_should_fail?: bool, env?: array<string, string>}>
   */
  public static function dataProviderInstallCommand(): \Iterator {
    yield 'Install without interaction succeeds' => [
      'command_inputs' => self::tuiOptions([
        InstallCommand::OPTION_NO_INTERACTION => TRUE,
      ]),
      'install_executable_finder_find_callback' => fn(string $command): string => '/usr/bin/' . $command,
      'expect_failure' => FALSE,
      'output_assertions' => [
        ...TuiOutput::present([
          TuiOutput::INSTALL_STARTING,
          TuiOutput::INSTALL_DOWNLOADING,
          TuiOutput::INSTALL_CUSTOMIZING,
          TuiOutput::INSTALL_PREPARING_DESTINATION,
          TuiOutput::INSTALL_COPYING_FILES,
          TuiOutput::INSTALL_PREPARING_DEMO,
        ]),
        // Guidance belongs to the person who answered the questions, so a
        // non-interactive run leaves the caller's stdout alone.
        ...TuiOutput::absent([
          TuiOutput::FOOTER_FINISHED_INSTALLING,
          TuiOutput::FOOTER_GIT_ADD,
          TuiOutput::FOOTER_GIT_COMMIT,
          TuiOutput::FOOTER_READY_TO_BUILD,
          TuiOutput::FOOTER_BUILD_THE_SITE,
          TuiOutput::FOOTER_AHOY_BUILD,
          TuiOutput::FOOTER_SETUP_GHA,
        ]),
        '* Vortex downloaded (develop, local repository)',
      ],
    ];
    yield 'Install reading a superseded variable warns about it' => [
      'command_inputs' => self::tuiOptions([
        InstallCommand::OPTION_NO_INTERACTION => TRUE,
      ]),
      'install_executable_finder_find_callback' => fn(string $command): string => '/usr/bin/' . $command,
      'expect_failure' => FALSE,
      'output_assertions' => [
        '* VORTEX_INSTALLER_NO_CLEANUP is deprecated',
        '* Use VORTEX_CUSTOMIZER_INSTALL_NO_CLEANUP instead',
      ],
      'download_should_fail' => FALSE,
      // Read during option resolution, and inert here because cleanup only
      // removes a running PHAR and these tests run in-process.
      'env' => ['VORTEX_INSTALLER_NO_CLEANUP' => '1'],
    ];
    yield 'Install reading only current variables warns about nothing' => [
      'command_inputs' => self::tuiOptions([
        InstallCommand::OPTION_NO_INTERACTION => TRUE,
      ]),
      'install_executable_finder_find_callback' => fn(string $command): string => '/usr/bin/' . $command,
      'expect_failure' => FALSE,
      'output_assertions' => [
        '! is deprecated and will be removed',
      ],
      'download_should_fail' => FALSE,
      'env' => ['VORTEX_CUSTOMIZER_INSTALL_NO_CLEANUP' => '1'],
    ];
    yield 'Install with config JSON string succeeds' => [
      'command_inputs' => self::tuiOptions([
        InstallCommand::OPTION_NO_INTERACTION => TRUE,
        InstallCommand::OPTION_CONFIG => '{"VORTEX_PROJECT_NAME":"test_project"}',
      ]),
      'install_executable_finder_find_callback' => fn(string $command): string => '/usr/bin/' . $command,
      'expect_failure' => FALSE,
      'output_assertions' => [
        ...TuiOutput::present([
          TuiOutput::INSTALL_STARTING,
          TuiOutput::INSTALL_DOWNLOADING,
          TuiOutput::INSTALL_CUSTOMIZING,
        ]),
      ],
    ];
    yield 'Install with no-cleanup flag succeeds' => [
      'command_inputs' => self::tuiOptions([
        InstallCommand::OPTION_NO_INTERACTION => TRUE,
        InstallCommand::OPTION_NO_CLEANUP => TRUE,
      ]),
      'install_executable_finder_find_callback' => fn(string $command): string => '/usr/bin/' . $command,
      'expect_failure' => FALSE,
      'output_assertions' => [
        ...TuiOutput::present([
          TuiOutput::INSTALL_STARTING,
          TuiOutput::INSTALL_DOWNLOADING,
          TuiOutput::INSTALL_CUSTOMIZING,
        ]),
      ],
    ];
    // -----------------------------------------------------------------------
    // Install command fails requirements check.
    // -----------------------------------------------------------------------
    yield 'Requirements of install command check fails, missing git' => [
      'command_inputs' => self::tuiOptions([
        InstallCommand::OPTION_NO_INTERACTION => TRUE,
      ]),
      'install_executable_finder_find_callback' => function (string $command): ?string {
          // Git command fails.
        if (str_contains($command, 'git')) {
          return NULL;
        }
          return '/usr/bin/' . $command;
      },
      'expect_failure' => TRUE,
      'output_assertions' => [
        ...TuiOutput::present([
          TuiOutput::INSTALL_ERROR_MISSING_GIT,
        ]),
        ...TuiOutput::absent([
          TuiOutput::INSTALL_STARTING,
        ]),
      ],
    ];
    yield 'Requirements of install command check fails, missing tar' => [
      'command_inputs' => self::tuiOptions([
        InstallCommand::OPTION_NO_INTERACTION => TRUE,
      ]),
      'install_executable_finder_find_callback' => function (string $command): ?string {
          // Tar command fails.
        if (str_contains($command, 'tar')) {
          return NULL;
        }
          return '/usr/bin/' . $command;
      },
      'expect_failure' => TRUE,
      'output_assertions' => [
        ...TuiOutput::present([
          TuiOutput::INSTALL_ERROR_MISSING_TAR,
        ]),
        ...TuiOutput::absent([
          TuiOutput::INSTALL_STARTING,
        ]),
      ],
    ];
    yield 'Requirements of install command check fails, missing composer' => [
      'command_inputs' => self::tuiOptions([
        InstallCommand::OPTION_NO_INTERACTION => TRUE,
      ]),
      'install_executable_finder_find_callback' => function (string $command): ?string {
          // Composer command fails.
        if (str_contains($command, 'composer')) {
          return NULL;
        }
          return '/usr/bin/' . $command;
      },
      'expect_failure' => TRUE,
      'output_assertions' => [
        ...TuiOutput::present([
          TuiOutput::INSTALL_ERROR_MISSING_COMPOSER,
        ]),
        ...TuiOutput::absent([
          TuiOutput::INSTALL_STARTING,
        ]),
      ],
    ];
    yield 'Requirements of install command check fails, multiple missing tools' => [
      'command_inputs' => self::tuiOptions([
        InstallCommand::OPTION_NO_INTERACTION => TRUE,
      ]),
      'install_executable_finder_find_callback' => function (string $command): ?string {
          // Both git and curl commands fails.
        if (str_contains($command, 'git')) {
          return NULL;
        }

        if (str_contains($command, 'curl')) {
          return NULL;
        }

          return '/usr/bin/' . $command;
      },
      'expect_failure' => TRUE,
      'output_assertions' => [
        ...TuiOutput::present([
          TuiOutput::INSTALL_ERROR_MISSING_GIT,
        ]),
        ...TuiOutput::absent([
          TuiOutput::INSTALL_STARTING,
        ]),
      ],
    ];
    // -----------------------------------------------------------------------
    // Download failures.
    // -----------------------------------------------------------------------
    yield 'Download fails' => [
      'command_inputs' => self::tuiOptions([
        InstallCommand::OPTION_NO_INTERACTION => TRUE,
      ]),
      'install_executable_finder_find_callback' => fn(string $command): string => '/usr/bin/' . $command,
      'expect_failure' => TRUE,
      'output_assertions' => [
        ...TuiOutput::present([
          TuiOutput::INSTALL_STARTING,
          TuiOutput::INSTALL_DOWNLOADING,
          TuiOutput::INSTALL_ERROR_DOWNLOAD_FAILED,
        ]),
        ...TuiOutput::absent([
          TuiOutput::INSTALL_CUSTOMIZING,
          TuiOutput::INSTALL_PREPARING_DESTINATION,
        ]),
      ],
      'download_should_fail' => TRUE,
    ];
    yield 'Download fails, quiet' => [
      'command_inputs' => self::tuiOptions([
        InstallCommand::OPTION_NO_INTERACTION => TRUE,
        'quiet' => TRUE,
      ]),
      'install_executable_finder_find_callback' => fn(string $command): string => '/usr/bin/' . $command,
      'expect_failure' => TRUE,
      'output_assertions' => [
        ...TuiOutput::present([
          TuiOutput::INSTALL_ERROR_DOWNLOAD_FAILED,
        ]),
      ],
      'download_should_fail' => TRUE,
    ];
    yield 'Rejected environment answer' => [
      'command_inputs' => self::tuiOptions([
        InstallCommand::OPTION_NO_INTERACTION => TRUE,
      ]),
      'install_executable_finder_find_callback' => fn(string $command): string => '/usr/bin/' . $command,
      'expect_failure' => TRUE,
      'output_assertions' => [
        ...TuiOutput::present([
          TuiOutput::INSTALL_ERROR_MACHINE_NAME_REJECTED,
        ]),
        ...TuiOutput::absent([
          TuiOutput::INSTALL_STARTING,
        ]),
      ],
      'download_should_fail' => TRUE,
      'env' => ['VORTEX_CUSTOMIZER_INSTALL_PROMPT_MACHINE_NAME' => 'Not Valid'],
    ];
  }

  /**
   * Test the template verification of a remote installation.
   */
  #[DataProvider('dataProviderInstallCommandTemplateVerification')]
  public function testInstallCommandTemplateVerification(bool $immutable, array $options, array $env, bool $expect_failure, array $output_assertions, string $dotenv = ''): void {
    static::envUnsetPrefix('VORTEX_CUSTOMIZER');
    static::envUnsetPrefix('VORTEX_INSTALLER');
    Env::resetLegacyUsed();
    static::envSetMultiple($env);

    if ($dotenv !== '') {
      File::dump(self::$sut . '/.env', $dotenv);
    }
    Env::put(Config::IS_DEMO_DB_FETCH_SKIP, '1');

    $head = trim((new Process(['git', 'rev-parse', 'HEAD'], static::$root))->mustRun()->getOutput());
    $tar_gz = self::$tmp . '/template.tar.gz';
    (new Process(['git', 'archive', '--format=tar.gz', '--prefix=vortex/', '-o', $tar_gz, 'HEAD'], static::$root))->mustRun();

    $options = array_map(fn(mixed $value): mixed => is_string($value) ? str_replace('{commit}', $head, $value) : $value, $options);
    $output_assertions = array_map(fn(string $assertion): string => str_replace('{commit}', substr($head, 0, 7), $assertion), $output_assertions);

    $release_json = (string) json_encode([['tag_name' => '2.0.0', 'draft' => FALSE, 'immutable' => $immutable]]);
    $http_client = $this->createStub(ClientInterface::class);
    $http_client->method('request')->willReturnCallback(function (string $method, string $url) use ($release_json): ResponseInterface {
      $body = $this->createStub(StreamInterface::class);
      $body->method('getContents')->willReturn($release_json);
      $response = $this->createStub(ResponseInterface::class);
      $response->method('getBody')->willReturn($body);
      $response->method('getStatusCode')->willReturn(str_contains($url, '/releases/tags/') ? 404 : 200);

      return $response;
    });

    // This repository stands in for GitHub, so git fetches and checks the
    // commit for real. Its last commit plays the commit of the release tag.
    $commit_fetcher = new class(static::$root, $head) extends CommitFetcher {

      public function __construct(protected string $local, protected string $head) {}

      public function resolveTag(string $repo, string $tag): string {
        return $this->head;
      }

      public function fetch(string $repo, string $commit): string {
        return parent::fetch('file://' . $this->local, $commit);
      }

    };

    $file_downloader = $this->createStub(Downloader::class);
    $file_downloader->method('download')->willReturnCallback(function (string $url, string $destination) use ($tar_gz): void {
      File::copy($tar_gz, $destination);
    });

    $executable_finder = $this->createStub(ExecutableFinder::class);
    $executable_finder->method('find')->willReturnCallback(fn(string $command): string => '/usr/bin/' . $command);

    $install_command = new InstallCommand();
    $install_command->setExecutableFinder($executable_finder);
    $install_command->setRepositoryDownloader(new RepositoryDownloader($http_client, new Archiver(), NULL, $file_downloader, $commit_fetcher));

    static::applicationInitFromCommand($install_command);
    $this->applicationGet()->setVersion('2.0.0');

    $this->applicationRun(self::tuiOptions([
      InstallCommand::OPTION_NO_INTERACTION => TRUE,
      InstallCommand::OPTION_DESTINATION => self::$sut,
      ...$options,
    ]), [], $expect_failure);

    $this->assertApplicationAnyOutputContainsOrNot($output_assertions);

    if ($expect_failure) {
      $this->assertFileDoesNotExist(self::$sut . '/composer.json', 'The destination changed for an unverified template.');

      return;
    }

    $this->assertFileExists(self::$sut . '/composer.json');
  }

  /**
   * Data provider for testInstallCommandTemplateVerification().
   *
   * @return \Iterator<string, array{0: bool, 1: array<string, bool|string>, 2: array<string, string>, 3: bool, 4: array<string>, 5?: string}>
   *   Test data.
   */
  public static function dataProviderInstallCommandTemplateVerification(): \Iterator {
    yield 'immutable release installs verified' => [
      TRUE,
      [],
      [],
      FALSE,
      ['* Vortex downloaded (2.0.0, commit {commit} verified)', '! bypass', '! Installation failed', '* Installation summary'],
    ];
    yield 'full commit ID installs verified' => [
      FALSE,
      [InstallCommand::OPTION_URI => 'https://github.com/drevops/vortex.git#{commit}'],
      [],
      FALSE,
      ['* commit {commit}', '* verified)', '! bypass', '! Installation failed'],
    ];
    yield 'fork with a full commit ID installs verified' => [
      FALSE,
      [InstallCommand::OPTION_URI => 'https://github.com/acme/vortex-fork.git#{commit}'],
      [],
      FALSE,
      ['* commit {commit}', '* verified)', '! Installation failed'],
    ];
    yield 'branch stops' => [
      FALSE,
      [InstallCommand::OPTION_URI => 'https://github.com/drevops/vortex.git#2.x'],
      [],
      TRUE,
      ['* Unable to verify the template', '* "2.x" is not a published release', '! Vortex downloaded', '! Installation summary', '! Downloading Vortex'],
    ];
    yield 'release not immutable stops' => [
      FALSE,
      [],
      [],
      TRUE,
      ['* Unable to verify the template', '* is not immutable', '* --allow-unverified-template', '! Vortex downloaded', '! Installation summary', '! Downloading Vortex'],
    ];
    yield 'release not immutable, bypassed by the option' => [
      FALSE,
      [RepositoryDownloader::BYPASS_OPTION => TRUE],
      [],
      FALSE,
      ['* Template verification bypass is on: --allow-unverified-template', '* Vortex downloaded (2.0.0, not verified)', '* Installing an unverified template because', '! Installation failed'],
    ];
    yield 'release not immutable, bypassed by the variable' => [
      FALSE,
      [],
      [RepositoryDownloader::BYPASS_ENV => '1'],
      FALSE,
      ['* Template verification bypass is on:', '* VORTEX_CUSTOMIZER_ALLOW_UNVERIFIED_TEMPLATE', '* Vortex downloaded (2.0.0, not verified)', '! Installation failed'],
    ];
    yield 'release not immutable, bypassed by the superseded variable' => [
      FALSE,
      [],
      ['VORTEX_INSTALLER_ALLOW_UNVERIFIED_TEMPLATE' => '1'],
      FALSE,
      ['* Template verification bypass is on: VORTEX_INSTALLER_ALLOW_UNVERIFIED_TEMPLATE', '* Vortex downloaded (2.0.0, not verified)', '! Installation failed'],
    ];
    yield 'immutable release with the bypass set' => [
      TRUE,
      [],
      [RepositoryDownloader::BYPASS_ENV => 'true'],
      FALSE,
      ['* Template verification bypass is on:', '* Vortex downloaded (2.0.0, commit {commit} verified)', '! Installing an unverified template'],
    ];
    yield 'bypass in the destination .env is ignored' => [
      FALSE,
      [],
      [],
      TRUE,
      ['* Unable to verify the template', '! Template verification bypass is on', '! Installation summary'],
      RepositoryDownloader::BYPASS_ENV . "=1\n",
    ];
    yield 'bypass variable set to 0 is off' => [
      FALSE,
      [],
      [RepositoryDownloader::BYPASS_ENV => '0'],
      TRUE,
      ['* Unable to verify the template', '! Template verification bypass is on', '! Installation summary'],
    ];
  }

  /**
   * Test the cross-major compatibility gate.
   */
  #[DataProvider('dataProviderInstallCommandMajorGate')]
  public function testInstallCommandMajorGate(?string $version, string $composer_json, bool $mock_download_fail, string $expected_message): void {
    $executable_finder = $this->createStub(ExecutableFinder::class);
    $executable_finder->method('find')->willReturnCallback(fn(string $command): string => '/usr/bin/' . $command);

    $install_command = new InstallCommand();
    $install_command->setExecutableFinder($executable_finder);

    if ($mock_download_fail) {
      $mock_downloader = $this->createStub(RepositoryDownloader::class);
      $mock_downloader->method('download')->willThrowException(new \RuntimeException('Failed to download Vortex.'));
      $install_command->setRepositoryDownloader($mock_downloader);
    }

    // Pre-populate the destination so it looks like an existing Vortex project:
    // the README badge flags it as a Vortex project and the composer.json
    // 'drevops/vortex-tooling' constraint carries the project's major.
    $this->assertNotFalse(file_put_contents(self::$sut . '/README.md', '[![Vortex](https://img.shields.io/badge/Vortex-1.40.0-65ACBC.svg)](https://github.com/drevops/vortex)'));
    $this->assertNotFalse(file_put_contents(self::$sut . '/composer.json', $composer_json));

    static::applicationInitFromCommand($install_command);

    if ($version !== NULL) {
      $this->applicationGet()->setVersion($version);
    }

    $this->applicationRun([
      '--' . InstallCommand::OPTION_NO_INTERACTION => TRUE,
      '--' . InstallCommand::OPTION_URI => File::dir(static::$root),
      '--' . InstallCommand::OPTION_DESTINATION => self::$sut,
    ], [], TRUE);

    $this->assertApplicationAnyOutputContainsOrNot($expected_message);
  }

  /**
   * Data provider for testInstallCommandMajorGate().
   *
   * @return \Iterator<string, array{(string | null), string, bool, string}>
   *   Test data.
   */
  public static function dataProviderInstallCommandMajorGate(): \Iterator {
    yield 'v1 installer refuses v2 project' => [
      '1.40.0',
      '{"require": {"drevops/vortex-tooling": "^2.0.0"}}',
      FALSE,
      'https://www.vortextemplate.com/v2/install',
    ];
    yield 'v1 installer accepts v1 project' => [
      '1.40.0',
      '{"require": {"drevops/vortex-tooling": "^1.1.0"}}',
      TRUE,
      'Failed to download Vortex.',
    ];
    yield 'unstamped customizer skips gate' => [
      NULL,
      '{"require": {"drevops/vortex-tooling": "^2.0.0"}}',
      TRUE,
      'Failed to download Vortex.',
    ];
    yield 'undetectable project major skips gate' => [
      '1.40.0',
      '{"require": {"php": ">=8.3"}}',
      TRUE,
      'Failed to download Vortex.',
    ];
  }

}
