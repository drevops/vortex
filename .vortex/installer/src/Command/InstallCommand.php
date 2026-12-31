<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Command;

use DrevOps\VortexInstaller\Downloader\Artifact;
use DrevOps\VortexInstaller\Downloader\Downloader;
use DrevOps\VortexInstaller\Downloader\RepositoryDownloader;
use DrevOps\VortexInstaller\Downloader\TemplateVerification;
use DrevOps\VortexInstaller\Prompts\Handlers\Starter;
use DrevOps\VortexInstaller\Prompts\InstallerPresenter;
use DrevOps\VortexInstaller\Prompts\PromptManager;
use DrevOps\VortexInstaller\Runner\CommandRunnerAwareInterface;
use DrevOps\VortexInstaller\Runner\CommandRunnerAwareTrait;
use DrevOps\VortexInstaller\Runner\ExecutableFinderAwareInterface;
use DrevOps\VortexInstaller\Runner\ExecutableFinderAwareTrait;
use DrevOps\VortexInstaller\Runner\RunnerInterface;
use DrevOps\VortexInstaller\Schema\AgentHelp;
use DrevOps\VortexInstaller\Schema\AnswersResolver;
use DrevOps\VortexInstaller\Schema\SchemaGenerator;
use DrevOps\VortexInstaller\Task\Task;
use DrevOps\VortexInstaller\Utils\Config;
use DrevOps\VortexInstaller\Utils\Env;
use DrevOps\VortexInstaller\Utils\File;
use DrevOps\VortexInstaller\Utils\FileManager;
use DrevOps\VortexInstaller\Utils\OptionsResolver;
use DrevOps\VortexInstaller\Utils\Tui;
use DrevOps\VortexInstaller\Utils\Version;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Install command.
 */
class InstallCommand extends Command implements CommandRunnerAwareInterface, ExecutableFinderAwareInterface {

  use CommandRunnerAwareTrait;
  use ExecutableFinderAwareTrait;

  const OPTION_DESTINATION = 'destination';

  const OPTION_ROOT = 'root';

  const OPTION_NO_INTERACTION = 'no-interaction';

  const OPTION_CONFIG = 'config';

  const OPTION_URI = 'uri';

  const OPTION_NO_CLEANUP = 'no-cleanup';

  const OPTION_BUILD = 'build';

  const OPTION_SCHEMA = 'schema';

  const OPTION_VALIDATE = 'validate';

  const OPTION_PROMPTS = 'prompts';

  const OPTION_AGENT_HELP = 'agent-help';

  /**
   * Defines default command name.
   *
   * @var string
   */
  public static $defaultName = 'install';

  /**
   * Defines the configuration object.
   */
  protected Config $config;

  /**
   * The prompt manager.
   */
  protected PromptManager $promptManager;

  /**
   * The installer presenter.
   */
  protected InstallerPresenter $presenter;

  /**
   * The file manager.
   */
  protected FileManager $fileManager;

  /**
   * The repository downloader.
   */
  protected ?RepositoryDownloader $repositoryDownloader = NULL;

  /**
   * The file downloader.
   */
  protected ?Downloader $fileDownloader = NULL;

  /**
   * The artifact representing the repository and reference to install.
   */
  protected Artifact $artifact;

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    $this->setName('install');
    $this->setDescription('Install Vortex from remote or local repository.');
    $this->setHelp(<<<EOF
  <info>Interactively install Vortex from the latest stable release into the current directory:</info>
  php installer.php --destination=.

  <info>Non-interactively install Vortex from the latest stable release into the specified directory:</info>
  php installer.php --no-interaction --destination=path/to/destination

  <info>Install from the latest auto-discovered stable release (default behavior if --uri is specified):</info>
  php installer.php --uri=https://github.com/drevops/vortex.git
  php installer.php --uri=https://github.com/drevops/vortex.git#stable

  <info>Install using repository URL with specific git ref after #:</info>
  php installer.php --uri=https://github.com/drevops/vortex.git#25.11.0
  php installer.php --uri=https://github.com/drevops/vortex.git#v1.2.3
  php installer.php --uri=https://github.com/drevops/vortex.git#main

  <info>Copy GitHub URL directly from your browser:</info>
  php installer.php --uri=https://github.com/drevops/vortex/releases/tag/25.11.0
  php installer.php --uri=https://github.com/drevops/vortex/tree/1.2.3
  php installer.php --uri=https://github.com/drevops/vortex/tree/main
  php installer.php --uri=https://github.com/drevops/vortex/commit/abcd123
EOF
    );
    $this->addOption(self::OPTION_DESTINATION, NULL, InputOption::VALUE_REQUIRED, 'Destination directory. Defaults to the current directory.');
    $this->addOption(self::OPTION_ROOT, NULL, InputOption::VALUE_REQUIRED, 'Path to the root for file path resolution. If not specified, current directory is used.');
    $this->addOption(self::OPTION_NO_INTERACTION, 'n', InputOption::VALUE_NONE, 'Do not ask any interactive question.');
    $this->addOption(self::OPTION_CONFIG, 'c', InputOption::VALUE_REQUIRED, 'A JSON string with options or a path to a JSON file.');
    $this->addOption(self::OPTION_URI, 'l', InputOption::VALUE_REQUIRED, 'Remote or local repository URI with an optional git ref set after @.');
    $this->addOption(self::OPTION_NO_CLEANUP, NULL, InputOption::VALUE_NONE, 'Do not remove installer after successful installation.');
    $this->addOption(self::OPTION_BUILD, 'b', InputOption::VALUE_NONE, 'Run auto-build after installation without prompting.');
    $this->addOption(self::OPTION_PROMPTS, 'p', InputOption::VALUE_REQUIRED, 'A JSON string with prompt answers or a path to a JSON file. Keys are prompt IDs from --schema.');
    $this->addOption(self::OPTION_SCHEMA, NULL, InputOption::VALUE_NONE, 'Output prompt schema as JSON.');
    $this->addOption(self::OPTION_VALIDATE, NULL, InputOption::VALUE_NONE, 'Validate config without installing.');
    $this->addOption(self::OPTION_AGENT_HELP, NULL, InputOption::VALUE_NONE, 'Output instructions for AI agents on how to use the installer.');
    $this->addOption(RepositoryDownloader::BYPASS_OPTION, NULL, InputOption::VALUE_NONE, 'Install a template that no signed release package, immutable release or commit ID pins. Same as setting ' . RepositoryDownloader::BYPASS_ENV . '=1.');
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    if ($input->getOption('help')) {
      $output->write($this->getHelp());

      return Command::SUCCESS;
    }

    if ($input->getOption(self::OPTION_AGENT_HELP)) {
      return $this->handleAgentHelp($output);
    }

    if ($input->getOption(self::OPTION_SCHEMA)) {
      return $this->handleSchema($input, $output);
    }

    if ($input->getOption(self::OPTION_VALIDATE)) {
      return $this->handleValidate($input, $output);
    }

    Tui::init($output);

    // Read before the destination '.env' is loaded, so a committed project
    // file can't turn the template check off.
    $bypass = self::unverifiedBypass($input);

    try {
      OptionsResolver::checkRequirements($this->getExecutableFinder());
      [$this->config, $this->artifact] = OptionsResolver::resolve($input->getOptions());

      Tui::init($output, !$this->config->getNoInteraction());
      $this->promptManager = new PromptManager($this->config);
      $this->presenter = new InstallerPresenter($this->config);
      $this->presenter->setPromptManager($this->promptManager);
      $this->fileManager = new FileManager($this->config);

      $this->presenter->header($this->artifact, $this->getApplication()->getVersion());

      $this->assertMajorCompatibility();
      $this->warnUnknownProjectVersion();

      $this->getRepositoryDownloader()->allowUnverified($bypass);
      if ($bypass !== NULL) {
        Tui::warning(sprintf('Template verification bypass is on: %s is set, so a template that cannot be verified installs with a warning.', $bypass));
      }

      if (!$this->artifact->isDefault()) {
        Task::action(
          label: 'Validating repository and reference',
          action: function (): string {
            $this->getRepositoryDownloader()->validate($this->artifact);
            return 'Repository and reference validated successfully';
          },
          hint: fn(): string => sprintf('Checking repository "%s" and reference "%s"', $this->artifact->getRepo(), $this->artifact->getRef()),
          success: fn(string $return): string => $return
        );
      }

      Tui::pause('Press any key to continue...');

      if (!$this->promptManager->runPrompts()) {
        Tui::info('Aborting project installation. No files were changed.');

        return Command::FAILURE;
      }

      Tui::list($this->promptManager->getResponsesSummary(), 'Installation summary');

      if (!$this->promptManager->shouldProceed()) {
        Tui::info('Aborting project installation. No files were changed.');

        return Command::SUCCESS;
      }

      Tui::info('Starting project installation');

      Task::action(
        label: 'Downloading Vortex',
        action: function (): string {
          $release_prefix = Version::releasePrefix($this->getApplication()->getVersion());
          // The staging directory can be pointed at a reused location, and the
          // download unpacks into it rather than replacing it. Anything a
          // previous run left behind would be treated as shipped by this one.
          $this->fileManager->resetStaging();
          $version = $this->getRepositoryDownloader()->download($this->artifact, $this->config->get(Config::TMP), $release_prefix);
          $this->config->set(Config::VERSION, $version);
          $this->fileManager->snapshotTemplate();
          $this->fileManager->snapshotPreviousTemplate(
            $this->getRepositoryDownloader(),
            $this->artifact,
            function (string $dir, string $ref): void {
              $this->promptManager->renderAsInstalled($dir, $ref);
            },
          );
          return $version;
        },
        hint: fn(): string => sprintf('Downloading from "%s" repository at ref "%s"', $this->artifact->getRepo(), $this->artifact->getRef()),
        success: fn(string $return): string => sprintf('Vortex downloaded (%s%s)', $return, $this->verificationLabel())
      );

      $verification = $this->getRepositoryDownloader()->getVerification();
      if ($verification instanceof TemplateVerification && $verification->needsWarning()) {
        Tui::warning($verification->message);
      }

      foreach ($this->getRepositoryDownloader()->getWarnings() as $warning) {
        Tui::warning($warning);
      }

      Task::action(
        label: 'Customizing Vortex for your project',
        action: fn() => $this->promptManager->runProcessors(),
        success: 'Vortex was customized for your project',
      );

      Task::action(
        label: 'Preparing destination directory',
        action: fn(): array => $this->fileManager->prepareDestination(),
        success: 'Destination directory is ready',
      );

      Task::action(
        label: 'Copying files to the destination directory',
        action: fn() => $this->fileManager->copyFiles($this->promptManager->getAddedFeatures()),
        success: 'Files copied to destination directory',
      );

      Task::action(
        label: 'Preparing demo content',
        action: fn(): string|array => $this->fileManager->prepareDemo($this->getFileDownloader()),
        success: 'Demo content prepared',
      );
    }
    catch (\Exception $exception) {
      $is_quiet = Tui::output()->isQuiet();
      Tui::output()->setVerbosity(OutputInterface::VERBOSITY_NORMAL);

      // A failed task and a rejected answer are already drawn with their
      // message, unless the output was quiet.
      if (!Tui::isDrawn($exception) || $is_quiet) {
        Tui::error('Installation failed with an error: ' . $exception->getMessage());
      }

      return Command::FAILURE;
    }

    $this->presenter->footer($this->fileManager->getRegistryFile(), $this->fileManager->getReportFile(), $this->fileManager->getReportSummary());

    $should_build = TRUE;
    $requested_build = (bool) $this->config->get(Config::BUILD_NOW);
    // Non-interactive: respect the `--build` option.
    if ($this->config->getNoInteraction()) {
      $should_build = $requested_build;
    }
    // Interactive: ask only if `--build` option was not provided.
    elseif (!$requested_build) {
      $should_build = Tui::confirm(
        label: 'Run the site build now?',
        default: (bool) Env::get('VORTEX_INSTALLER_PROMPT_BUILD_NOW', TRUE),
        hint: 'Takes ~5-10 min; output will be streamed. You can skip and run later with: ahoy build',
      );
    }

    if ($should_build) {
      $build_ok = Task::action(
        label: 'Building site',
        action: fn(): bool => $this->runBuildCommand(Tui::output()),
        streaming: TRUE,
      );

      if (!$build_ok) {
        $this->presenter->footerBuildFailed();

        return Command::FAILURE;
      }

      $this->presenter->footerBuildSucceeded();
    }
    else {
      $this->presenter->footerBuildSkipped();
    }

    // Cleanup runs only on successful installation; after a failure the user
    // can re-run the installer.
    register_shutdown_function([$this, 'cleanup']);

    return Command::SUCCESS;
  }

  /**
   * Handle --schema option.
   */
  protected function handleSchema(InputInterface $input, OutputInterface $output): int {
    $generator = new SchemaGenerator(self::handlerDefinitions());
    $schema = $generator->generate();

    $output->write((string) json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    return Command::SUCCESS;
  }

  /**
   * Handle --validate option.
   */
  protected function handleValidate(InputInterface $input, OutputInterface $output): int {
    $prompts_option = $input->getOption(self::OPTION_PROMPTS);

    if (empty($prompts_option) || !is_string($prompts_option)) {
      $output->writeln('The --validate option requires --prompts.');

      return Command::FAILURE;
    }

    $prompts_json = OptionsResolver::readJsonOption($prompts_option, '--prompts');
    $decoded = json_decode($prompts_json);

    if (!$decoded instanceof \stdClass) {
      $output->writeln('Invalid JSON in --prompts. Expected a JSON object.');

      return Command::FAILURE;
    }

    $user_config = json_decode($prompts_json, TRUE);

    [$config] = OptionsResolver::resolve($input->getOptions());
    $result = (new AnswersResolver($config))->resolve($user_config);

    // An empty map encodes as a JSON array unless it is an object.
    $json = array_replace($result, ['resolved' => (object) $result['resolved'], 'origins' => (object) $result['origins']]);

    $output->write((string) json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    return $result['valid'] ? Command::SUCCESS : Command::FAILURE;
  }

  /**
   * Get the handler definitions without a destination to install into.
   *
   * @return array<string, \DrevOps\VortexInstaller\Prompts\Handlers\HandlerInterface>
   *   An associative array of handler instances keyed by handler ID.
   */
  protected static function handlerDefinitions(): array {
    return (new PromptManager(Config::fromString('{}')))->getHandlers();
  }

  /**
   * Handle --agent-help option.
   *
   * Outputs instructions for AI agents on how to use the installer
   * programmatically via --schema and --validate.
   */
  protected function handleAgentHelp(OutputInterface $output): int {
    $output->write(AgentHelp::render());

    return Command::SUCCESS;
  }

  /**
   * Run the 'build' command.
   *
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The output interface.
   *
   * @return bool
   *   TRUE if the build command succeeded, FALSE otherwise.
   */
  protected function runBuildCommand(OutputInterface $output): bool {
    $args = ['--destination' => $this->config->getDestination()];
    if (Starter::isProfileInstall($this->promptManager->getResponses())) {
      $args['--profile'] = '1';
    }

    $runner = $this->getCommandRunner();
    $runner->run('build', args: $args, output: $output);

    return $runner->getExitCode() === RunnerInterface::EXIT_SUCCESS;
  }

  /**
   * Refuse to operate across major versions.
   *
   * Each installer build serves a single major line. Updating an existing
   * project of a different major would cross a breaking boundary, so stop and
   * point the user at the matching installer instead. Fresh installs and
   * projects whose major cannot be determined are treated as compatible.
   *
   * @throws \RuntimeException
   *   When the destination project's major differs from this installer's major.
   */
  protected function assertMajorCompatibility(): void {
    if (!$this->config->isVortexProject()) {
      return;
    }

    $installer_major = Version::major($this->getApplication()->getVersion());
    if ($installer_major === NULL) {
      return;
    }

    $project_major = Version::detectProjectMajor((string) $this->config->getDestination());
    if ($project_major === NULL || $project_major === $installer_major) {
      return;
    }

    throw new \RuntimeException(sprintf(
      'This installer targets Vortex %1$d.x, but the destination is a Vortex %2$d.x project. Update it with the %2$d.x installer instead: https://www.vortextemplate.com/v%2$d/install',
      $installer_major,
      $project_major,
    ));
  }

  /**
   * Warn when new features cannot be told apart from switched off ones.
   */
  protected function warnUnknownProjectVersion(): void {
    if (!$this->config->isVortexProject()) {
      return;
    }

    $ref = Version::detectProjectRef((string) $this->config->getDestination());

    if (Version::minor($ref) !== NULL) {
      return;
    }

    Tui::warning(sprintf('The Vortex badge in README.md holds "%s" instead of a release version, so features added since then stay off unless you select them.', $ref ?? 'an unreadable value'));
  }

  /**
   * Describe the verification result of the downloaded template.
   *
   * @return string
   *   A suffix for the download result line, empty when nothing was checked.
   */
  protected function verificationLabel(): string {
    $verification = $this->getRepositoryDownloader()->getVerification();

    if (!$verification instanceof TemplateVerification) {
      return '';
    }

    return ', ' . $verification->label();
  }

  /**
   * Find the option or variable that allows an unverified template.
   *
   * @param \Symfony\Component\Console\Input\InputInterface $input
   *   The command input.
   *
   * @return string|null
   *   The name of the option or variable that is set, or NULL.
   */
  protected static function unverifiedBypass(InputInterface $input): ?string {
    if ($input->getOption(RepositoryDownloader::BYPASS_OPTION)) {
      return '--' . RepositoryDownloader::BYPASS_OPTION;
    }

    $value = Env::get(RepositoryDownloader::BYPASS_ENV);

    if (is_string($value) && !in_array(strtolower(trim($value)), ['', '0', 'false', 'no'], TRUE)) {
      return RepositoryDownloader::BYPASS_ENV;
    }

    return NULL;
  }

  /**
   * Clean up installer artifacts.
   */
  public function cleanup(): void {
    if ($this->config->get(Config::NO_CLEANUP, FALSE)) {
      return;
    }

    $phar_path = \Phar::running(FALSE);
    if (!empty($phar_path) && File::exists($phar_path)) {
      File::remove($phar_path);
    }
  }

  /**
   * Get the repository downloader.
   *
   * Provides a default RepositoryDownloader instance or returns the injected
   * one.
   *
   * @return \DrevOps\VortexInstaller\Downloader\RepositoryDownloader
   *   The repository downloader.
   */
  protected function getRepositoryDownloader(): RepositoryDownloader {
    return $this->repositoryDownloader ??= new RepositoryDownloader();
  }

  /**
   * Set the repository downloader.
   *
   * @param \DrevOps\VortexInstaller\Downloader\RepositoryDownloader $repository_downloader
   *   The repository downloader.
   */
  public function setRepositoryDownloader(RepositoryDownloader $repository_downloader): void {
    $this->repositoryDownloader = $repository_downloader;
  }

  /**
   * Get the file downloader.
   *
   * Provides a default Downloader instance or returns the injected one.
   *
   * @return \DrevOps\VortexInstaller\Downloader\Downloader
   *   The file downloader.
   */
  protected function getFileDownloader(): Downloader {
    return $this->fileDownloader ??= new Downloader();
  }

  /**
   * Set the file downloader.
   *
   * @param \DrevOps\VortexInstaller\Downloader\Downloader $file_downloader
   *   The file downloader.
   */
  public function setFileDownloader(Downloader $file_downloader): void {
    $this->fileDownloader = $file_downloader;
  }

}
