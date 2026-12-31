<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Prompts;

use AlexSkrypnyk\Prompty\Prompty;
use DrevOps\VortexInstaller\Prompts\Handlers\AbstractHandler;
use DrevOps\VortexInstaller\Prompts\Handlers\AiCodeInstructions;
use DrevOps\VortexInstaller\Prompts\Handlers\AiCodeReview;
use DrevOps\VortexInstaller\Prompts\Handlers\AssignAuthorPr;
use DrevOps\VortexInstaller\Prompts\Handlers\CiProvider;
use DrevOps\VortexInstaller\Prompts\Handlers\CodeCoverageProvider;
use DrevOps\VortexInstaller\Prompts\Handlers\CodeProvider;
use DrevOps\VortexInstaller\Prompts\Handlers\Codeql;
use DrevOps\VortexInstaller\Prompts\Handlers\CustomModules;
use DrevOps\VortexInstaller\Prompts\Handlers\DatabaseFetchSource;
use DrevOps\VortexInstaller\Prompts\Handlers\DatabaseImage;
use DrevOps\VortexInstaller\Prompts\Handlers\DependencyUpdatesAutomerge;
use DrevOps\VortexInstaller\Prompts\Handlers\DependencyUpdatesProvider;
use DrevOps\VortexInstaller\Prompts\Handlers\DeployTypes;
use DrevOps\VortexInstaller\Prompts\Handlers\Domain;
use DrevOps\VortexInstaller\Prompts\Handlers\FrontendBuild;
use DrevOps\VortexInstaller\Prompts\Handlers\Gitleaks;
use DrevOps\VortexInstaller\Prompts\Handlers\HandlerInterface;
use DrevOps\VortexInstaller\Prompts\Handlers\HostingProjectName;
use DrevOps\VortexInstaller\Prompts\Handlers\HostingProvider;
use DrevOps\VortexInstaller\Prompts\Handlers\LabelMergeConflictsPr;
use DrevOps\VortexInstaller\Prompts\Handlers\Lighthouse;
use DrevOps\VortexInstaller\Prompts\Handlers\MachineName;
use DrevOps\VortexInstaller\Prompts\Handlers\Migration;
use DrevOps\VortexInstaller\Prompts\Handlers\MigrationFetchSource;
use DrevOps\VortexInstaller\Prompts\Handlers\MigrationImage;
use DrevOps\VortexInstaller\Prompts\Handlers\ModulePrefix;
use DrevOps\VortexInstaller\Prompts\Handlers\Modules;
use DrevOps\VortexInstaller\Prompts\Handlers\Name;
use DrevOps\VortexInstaller\Prompts\Handlers\NotificationChannels;
use DrevOps\VortexInstaller\Prompts\Handlers\Org;
use DrevOps\VortexInstaller\Prompts\Handlers\OrgMachineName;
use DrevOps\VortexInstaller\Prompts\Handlers\PreserveDocsProject;
use DrevOps\VortexInstaller\Prompts\Handlers\Profile;
use DrevOps\VortexInstaller\Prompts\Handlers\ProfileCustom;
use DrevOps\VortexInstaller\Prompts\Handlers\ProvisionType;
use DrevOps\VortexInstaller\Prompts\Handlers\ReleaseFlow;
use DrevOps\VortexInstaller\Prompts\Handlers\Services;
use DrevOps\VortexInstaller\Prompts\Handlers\Starter;
use DrevOps\VortexInstaller\Prompts\Handlers\Storybook;
use DrevOps\VortexInstaller\Prompts\Handlers\TestAfterLint;
use DrevOps\VortexInstaller\Prompts\Handlers\Theme;
use DrevOps\VortexInstaller\Prompts\Handlers\ThemeCustom;
use DrevOps\VortexInstaller\Prompts\Handlers\Timezone;
use DrevOps\VortexInstaller\Prompts\Handlers\Tools;
use DrevOps\VortexInstaller\Prompts\Handlers\VersionScheme;
use DrevOps\VortexInstaller\Prompts\Handlers\VisualRegression;
use DrevOps\VortexInstaller\Prompts\Handlers\Webroot;
use DrevOps\VortexInstaller\Schema\SchemaValidator;
use DrevOps\VortexInstaller\Utils\Config;
use DrevOps\VortexInstaller\Utils\Converter;
use DrevOps\VortexInstaller\Utils\File;
use DrevOps\VortexInstaller\Utils\Tui;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Centralized place for providing prompts and their processing.
 */
class PromptManager {

  /**
   * Array of responses.
   */
  protected array $responses = [];

  /**
   * Answers to the prompts that were asked, keyed by prompt ID.
   *
   * @var array<string, mixed>
   */
  protected array $answers = [];

  /**
   * Responses describing the destination as the handlers found it.
   */
  protected array $discoveredResponses = [];

  /**
   * Array of handlers.
   *
   * @var array<string, \DrevOps\VortexInstaller\Prompts\Handlers\HandlerInterface>
   */
  protected array $handlers = [];

  /**
   * PromptManager constructor.
   *
   * @param \DrevOps\VortexInstaller\Utils\Config $config
   *   The installer config.
   */
  public function __construct(
    protected Config $config,
  ) {
    $this->initHandlers();
    $this->resolvePromptOverrides();
  }

  /**
   * Run prompts to get responses.
   *
   * In non-interactive mode, each prompt returns its default, which includes
   * values discovered from the existing codebase.
   *
   * @return bool
   *   TRUE when every prompt was answered, FALSE when the user cancelled one.
   */
  public function runPrompts(): bool {
    // Quiet the TUI output in non-interactive mode; the original verbosity is
    // restored after the prompts complete.
    $original_verbosity = Tui::output()->getVerbosity();
    if ($this->config->getNoInteraction()) {
      Tui::output()->setVerbosity(OutputInterface::VERBOSITY_QUIET);
    }

    // Each handler decides whether its step is asked and what it shows, so
    // the chain declares only the order, the sections and the nesting.
    $h = $this->handlers;

    // phpcs:disable Drupal.WhiteSpace.ObjectOperatorIndent -- Indentation follows the nesting of the steps.
    $flow = Prompty::flow()
      ->section('General information')
        ->add($h[Name::id()])
        ->add($h[MachineName::id()])
        ->add($h[Org::id()])
        ->add($h[OrgMachineName::id()])
        ->add($h[Domain::id()])
      ->section('Drupal')
        ->add($h[Starter::id()])
        ->add($h[Profile::id()])
          ->children()
            ->add($h[ProfileCustom::id()])
          ->end()
        ->add($h[Modules::id()])
        ->add($h[ModulePrefix::id()])
        ->add($h[CustomModules::id()])
        ->add($h[Theme::id()])
          ->children()
            ->add($h[ThemeCustom::id()])
            ->add($h[FrontendBuild::id()])
            ->add($h[Storybook::id()])
          ->end()
      ->section('Code repository')
        ->add($h[CodeProvider::id()])
        ->add($h[VersionScheme::id()])
      ->section('Environment')
        ->add($h[Timezone::id()])
        ->add($h[Services::id()])
        ->add($h[Tools::id()])
      ->section('Hosting')
        ->add($h[HostingProvider::id()])
          ->children()
            ->add($h[HostingProjectName::id()])
          ->end()
        ->add($h[Webroot::id()])
      ->section('Deployment')
        ->add($h[DeployTypes::id()])
        ->add($h[ReleaseFlow::id()])
      ->section('Workflow')
        ->add($h[ProvisionType::id()])
          ->children()
            ->add($h[DatabaseFetchSource::id()])
              ->children()
                ->add($h[DatabaseImage::id()])
              ->end()
          ->end()
        ->add($h[Migration::id()])
          ->children()
            ->add($h[MigrationFetchSource::id()])
              ->children()
                ->add($h[MigrationImage::id()])
              ->end()
          ->end()
      ->section('Continuous Integration')
        ->add($h[CiProvider::id()])
          ->children()
            ->add($h[TestAfterLint::id()])
            ->add($h[Codeql::id()])
          ->end()
        ->add($h[VisualRegression::id()])
        ->add($h[Lighthouse::id()])
        ->add($h[Gitleaks::id()])
      ->section('Notifications')
        ->add($h[NotificationChannels::id()])
      ->section('Automations')
        ->add($h[DependencyUpdatesProvider::id()])
          ->children()
            ->add($h[DependencyUpdatesAutomerge::id()])
          ->end()
        ->add($h[CodeCoverageProvider::id()])
        ->add($h[AssignAuthorPr::id()])
        ->add($h[LabelMergeConflictsPr::id()])
      ->section('Documentation')
        ->add($h[PreserveDocsProject::id()])
      ->section('AI')
        ->add($h[AiCodeInstructions::id()])
        ->add($h[AiCodeReview::id()]);
    // phpcs:enable Drupal.WhiteSpace.ObjectOperatorIndent

    try {
      $responses = $flow->run(numbering: 'total', env_prefix: 'VORTEX_INSTALLER_PROMPT_');
    }
    catch (\Exception $exception) {
      if (!$this->config->getNoInteraction()) {
        throw $exception;
      }

      $prompt = $this->findRejectedPrompt($exception);

      // A rejected answer is drawn to the quieted output, so it is rethrown
      // undrawn for the caller to print.
      if ($prompt !== NULL || Tui::isDrawn($exception)) {
        throw new PromptException($prompt, $exception->getMessage(), $exception);
      }

      throw $exception;
    }
    finally {
      Tui::output()->setVerbosity($original_verbosity);
    }

    // The flow answers NULL only when the user cancels a step.
    if ($responses === NULL) {
      return FALSE;
    }

    $this->answers = array_filter($responses, fn(mixed $response): bool => $response !== NULL);
    $this->responses = $this->normalizeResponses($responses);

    // A value read from the destination describes the project as installed,
    // so it replaces the answer this run collected.
    $discovered = [];

    foreach ($this->handlers as $id => $handler) {
      $resolved = $handler->resolvedValue($responses);

      // A resolved value answered its step, so the collected answer already
      // holds it in the transformed and validated form.
      if (is_string($resolved) && isset($responses[$id])) {
        continue;
      }

      $value = is_string($resolved) ? $resolved : $handler->discover();

      if ($value !== NULL) {
        $discovered[$id] = $this->validateDiscovered($handler, $value);
      }
    }

    $this->discoveredResponses = $this->normalizeResponses(array_replace($responses, $discovered));

    return TRUE;
  }

  /**
   * Find the prompt whose answer an exception rejected.
   *
   * Prompty names the prompt only by its label in the message.
   *
   * @param \Exception $exception
   *   The exception thrown by the prompt flow.
   *
   * @return string|null
   *   The prompt ID, or NULL when the message names no prompt.
   */
  protected function findRejectedPrompt(\Exception $exception): ?string {
    foreach ($this->handlers as $id => $handler) {
      if (str_contains($exception->getMessage(), sprintf('" for "%s" is not ', $handler->label()))) {
        return $id;
      }
    }

    return NULL;
  }

  /**
   * Validate a value discovered from the destination.
   *
   * A discovered value reaches the processors without answering its step, so
   * it is checked against the same rules as a typed answer.
   *
   * @param \DrevOps\VortexInstaller\Prompts\Handlers\HandlerInterface $handler
   *   The handler that discovered the value.
   * @param string|bool|array $value
   *   The discovered value.
   *
   * @return string|bool|array
   *   The value after the handler's transform.
   *
   * @throws \DrevOps\VortexInstaller\Prompts\PromptException
   *   When the value does not pass the handler's validation.
   */
  protected function validateDiscovered(HandlerInterface $handler, string|bool|array $value): string|bool|array {
    $transform = $handler->transform();

    if (is_string($value) && $transform !== NULL) {
      $value = $transform($value);
    }

    $error = (new SchemaValidator($this->handlers))->validateValue($handler, $value);

    if ($error !== NULL) {
      throw new PromptException($handler::id(), sprintf('Invalid value %s discovered for "%s" in the destination project: %s Correct the value in the project and run the installer again.', json_encode($value, JSON_UNESCAPED_SLASHES), $handler->label(), $error));
    }

    return $value;
  }

  /**
   * Fold internal answers into the responses they qualify.
   *
   * @param array $responses
   *   Raw responses keyed by handler ID.
   *
   * @return array
   *   The responses with internal answers merged and removed.
   */
  protected function normalizeResponses(array $responses): array {
    if (isset($responses[Profile::id()]) && $responses[Profile::id()] === Profile::CUSTOM && isset($responses[ProfileCustom::id()])) {
      $responses[Profile::id()] = $responses[ProfileCustom::id()];
    }

    // ProfileCustom is only used for internal merging; always remove it.
    unset($responses[ProfileCustom::id()]);

    if (isset($responses[Theme::id()]) && $responses[Theme::id()] === Theme::CUSTOM && isset($responses[ThemeCustom::id()])) {
      $responses[Theme::id()] = $responses[ThemeCustom::id()];
    }

    // ThemeCustom is only used for internal merging; always remove it.
    unset($responses[ThemeCustom::id()]);

    if (isset($responses[ProvisionType::id()]) && $responses[ProvisionType::id()] === ProvisionType::PROFILE) {
      $responses[DatabaseFetchSource::id()] = DatabaseFetchSource::NONE;
    }

    // Handle Starter when the installer is running in update mode.
    if ($this->config->isVortexProject() && !isset($responses[Starter::id()])) {
      $responses[Starter::id()] = Starter::LOAD_DATABASE_DEMO;
    }

    return $responses;
  }

  /**
   * Get all received responses.
   *
   * @return array
   *   An associative array of responses, where keys are handler IDs and values
   *   are the responses provided by the user or discovered by handlers.
   */
  public function getResponses(): array {
    return $this->responses;
  }

  /**
   * Get the answers as the prompts returned them.
   *
   * Unlike the responses, an answer is not merged into the prompt it belongs
   * to, and a prompt that was not asked has no answer.
   *
   * @return array<string, mixed>
   *   The answers in the order of the prompts, keyed by prompt ID.
   */
  public function getAnswers(): array {
    return $this->answers;
  }

  /**
   * Get the features this update turns on that the project does not have.
   *
   * Only yes/no prompts and lists with several choices switch features on. The
   * other prompts hold a setting that every project has.
   *
   * @return array<string>
   *   Feature labels in the order of the handlers, empty for a fresh install.
   */
  public function getAddedFeatures(): array {
    if (!$this->config->isVortexProject()) {
      return [];
    }

    $features = [];

    foreach ($this->handlers as $id => $handler) {
      $response = $this->responses[$id] ?? NULL;
      $discovered = $this->discoveredResponses[$id] ?? NULL;

      if ($response === TRUE && $discovered !== TRUE) {
        $features[] = rtrim($handler->label(), '?');
      }
      elseif (is_array($response)) {
        $added = array_diff($response, (array) $discovered);

        foreach (array_intersect_key($handler->options([]) ?? [], array_flip($added)) as $label) {
          $features[] = sprintf('%s: %s', $handler->label(), $label);
        }
      }
    }

    return $features;
  }

  /**
   * Run all processors.
   */
  public function runProcessors(): void {
    foreach ($this->getProcessHandlers() as $handler) {
      $handler->setResponses($this->responses)->process();
    }

    // Handlers only queue file operations; this is where they are applied.
    File::runDirectoryTasks($this->config->get(Config::TMP));
  }

  /**
   * Render a template download as the destination has it installed.
   *
   * The answers come from discovery against the destination rather than from
   * the choices this run collected, so the render reproduces the project's
   * current configuration even where this run changes it. This keeps the
   * result comparable to the project's own files.
   *
   * @param string $dir
   *   Directory holding an unprocessed template download.
   * @param string $version
   *   Version to stamp into the rendered content.
   */
  public function renderAsInstalled(string $dir, string $version): void {
    $config = clone $this->config;
    $config->set(Config::TMP, $dir, TRUE);
    $config->set(Config::VERSION, $version, TRUE);

    // Handlers bind to the directory they are constructed with, so rendering
    // into a directory other than this run's staging copy needs its own set.
    $manager = new self($config);
    $manager->responses = $this->discoveredResponses;
    $manager->runProcessors();
  }

  /**
   * Run all post-build processors.
   *
   * @param string $result
   *   The result of the build operation.
   *
   * @return string
   *   The combined output from all post-build processors.
   */
  public function runPostBuild(string $result): string {
    $output = '';

    // Every handler is asked; those with nothing to report return NULL. The
    // reverse of the processing order asks them in roughly the order they were
    // prompted, so HostingProvider reports before CiProvider.
    foreach (array_reverse($this->getProcessHandlers()) as $handler) {
      $handler_output = $handler->postBuild($result);

      if (is_string($handler_output) && !empty($handler_output)) {
        $output .= $handler_output;
      }
    }

    return $output;
  }

  /**
   * Check if the installation should proceed.
   *
   * @return bool
   *   TRUE if the installation should proceed, FALSE otherwise.
   */
  public function shouldProceed(): bool {
    $proceed = TRUE;

    if (!$this->config->getNoInteraction()) {
      Tui::line(sprintf('Vortex will be installed into your project\'s directory "%s"', $this->config->getDestination()));
      $proceed = Tui::confirm('Proceed with installing Vortex?');
    }

    // Config::PROCEED is a kill switch: when FALSE, the installer does not
    // proceed regardless of the answer received above.
    if (!$this->config->get(Config::PROCEED)) {
      return FALSE;
    }

    return $proceed;
  }

  public function getResponsesSummary(): array {
    $responses = $this->responses;

    $values['General information'] = Tui::LIST_SECTION_TITLE;
    $values['Site name'] = $responses[Name::id()];
    $values['Site machine name'] = $responses[MachineName::id()];
    $values['Organization name'] = $responses[Org::id()];
    $values['Organization machine name'] = $responses[OrgMachineName::id()];
    $values['Public domain'] = $responses[Domain::id()];

    $values['Drupal'] = Tui::LIST_SECTION_TITLE;
    $values['Starter'] = $responses[Starter::id()];
    $values['Modules'] = Converter::toList($responses[Modules::id()], ', ');
    $values['Webroot'] = $responses[Webroot::id()];
    $values['Profile'] = $responses[Profile::id()];
    $values['Module prefix'] = $responses[ModulePrefix::id()];
    $values['Custom modules'] = Converter::toList($responses[CustomModules::id()], ', ');
    $values['Theme machine name'] = $responses[Theme::id()] ?? '<empty>';
    if (isset($responses[FrontendBuild::id()])) {
      $values['Build front-end in container'] = Converter::bool($responses[FrontendBuild::id()]);
    }
    if (isset($responses[Storybook::id()])) {
      $values['Storybook component library'] = Converter::bool($responses[Storybook::id()]);
    }

    $values['Code repository'] = Tui::LIST_SECTION_TITLE;
    $values['Code provider'] = $responses[CodeProvider::id()];
    $values['Version scheme'] = $responses[VersionScheme::id()];

    $values['Environment'] = Tui::LIST_SECTION_TITLE;
    $values['Timezone'] = $responses[Timezone::id()];
    $values['Services'] = Converter::toList($responses[Services::id()], ', ');
    $values['Tools'] = Converter::toList($responses[Tools::id()], ', ');

    $values['Hosting'] = Tui::LIST_SECTION_TITLE;
    $values['Hosting provider'] = $responses[HostingProvider::id()];
    if (in_array($this->responses[HostingProvider::id()], [HostingProvider::LAGOON, HostingProvider::ACQUIA])) {
      $values['Hosting project name'] = $responses[HostingProjectName::id()];
    }

    $values['Deployment'] = Tui::LIST_SECTION_TITLE;
    $values['Deployment types'] = Converter::toList($responses[DeployTypes::id()]);
    $values['Release flow'] = $responses[ReleaseFlow::id()];

    $values['Workflow'] = Tui::LIST_SECTION_TITLE;
    $values['Provision type'] = $responses[ProvisionType::id()];

    if ($responses[ProvisionType::id()] === ProvisionType::DATABASE) {
      $values['Database source'] = $responses[DatabaseFetchSource::id()];

      if ($responses[DatabaseFetchSource::id()] === DatabaseFetchSource::CONTAINER_REGISTRY) {
        $values['Database container image'] = $responses[DatabaseImage::id()];
      }
    }

    if (isset($responses[Migration::id()])) {
      $values['Migration database'] = Converter::bool($responses[Migration::id()]);
      if ($responses[Migration::id()] === TRUE && isset($responses[MigrationFetchSource::id()])) {
        $values['Migration database source'] = $responses[MigrationFetchSource::id()];

        if ($responses[MigrationFetchSource::id()] === MigrationFetchSource::CONTAINER_REGISTRY && isset($responses[MigrationImage::id()])) {
          $values['Migration database container image'] = $responses[MigrationImage::id()];
        }
      }
    }

    $values['Continuous Integration'] = Tui::LIST_SECTION_TITLE;
    $values['CI provider'] = $responses[CiProvider::id()];
    if (isset($responses[TestAfterLint::id()])) {
      $values['Start tests after linting passes'] = Converter::bool($responses[TestAfterLint::id()]);
    }
    if (isset($responses[Codeql::id()])) {
      $values['Code scanning with CodeQL'] = Converter::bool($responses[Codeql::id()]);
    }
    $values['Visual regression testing'] = Converter::bool($responses[VisualRegression::id()]);
    $values['Lighthouse audits'] = Converter::bool($responses[Lighthouse::id()]);
    $values['Secret scanning with Gitleaks'] = Converter::bool($responses[Gitleaks::id()]);

    $values['Notifications'] = Tui::LIST_SECTION_TITLE;
    $values['Channels'] = Converter::toList($responses[NotificationChannels::id()]);

    $values['Automations'] = Tui::LIST_SECTION_TITLE;
    $values['Dependency updates provider'] = $responses[DependencyUpdatesProvider::id()];
    if (isset($responses[DependencyUpdatesAutomerge::id()])) {
      $values['Auto-merge dependency updates'] = Converter::toList($responses[DependencyUpdatesAutomerge::id()], ', ');
    }
    $values['Code coverage provider'] = $responses[CodeCoverageProvider::id()];
    $values['Auto-assign PR author'] = Converter::bool($responses[AssignAuthorPr::id()]);
    $values['Auto-add a CONFLICT label to PRs'] = Converter::bool($responses[LabelMergeConflictsPr::id()]);

    $values['Documentation'] = Tui::LIST_SECTION_TITLE;
    $values['Preserve project documentation'] = Converter::bool($responses[PreserveDocsProject::id()]);

    $values['AI'] = Tui::LIST_SECTION_TITLE;
    $values['AI agent instructions'] = Converter::bool($responses[AiCodeInstructions::id()]);
    $values['AI code review'] = Converter::bool($responses[AiCodeReview::id()]);

    $values['Locations'] = Tui::LIST_SECTION_TITLE;
    $values['Current directory'] = $this->config->getRoot();
    $values['Destination directory'] = $this->config->getDestination();
    $values['Vortex repository'] = $this->config->get(Config::REPO);
    $values['Vortex reference'] = $this->config->get(Config::REF);

    return $values;
  }

  /**
   * Get the initialized handlers.
   *
   * @return array<string, \DrevOps\VortexInstaller\Prompts\Handlers\HandlerInterface>
   *   An associative array of handler instances keyed by handler ID.
   */
  public function getHandlers(): array {
    return $this->handlers;
  }

  /**
   * Get all handlers in the order they are processed.
   *
   * @return array<string, \DrevOps\VortexInstaller\Prompts\Handlers\HandlerInterface>
   *   An associative array of handler instances keyed by handler ID.
   */
  public function getProcessHandlers(): array {
    $handlers = $this->handlers;

    uasort($handlers, fn(HandlerInterface $a, HandlerInterface $b): int => $a::processWeight() <=> $b::processWeight());

    return $handlers;
  }

  /**
   * Collect and initialize handlers.
   */
  protected function initHandlers(): void {
    $dir = __DIR__ . '/Handlers';

    $files = scandir($dir);

    if ($files === FALSE) {
      throw new \RuntimeException(sprintf('Could not read the directory "%s".', $dir));
    }

    $handler_files = array_filter($files, fn(string $file): bool => !in_array($file, ['.', '..'], TRUE));

    $classes = [];
    foreach ($handler_files as $handler_file) {
      $class = 'DrevOps\\VortexInstaller\\Prompts\\Handlers\\' . basename($handler_file, '.php');

      if (!class_exists($class) || !is_subclass_of($class, HandlerInterface::class) || $class === AbstractHandler::class) {
        continue;
      }

      $classes[] = $class;
    }

    // Discover the web root once and set it on all handlers to help with
    // path resolution.
    $webroot = (new Webroot($this->config))->discover() ?: Webroot::WEB;

    if (!is_string($webroot)) {
      throw new \RuntimeException('Web root could not be discovered.');
    }

    foreach ($classes as $class) {
      $handler = new $class($this->config);
      $handler->assertAddedAfter();
      $handler->setWebroot($webroot);
      $this->handlers[$handler::id()] = $handler;
    }
  }

  /**
   * Resolve prompt overrides from --prompts CLI option.
   *
   * Reads the raw prompt array from Config, validates values against handler
   * types and options, and stores the validated overrides.
   *
   * @throws \RuntimeException
   *   If any prompt value is invalid.
   */
  protected function resolvePromptOverrides(): void {
    $raw = $this->config->get(Config::PROMPTS);

    if (!is_array($raw) || empty($raw)) {
      return;
    }

    $validator = new SchemaValidator($this->handlers);
    $result = $validator->validate($raw);

    if (!empty($result['errors'])) {
      $messages = array_map(fn(array $error): string => sprintf('%s: %s', $error['prompt'], $error['message']), $result['errors']);
      throw new \RuntimeException(sprintf('Invalid --prompts values: %s.', implode('; ', $messages)));
    }

    foreach ($raw as $key => $value) {
      if (isset($this->handlers[$key])) {
        $this->handlers[$key]->setOverride($value);
      }
    }
  }

}
