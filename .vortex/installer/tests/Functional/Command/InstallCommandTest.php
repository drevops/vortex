<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Functional\Command;

use DrevOps\VortexInstaller\Command\BuildCommand;
use DrevOps\VortexInstaller\Command\CheckRequirementsCommand;
use DrevOps\VortexInstaller\Command\InstallCommand;
use DrevOps\VortexInstaller\Downloader\Archiver;
use DrevOps\VortexInstaller\Downloader\Artifact;
use DrevOps\VortexInstaller\Downloader\CommitFetcher;
use DrevOps\VortexInstaller\Downloader\Downloader;
use DrevOps\VortexInstaller\Downloader\ReleaseVerifier;
use DrevOps\VortexInstaller\Downloader\RepositoryDownloader;
use DrevOps\VortexInstaller\Downloader\TemplatePackage;
use DrevOps\VortexInstaller\Logger\FileLoggerInterface;
use DrevOps\VortexInstaller\Prompts\InstallerPresenter;
use DrevOps\VortexInstaller\Runner\ProcessRunner;
use DrevOps\VortexInstaller\Runner\RunnerInterface;
use DrevOps\VortexInstaller\Schema\AgentHelp;
use DrevOps\VortexInstaller\Tests\Functional\FunctionalTestCase;
use DrevOps\VortexInstaller\Tests\Helpers\TuiOutput;
use DrevOps\VortexInstaller\Utils\Config;
use DrevOps\VortexInstaller\Utils\Env;
use DrevOps\VortexInstaller\Utils\File;
use DrevOps\VortexInstaller\Utils\FileManager;
use DrevOps\VortexInstaller\Utils\Git;
use DrevOps\VortexInstaller\Utils\OptionsResolver;
use GuzzleHttp\ClientInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Functional tests for InstallCommand.
 */
#[CoversClass(InstallCommand::class)]
#[CoversClass(InstallerPresenter::class)]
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
    \Closure $build_runner_exit_callback,
    \Closure $check_requirements_runner_exit_callback,
    bool $expect_failure,
    array $output_assertions,
    bool $download_should_fail = FALSE,
    array $env = [],
  ): void {
    static::envSetMultiple($env);

    // 1. Mock ExecutableFinder for InstallCommand (requirements checking).
    $executable_finder = $this->createStub(ExecutableFinder::class);
    $executable_finder->method('find')
      ->willReturnCallback(fn(string $name) => $install_executable_finder_find_callback($name));

    // 2. Mock ProcessRunner for BuildCommand (runs 'ahoy build').
    $build_runner = $this->createStub(ProcessRunner::class);
    $build_runner_command = '';
    $build_runner->method('run')
      ->willReturnCallback(function (string $command) use ($build_runner, &$build_runner_command): ProcessRunner {
        $build_runner_command = $command;
        return $build_runner;
      });
    $build_runner->method('getExitCode')
      ->willReturnCallback(function () use ($build_runner_exit_callback, &$build_runner_command) {
        return $build_runner_exit_callback($build_runner_command);
      });
    // Mock other BuildCommand runner methods.
    $build_runner->method('getOutput')->willReturnCallback(fn(bool $as_array = FALSE): array|string => $as_array ? ['Mock build output line 1', 'Mock build output line 2'] : 'Mock build output');
    $build_runner->method('getCommand')->willReturn('ahoy build');
    $mock_logger = $this->createStub(FileLoggerInterface::class);
    $mock_logger->method('getPath')->willReturn('/tmp/mock.log');
    $build_runner->method('getLogger')->willReturn($mock_logger);
    $build_runner->method('setCwd')->willReturn($build_runner);
    // Mock ExecutableFinder for BuildCommand's ProcessRunner.
    $build_runner->method('getExecutableFinder')->willReturn($executable_finder);

    // 3. Mock ProcessRunner for CheckRequirementsCommand.
    $check_requirements_runner = $this->createStub(ProcessRunner::class);
    $check_requirements_runner_command = '';
    $check_requirements_runner->method('run')
      ->willReturnCallback(function (string $command) use ($check_requirements_runner, &$check_requirements_runner_command): ProcessRunner {
        $check_requirements_runner_command = $command;
        return $check_requirements_runner;
      });
    $check_requirements_runner->method('getOutput')->willReturn('version 1.0.0');
    $check_requirements_runner->method('getExitCode')
      ->willReturnCallback(function () use ($check_requirements_runner_exit_callback, &$check_requirements_runner_command) {
        return $check_requirements_runner_exit_callback($check_requirements_runner_command);
      });
    // Mock ExecutableFinder for CheckRequirementsCommand's ProcessRunner.
    $check_requirements_runner->method('getExecutableFinder')->willReturn($executable_finder);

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

    // Initialize application and register mocked commands.
    static::applicationInitFromCommand($install_command);

    $check_command = new CheckRequirementsCommand();
    $check_command->setExecutableFinder($executable_finder);
    $check_command->setProcessRunner($check_requirements_runner);
    $this->applicationGet()->add($check_command);

    $build_command = new BuildCommand();
    $build_command->setProcessRunner($build_runner);
    $this->applicationGet()->add($build_command);

    $command_inputs['--' . InstallCommand::OPTION_DESTINATION] = self::$sut;

    // Skip the demo database fetch; the installer's tests do not need it, and
    // it keeps the install robust against a VORTEX_FETCH_DB_URL value leaking
    // from another test's process environment.
    Env::put(Config::IS_DEMO_DB_FETCH_SKIP, '1');

    $this->applicationRun($command_inputs, [], $expect_failure);

    if (!empty($output_assertions)) {
      $this->assertApplicationAnyOutputContainsOrNot($output_assertions);
    }
  }

  /**
   * Data provider for testInstallCommand.
   *
   * @return \Iterator<string, array{command_inputs: array<string, mixed>, install_executable_finder_find_callback: \Closure, build_runner_exit_callback: \Closure, check_requirements_runner_exit_callback: \Closure, expect_failure: bool, output_assertions: array<string>, download_should_fail?: bool, env?: array<string, string>}>
   */
  public static function dataProviderInstallCommand(): \Iterator {
    yield 'Install without build flag, skips build' => [
      'command_inputs' => self::tuiOptions([
        InstallCommand::OPTION_NO_INTERACTION => TRUE,
      ]),
      'install_executable_finder_find_callback' => fn(string $command): string => '/usr/bin/' . $command,
      'build_runner_exit_callback' => fn(string $command): int => RunnerInterface::EXIT_SUCCESS,
      'check_requirements_runner_exit_callback' => fn(string $command): int => RunnerInterface::EXIT_SUCCESS,
      'expect_failure' => FALSE,
      'output_assertions' => [
        ...TuiOutput::present([
          TuiOutput::INSTALL_STARTING,
          TuiOutput::INSTALL_DOWNLOADING,
          TuiOutput::INSTALL_CUSTOMIZING,
          TuiOutput::INSTALL_PREPARING_DESTINATION,
          TuiOutput::INSTALL_COPYING_FILES,
          TuiOutput::INSTALL_PREPARING_DEMO,
          TuiOutput::FOOTER_FINISHED_INSTALLING,
          TuiOutput::FOOTER_GIT_ADD,
          TuiOutput::FOOTER_GIT_COMMIT,
          TuiOutput::FOOTER_READY_TO_BUILD,
          TuiOutput::FOOTER_BUILD_THE_SITE,
          TuiOutput::FOOTER_AHOY_BUILD,
          TuiOutput::POSTBUILD_SETUP_GHA,
        ]),
        ...TuiOutput::absent([
          TuiOutput::INSTALL_BUILDING,
          TuiOutput::FOOTER_SITE_READY,
        ]),
        '* Vortex downloaded (develop, local repository)',
      ],
    ];
    yield 'Install with config JSON string succeeds' => [
      'command_inputs' => self::tuiOptions([
        InstallCommand::OPTION_NO_INTERACTION => TRUE,
        InstallCommand::OPTION_CONFIG => '{"VORTEX_PROJECT_NAME":"test_project"}',
      ]),
      'install_executable_finder_find_callback' => fn(string $command): string => '/usr/bin/' . $command,
      'build_runner_exit_callback' => fn(string $command): int => RunnerInterface::EXIT_SUCCESS,
      'check_requirements_runner_exit_callback' => fn(string $command): int => RunnerInterface::EXIT_SUCCESS,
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
      'build_runner_exit_callback' => fn(string $command): int => RunnerInterface::EXIT_SUCCESS,
      'check_requirements_runner_exit_callback' => fn(string $command): int => RunnerInterface::EXIT_SUCCESS,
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
      'build_runner_exit_callback' => fn(string $command): int => RunnerInterface::EXIT_SUCCESS,
      'check_requirements_runner_exit_callback' => fn(string $command): int => RunnerInterface::EXIT_SUCCESS,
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

      'build_runner_exit_callback' => fn(string $command): int => RunnerInterface::EXIT_SUCCESS,
      'check_requirements_runner_exit_callback' => fn(string $command): int => RunnerInterface::EXIT_SUCCESS,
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

      'build_runner_exit_callback' => fn(string $command): int => RunnerInterface::EXIT_SUCCESS,
      'check_requirements_runner_exit_callback' => fn(string $command): int => RunnerInterface::EXIT_SUCCESS,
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
      'build_runner_exit_callback' => fn(string $command): int => RunnerInterface::EXIT_SUCCESS,
      'check_requirements_runner_exit_callback' => fn(string $command): int => RunnerInterface::EXIT_SUCCESS,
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
      'build_runner_exit_callback' => fn(string $command): int => RunnerInterface::EXIT_SUCCESS,
      'check_requirements_runner_exit_callback' => fn(string $command): int => RunnerInterface::EXIT_SUCCESS,
      'expect_failure' => TRUE,
      'output_assertions' => [
        ...TuiOutput::present([
          TuiOutput::INSTALL_STARTING,
          TuiOutput::INSTALL_DOWNLOADING,
          TuiOutput::INSTALL_ERROR_DOWNLOAD_FAILED,
        ]),
        ...TuiOutput::absent([
          TuiOutput::INSTALL_ERROR_PREFIX,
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
      'build_runner_exit_callback' => fn(string $command): int => RunnerInterface::EXIT_SUCCESS,
      'check_requirements_runner_exit_callback' => fn(string $command): int => RunnerInterface::EXIT_SUCCESS,
      'expect_failure' => TRUE,
      'output_assertions' => [
        ...TuiOutput::present([
          TuiOutput::INSTALL_ERROR_PREFIX . ' ' . TuiOutput::INSTALL_ERROR_DOWNLOAD_FAILED,
        ]),
      ],
      'download_should_fail' => TRUE,
    ];
    yield 'Rejected environment answer' => [
      'command_inputs' => self::tuiOptions([
        InstallCommand::OPTION_NO_INTERACTION => TRUE,
      ]),
      'install_executable_finder_find_callback' => fn(string $command): string => '/usr/bin/' . $command,
      'build_runner_exit_callback' => fn(string $command): int => RunnerInterface::EXIT_SUCCESS,
      'check_requirements_runner_exit_callback' => fn(string $command): int => RunnerInterface::EXIT_SUCCESS,
      'expect_failure' => TRUE,
      'output_assertions' => [
        ...TuiOutput::present([
          TuiOutput::INSTALL_ERROR_PREFIX,
          TuiOutput::INSTALL_ERROR_MACHINE_NAME_REJECTED,
        ]),
        ...TuiOutput::absent([
          TuiOutput::INSTALL_STARTING,
        ]),
      ],
      'env' => ['VORTEX_INSTALLER_PROMPT_MACHINE_NAME' => 'Not Valid'],
    ];
    // -----------------------------------------------------------------------
    // Sub-commands: build with check-requirements.
    // -----------------------------------------------------------------------
    yield 'Install with build flag succeeds' => [
      'command_inputs' => self::tuiOptions([
        InstallCommand::OPTION_NO_INTERACTION => TRUE,
        InstallCommand::OPTION_BUILD => TRUE,
      ]),
      'install_executable_finder_find_callback' => fn(string $command): string => '/usr/bin/' . $command,
      'build_runner_exit_callback' => TuiOutput::buildRunnerSuccess(),
      'check_requirements_runner_exit_callback' => TuiOutput::checkRequirementsSuccess(),
      'expect_failure' => FALSE,
      'output_assertions' => [
        ...TuiOutput::present([
          TuiOutput::INSTALL_STARTING,
          TuiOutput::INSTALL_DOWNLOADING,
          TuiOutput::INSTALL_CUSTOMIZING,
          TuiOutput::INSTALL_PREPARING_DESTINATION,
          TuiOutput::INSTALL_COPYING_FILES,
          TuiOutput::INSTALL_PREPARING_DEMO,
          TuiOutput::INSTALL_BUILDING,
          TuiOutput::INSTALL_BUILD_SUCCESS,
          TuiOutput::FOOTER_FINISHED_INSTALLING,
          TuiOutput::FOOTER_GIT_ADD,
          TuiOutput::FOOTER_GIT_COMMIT,
          TuiOutput::FOOTER_SITE_READY,
          TuiOutput::FOOTER_GET_SITE_INFO,
          TuiOutput::FOOTER_AHOY_INFO,
          TuiOutput::INSTALL_LOGIN,
          TuiOutput::FOOTER_AHOY_LOGIN,
          TuiOutput::POSTBUILD_SETUP_GHA,
        ]),
        ...TuiOutput::absent([
          TuiOutput::FOOTER_READY_TO_BUILD,
          TuiOutput::FOOTER_BUILD_ERRORS,
        ]),
      ],
    ];
    yield 'Install with build flag and profile starter succeeds' => [
      'command_inputs' => self::tuiOptions([
        InstallCommand::OPTION_NO_INTERACTION => TRUE,
        InstallCommand::OPTION_BUILD => TRUE,
        InstallCommand::OPTION_CONFIG => '{"VORTEX_STARTER":"install_profile_core"}',
      ]),
      'install_executable_finder_find_callback' => fn(string $command): string => '/usr/bin/' . $command,
      'build_runner_exit_callback' => TuiOutput::buildRunnerSuccessProfile(),
      'check_requirements_runner_exit_callback' => TuiOutput::checkRequirementsSuccess(),
      'expect_failure' => FALSE,
      'output_assertions' => [
          // Install command output - should be present.
        ...TuiOutput::present([
          TuiOutput::INSTALL_STARTING,
          TuiOutput::INSTALL_DOWNLOADING,
          TuiOutput::INSTALL_CUSTOMIZING,
          TuiOutput::INSTALL_PREPARING_DESTINATION,
          TuiOutput::INSTALL_COPYING_FILES,
          TuiOutput::INSTALL_PREPARING_DEMO,
          TuiOutput::INSTALL_BUILDING,
        ]),
          // Check requirements output - should be present.
        ...TuiOutput::present([
          TuiOutput::CHECK_REQUIREMENTS_CHECKING_DOCKER,
          TuiOutput::CHECK_REQUIREMENTS_CHECKING_DOCKER_COMPOSE,
          TuiOutput::CHECK_REQUIREMENTS_CHECKING_AHOY,
          TuiOutput::CHECK_REQUIREMENTS_CHECKING_PYGMY,
          TuiOutput::CHECK_REQUIREMENTS_DOCKER_AVAILABLE,
          TuiOutput::CHECK_REQUIREMENTS_DOCKER_COMPOSE_AVAILABLE,
          TuiOutput::CHECK_REQUIREMENTS_AHOY_AVAILABLE,
          TuiOutput::CHECK_REQUIREMENTS_PYGMY_RUNNING,
          TuiOutput::CHECK_REQUIREMENTS_ALL_MET,
        ]),
          // Build output (profile) - should be present.
        ...TuiOutput::present([
          TuiOutput::BUILD_ASSEMBLE_DOCKER,
          TuiOutput::BUILD_ASSEMBLE_COMPOSER,
          TuiOutput::BUILD_ASSEMBLE_NPM,
          TuiOutput::BUILD_PROVISION_START,
          TuiOutput::BUILD_PROVISION_PROJECT_INFO,
          TuiOutput::BUILD_PROVISION_TYPE_PROFILE,
          TuiOutput::BUILD_PROVISION_END,
        ]),
          // Final install output - should be present.
        ...TuiOutput::present([
          TuiOutput::INSTALL_BUILD_SUCCESS,
          TuiOutput::FOOTER_FINISHED_INSTALLING,
          TuiOutput::FOOTER_GIT_ADD,
          TuiOutput::FOOTER_GIT_COMMIT,
          TuiOutput::FOOTER_SITE_READY,
          TuiOutput::FOOTER_GET_SITE_INFO,
          TuiOutput::FOOTER_AHOY_INFO,
          TuiOutput::INSTALL_LOGIN,
          TuiOutput::FOOTER_AHOY_LOGIN,
          TuiOutput::POSTBUILD_SETUP_GHA,
        ]),
          // Negative assertions - should be absent.
        ...TuiOutput::absent([
          TuiOutput::BUILD_PROVISION_TYPE_DB,
          TuiOutput::INSTALL_BUILD_FAILED,
          TuiOutput::INSTALL_EXIT_CODE,
          TuiOutput::CHECK_REQUIREMENTS_MISSING,
          TuiOutput::CHECK_REQUIREMENTS_DOCKER_MISSING,
          TuiOutput::CHECK_REQUIREMENTS_DOCKER_COMPOSE_MISSING,
          TuiOutput::CHECK_REQUIREMENTS_AHOY_MISSING,
          TuiOutput::CHECK_REQUIREMENTS_PYGMY_NOT_RUNNING,
          TuiOutput::FOOTER_READY_TO_BUILD,
          TuiOutput::FOOTER_BUILD_ERRORS,
        ]),
      ],
    ];
    yield 'Install with build flag fails' => [
      'command_inputs' => self::tuiOptions([
        InstallCommand::OPTION_NO_INTERACTION => TRUE,
        InstallCommand::OPTION_BUILD => TRUE,
      ]),
      'install_executable_finder_find_callback' => fn(string $command): string => '/usr/bin/' . $command,
      'build_runner_exit_callback' => TuiOutput::buildRunnerFailure(),
      'check_requirements_runner_exit_callback' => TuiOutput::checkRequirementsSuccess(),
      'expect_failure' => TRUE,
      'output_assertions' => [
        ...TuiOutput::present([
          TuiOutput::INSTALL_STARTING,
          TuiOutput::INSTALL_DOWNLOADING,
          TuiOutput::INSTALL_CUSTOMIZING,
          TuiOutput::INSTALL_PREPARING_DESTINATION,
          TuiOutput::INSTALL_COPYING_FILES,
          TuiOutput::INSTALL_PREPARING_DEMO,
          TuiOutput::INSTALL_BUILDING,
          TuiOutput::INSTALL_BUILD_FAILED,
          TuiOutput::FOOTER_FINISHED_INSTALLING,
          TuiOutput::FOOTER_GIT_ADD,
          TuiOutput::FOOTER_GIT_COMMIT,
          TuiOutput::FOOTER_BUILD_ERRORS,
          TuiOutput::FOOTER_BUILD_FAILED_MESSAGE,
          TuiOutput::FOOTER_TROUBLESHOOTING,
          TuiOutput::FOOTER_CHECK_LOGS,
          TuiOutput::FOOTER_AHOY_BUILD,
          TuiOutput::FOOTER_DIAGNOSTICS,
        ]),
        ...TuiOutput::absent([
          TuiOutput::INSTALL_BUILD_SUCCESS,
          TuiOutput::FOOTER_SITE_READY,
          TuiOutput::FOOTER_READY_TO_BUILD,
        ]),
      ],
    ];
    yield 'Install with build flag and requirements of check-requirements command check fails' => [
      'command_inputs' => self::tuiOptions([
        InstallCommand::OPTION_NO_INTERACTION => TRUE,
        InstallCommand::OPTION_BUILD => TRUE,
      ]),
      'install_executable_finder_find_callback' => fn(string $command): string => '/usr/bin/' . $command,
      'build_runner_exit_callback' => TuiOutput::buildRunnerSuccess(),
      'check_requirements_runner_exit_callback' => TuiOutput::checkRequirementsFailure(),
      'expect_failure' => TRUE,
      'output_assertions' => [
        ...TuiOutput::present([
          TuiOutput::INSTALL_STARTING,
          TuiOutput::INSTALL_DOWNLOADING,
          TuiOutput::INSTALL_CUSTOMIZING,
          TuiOutput::INSTALL_PREPARING_DESTINATION,
          TuiOutput::INSTALL_COPYING_FILES,
          TuiOutput::INSTALL_PREPARING_DEMO,
          TuiOutput::INSTALL_BUILDING,
          TuiOutput::BUILD_CHECKING_REQUIREMENTS,
          TuiOutput::CHECK_REQUIREMENTS_MISSING,
        ]),
        ...TuiOutput::absent([
          TuiOutput::CHECK_REQUIREMENTS_ALL_MET,
          TuiOutput::INSTALL_BUILD_SUCCESS,
        ]),
      ],
    ];
  }

  /**
   * Test the template verification of a remote installation.
   */
  #[DataProvider('dataProviderInstallCommandTemplateVerification')]
  public function testInstallCommandTemplateVerification(bool $immutable, array $options, array $env, bool $expect_failure, array $output_assertions, string $dotenv = '', string $package = 'valid'): void {
    static::envUnset(RepositoryDownloader::BYPASS_ENV);
    static::envSetMultiple($env);

    if ($dotenv !== '') {
      File::dump(self::$sut . '/.env', $dotenv);
    }
    Env::put(Config::IS_DEMO_DB_FETCH_SKIP, '1');

    $git = new Git(static::$root);
    $head = $git->getLastCommitId()->toString();
    $tar_gz = self::$tmp . '/template.tar.gz';
    $git->run('archive', '--format=tar.gz', '--prefix=vortex/', 'HEAD', '-o', $tar_gz);
    $package_tar_gz = self::$tmp . '/vortex-template-1.43.0.tar.gz';
    $git->run('archive', '--format=tar.gz', 'HEAD', '-o', $package_tar_gz);
    $package_checksum = $package === 'changed' ? str_repeat('a', 64) : (string) hash_file('sha256', $package_tar_gz);

    $options = array_map(fn(mixed $value): mixed => is_string($value) ? str_replace(['{commit}', '{short_commit}'], [$head, substr($head, 0, 7)], $value) : $value, $options);
    $output_assertions = array_map(fn(string $assertion): string => str_replace('{commit}', substr($head, 0, 7), $assertion), $output_assertions);

    $release_json = (string) json_encode([['tag_name' => '1.43.0', 'draft' => FALSE, 'immutable' => $immutable]]);
    $http_client = $this->createStub(ClientInterface::class);
    $tag_json = (string) json_encode(['tag_name' => '1.43.0', 'draft' => FALSE, 'immutable' => $immutable]);
    $http_client->method('request')->willReturnCallback(function (string $method, string $url) use ($release_json, $tag_json, $head): ResponseInterface {
      $is_release = str_ends_with($url, '/releases/tags/1.43.0');
      $contents = match (TRUE) {
        $is_release => $tag_json,
        str_contains($url, '/commits/') => (string) json_encode(['sha' => $head]),
        default => $release_json,
      };
      $body = $this->createStub(StreamInterface::class);
      $body->method('getContents')->willReturn($contents);
      $response = $this->createStub(ResponseInterface::class);
      $response->method('getBody')->willReturn($body);
      $response->method('getStatusCode')->willReturn(str_contains($url, '/releases/tags/') && !$is_release ? 404 : 200);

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
    $file_downloader->method('download')->willReturnCallback(function (string $url, string $destination) use ($tar_gz, $package_tar_gz, $package_checksum, $package): void {
      if (str_ends_with($url, '/releases/download/1.43.0/SHA256SUMS')) {
        File::dump($destination, $package === 'missing' ? str_repeat('b', 64) . "  installer.php\n" : $package_checksum . '  ' . basename($package_tar_gz) . "\n");

        return;
      }

      File::copy(str_contains($url, '/releases/download/') ? $package_tar_gz : $tar_gz, $destination);
    });

    // The key that signs a release is not available to a test, so the package
    // is checked as on a machine without GnuPG.
    $gnupg_finder = $this->createStub(ExecutableFinder::class);
    $gnupg_finder->method('find')->willReturn(NULL);
    $template_package = new TemplatePackage($file_downloader, new ReleaseVerifier(), $gnupg_finder);

    $executable_finder = $this->createStub(ExecutableFinder::class);
    $executable_finder->method('find')->willReturnCallback(fn(string $command): string => '/usr/bin/' . $command);

    $install_command = new InstallCommand();
    $install_command->setExecutableFinder($executable_finder);
    $install_command->setRepositoryDownloader(new RepositoryDownloader($http_client, new Archiver(), NULL, $file_downloader, $commit_fetcher, $template_package));

    static::applicationInitFromCommand($install_command);
    $this->applicationGet()->setVersion('1.43.0');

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
   * @return \Iterator<string, array{0: bool, 1: array<string, bool|string>, 2: array<string, string>, 3: bool, 4: array<string>, 5?: string, 6?: string}>
   *   Test data.
   */
  public static function dataProviderInstallCommandTemplateVerification(): \Iterator {
    yield 'immutable release installs verified' => [
      TRUE,
      [],
      [],
      FALSE,
      ['* Vortex downloaded (1.43.0, package checksum verified)', '* was not checked with GnuPG', '! bypass', '! Installation failed'],
    ];
    yield 'release tag installs verified' => [
      TRUE,
      [InstallCommand::OPTION_URI => 'https://github.com/drevops/vortex.git#1.43.0'],
      [],
      FALSE,
      ['* Vortex downloaded (1.43.0, package checksum verified)', '! Installation failed'],
    ];
    yield 'changed package stops' => [
      TRUE,
      [],
      [],
      TRUE,
      ['* failed verification', '* does not match its checksum', '! Vortex downloaded'],
      '',
      'changed',
    ];
    yield 'changed package with the bypass set stops' => [
      TRUE,
      [RepositoryDownloader::BYPASS_OPTION => TRUE],
      [],
      TRUE,
      ['* failed verification', '! Vortex downloaded'],
      '',
      'changed',
    ];
    yield 'release without a package stops' => [
      TRUE,
      [],
      [],
      TRUE,
      ['* Unable to verify the template', '* has no signed', '! Vortex downloaded'],
      '',
      'missing',
    ];
    yield 'full commit ID installs with a warning' => [
      FALSE,
      [InstallCommand::OPTION_URI => 'https://github.com/drevops/vortex.git#{commit}'],
      [],
      FALSE,
      ['* {commit}, not signed)', '* The template is not signed', '! verified)', '! bypass', '! Installation failed'],
    ];
    yield 'short commit ID installs with a warning' => [
      FALSE,
      [InstallCommand::OPTION_URI => 'https://github.com/drevops/vortex.git#{short_commit}'],
      [],
      FALSE,
      ['* {commit}, not signed)', '* The template is not signed', '! verified)', '! bypass', '! Installation failed'],
    ];
    yield 'fork with a full commit ID installs with a warning' => [
      FALSE,
      [InstallCommand::OPTION_URI => 'https://github.com/acme/vortex-fork.git#{commit}'],
      [],
      FALSE,
      ['* {commit}, not signed)', '* The template is not signed', '! verified)', '! Installation failed'],
    ];
    yield 'branch stops' => [
      FALSE,
      [InstallCommand::OPTION_URI => 'https://github.com/drevops/vortex.git#main'],
      [],
      TRUE,
      ['* Unable to verify the template', '* "main" is not a published release', '! Vortex downloaded'],
    ];
    yield 'release not immutable stops' => [
      FALSE,
      [],
      [],
      TRUE,
      ['* Unable to verify the template', '* is not immutable', '* --allow-unverified-template', '! Vortex downloaded'],
    ];
    yield 'release not immutable, bypassed by the option' => [
      FALSE,
      [RepositoryDownloader::BYPASS_OPTION => TRUE],
      [],
      FALSE,
      ['* Template verification bypass is on: --allow-unverified-template', '* Vortex downloaded (1.43.0, not verified)', '* Installing an unverified template because', '! Installation failed'],
    ];
    yield 'release not immutable, bypassed by the variable' => [
      FALSE,
      [],
      [RepositoryDownloader::BYPASS_ENV => '1'],
      FALSE,
      ['* Template verification bypass is on:', '* VORTEX_INSTALLER_ALLOW_UNVERIFIED_TEMPLATE', '* Vortex downloaded (1.43.0, not verified)', '! Installation failed'],
    ];
    yield 'immutable release with the bypass set' => [
      TRUE,
      [],
      [RepositoryDownloader::BYPASS_ENV => 'true'],
      FALSE,
      ['* Template verification bypass is on:', '* Vortex downloaded (1.43.0, package checksum verified)', '! Installing an unverified template'],
    ];
    yield 'bypass in the destination .env is ignored' => [
      FALSE,
      [],
      [],
      TRUE,
      ['* Unable to verify the template', '! Template verification bypass is on'],
      RepositoryDownloader::BYPASS_ENV . "=1\n",
    ];
    yield 'bypass variable set to 0 is off' => [
      FALSE,
      [],
      [RepositoryDownloader::BYPASS_ENV => '0'],
      TRUE,
      ['* Unable to verify the template', '! Template verification bypass is on'],
    ];
  }

  /**
   * Test that an update turns on features newer than the project's version.
   */
  #[DataProvider('dataProviderInstallCommandUpdateFeatures')]
  public function testInstallCommandUpdateFeatures(string $version, bool $expect_feature, array $output_assertions): void {
    $executable_finder = $this->createStub(ExecutableFinder::class);
    $executable_finder->method('find')->willReturnCallback(fn(string $command): string => '/usr/bin/' . $command);

    $install_command = new InstallCommand();
    $install_command->setExecutableFinder($executable_finder);
    // The badge versions are not references of this repository, so its last
    // commit stands in for the version the project runs, which is the only
    // download that skips verification.
    $install_command->setRepositoryDownloader(new class() extends RepositoryDownloader {

      public function download(Artifact $artifact, ?string $destination = NULL, ?string $release_prefix = NULL, bool $verify = TRUE): string {
        return parent::download($verify ? $artifact : Artifact::create($artifact->getRepo(), self::REF_HEAD), $destination, $release_prefix, $verify);
      }

    });

    File::dump(self::$sut . '/README.md', sprintf('[![Vortex](https://img.shields.io/badge/Vortex-%s-65ACBC.svg)](https://github.com/drevops/vortex)', $version));
    File::dump(self::$sut . '/.github/workflows/build-test-deploy.yml', "jobs:\n  build: {}\n");
    File::dump(self::$sut . '/.github/workflows/audit.yml', "jobs:\n  audit: {}\n");

    static::applicationInitFromCommand($install_command);

    $this->applicationRun(self::tuiOptions([
      InstallCommand::OPTION_NO_INTERACTION => TRUE,
      InstallCommand::OPTION_URI => File::dir(static::$root),
      InstallCommand::OPTION_DESTINATION => self::$sut,
    ]));

    $this->assertApplicationAnyOutputContainsOrNot($output_assertions);

    $reports = glob(self::$sut . '/.artifacts/vortex-update-*/install-*.md') ?: [];
    $this->assertCount(1, $reports);

    if ($expect_feature) {
      $this->assertFileContainsString(self::$sut . '/.github/workflows/audit.yml', 'github/codeql-action/init');
      $this->assertFileContainsString($reports[0], '- Scan code for vulnerabilities with CodeQL');
    }
    else {
      $this->assertFileNotContainsString(self::$sut . '/.github/workflows/audit.yml', 'github/codeql-action/init');
      $this->assertFileNotContainsString($reports[0], 'CodeQL');
    }
  }

  /**
   * Data provider for testInstallCommandUpdateFeatures().
   *
   * @return \Iterator<string, array{string, bool, array<string>}>
   *   Test data.
   */
  public static function dataProviderInstallCommandUpdateFeatures(): \Iterator {
    yield 'feature newer than the project' => ['1.42.0', TRUE, ['! instead of a release version']];
    yield 'feature the project switched off' => ['1.43.0', FALSE, ['! instead of a release version']];
    yield 'badge with a commit SHA' => ['0123456789abcdef0123456789abcdef01234567', FALSE, ['* instead of a release version']];
  }

  /**
   * Test that an update stops when the previous version is not available.
   */
  #[DataProvider('dataProviderInstallCommandUpdateStopsWithoutPreviousVersion')]
  public function testInstallCommandUpdateStopsWithoutPreviousVersion(string $version, array $output_assertions): void {
    $executable_finder = $this->createStub(ExecutableFinder::class);
    $executable_finder->method('find')->willReturnCallback(fn(string $command): string => '/usr/bin/' . $command);

    $install_command = new InstallCommand();
    $install_command->setExecutableFinder($executable_finder);

    $files = [
      '.ahoy.yml' => "# Project content.\n",
      'README.md' => sprintf('[![Vortex](https://img.shields.io/badge/Vortex-%s-65ACBC.svg)](https://github.com/drevops/vortex)', $version),
      'scripts/vortex/legacy.sh' => "echo legacy\n",
    ];
    foreach ($files as $path => $contents) {
      File::dump(self::$sut . '/' . $path, $contents);
    }

    static::applicationInitFromCommand($install_command);

    $this->applicationRun(self::tuiOptions([
      InstallCommand::OPTION_NO_INTERACTION => TRUE,
      InstallCommand::OPTION_URI => File::dir(static::$root),
      InstallCommand::OPTION_DESTINATION => self::$sut,
    ]), [], TRUE);

    $this->assertApplicationAnyOutputContainsOrNot($output_assertions);

    $actual = [];
    foreach (File::scandir(self::$sut) as $file) {
      $path = ltrim(str_replace(File::toForwardSlashes(self::$sut), '', File::toForwardSlashes($file)), '/');
      $actual[$path] = File::read($file);
    }
    ksort($actual);

    $this->assertSame($files, $actual, 'The project files are the same as before the update.');
    $this->assertDirectoryDoesNotExist(self::$sut . '/.git', 'The destination was not prepared.');
  }

  /**
   * Data provider for testInstallCommandUpdateStopsWithoutPreviousVersion().
   *
   * @return \Iterator<string, array{string, array<string>}>
   *   Test data.
   */
  public static function dataProviderInstallCommandUpdateStopsWithoutPreviousVersion(): \Iterator {
    yield 'version not in the repository' => ['1.999.0', ['* Unable to download and prepare Vortex "1.999.0"', '* Reference "1.999.0" not found', '! Finished updating Vortex']];
    yield 'version that is not a reference' => ['not%20a%20reference', ['* Unable to read the Vortex version', '! Finished updating Vortex']];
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
    File::dump(self::$sut . '/README.md', '[![Vortex](https://img.shields.io/badge/Vortex-1.40.0-65ACBC.svg)](https://github.com/drevops/vortex)');
    File::dump(self::$sut . '/composer.json', $composer_json);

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
    yield 'unstamped installer skips gate' => [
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
