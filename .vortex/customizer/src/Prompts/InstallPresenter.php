<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Prompts;

use DrevOps\PhpTui\Answers\Answers;
use DrevOps\VortexCustomizer\Downloader\Artifact;
use DrevOps\VortexCustomizer\Process\Processor;
use DrevOps\VortexCustomizer\Prompts\Handlers\DataFlow;
use DrevOps\VortexCustomizer\Prompts\Handlers\ProvisionType;
use DrevOps\VortexCustomizer\Prompts\Handlers\Starter;
use DrevOps\VortexCustomizer\Utils\Config;
use DrevOps\VortexCustomizer\Utils\Env;
use DrevOps\VortexCustomizer\Utils\File;
use DrevOps\VortexCustomizer\Utils\Tui;

/**
 * Presents install headers and footers.
 *
 * @package DrevOps\VortexCustomizer\Prompts
 */
class InstallPresenter {

  /**
   * The collected answers.
   */
  protected Answers $answers;

  /**
   * The processor collecting the handlers' closing guidance.
   */
  protected Processor $processor;

  /**
   * Construct a presenter.
   *
   * The answers and the processor start empty so a footer holds its contract
   * before any answers arrive - the header is printed before the questions are
   * asked.
   */
  public function __construct(
    protected Config $config,
  ) {
    $this->answers = new Answers();
    $this->processor = new Processor();
  }

  public function setAnswers(Answers $answers, ?Processor $processor = NULL): void {
    $this->answers = $answers;
    $this->processor = $processor ?? new Processor();
  }

  public function header(Artifact $artifact, string $version): void {
    $logo_large = <<<EOT

██╗   ██╗  ██████╗  ██████╗  ████████╗ ███████╗ ██╗  ██╗
██║   ██║ ██╔═══██╗ ██╔══██╗ ╚══██╔══╝ ██╔════╝ ╚██╗██╔╝
██║   ██║ ██║   ██║ ██████╔╝    ██║    █████╗    ╚███╔╝
╚██╗ ██╔╝ ██║   ██║ ██╔══██╗    ██║    ██╔══╝    ██╔██╗
 ╚████╔╝  ╚██████╔╝ ██║  ██║    ██║    ███████╗ ██╔╝ ██╗
  ╚═══╝    ╚═════╝  ╚═╝  ╚═╝    ╚═╝    ╚══════╝ ╚═╝  ╚═╝

               Drupal project template

                                              by DrevOps
EOT;

    $logo_small = <<<EOT
▗▖  ▗▖ ▗▄▖ ▗▄▄▖▗▄▄▄▖▗▄▄▄▖▗▖  ▗▖
▐▌  ▐▌▐▌ ▐▌▐▌ ▐▌ █  ▐▌    ▝▚▞▘
▐▌  ▐▌▐▌ ▐▌▐▛▀▚▖ █  ▐▛▀▀▘  ▐▌
 ▝▚▞▘ ▝▚▄▞▘▐▌ ▐▌ █  ▐▙▄▄▖▗▞▘▝▚▖

   Drupal project template

                     by DrevOps
EOT;

    $max_header_width = 200;

    $logo = Tui::terminalWidth() >= 80 ? $logo_large : $logo_small;
    $logo = Tui::center($logo, Tui::terminalWidth($max_header_width), '─');
    $logo = Tui::cyan($logo);

    $logo .= PHP_EOL . Tui::dim(str_pad(sprintf('Customizer version: %s', $version), Tui::terminalWidth($max_header_width) - 2, ' ', STR_PAD_LEFT));

    Tui::note($logo);

    // A destination that already holds Vortex is being updated, whichever verb
    // was used to get here, so the framing follows the destination rather than
    // the command name.
    $operation = $this->config->isVortexProject() ? 'update' : 'install';

    $title = sprintf('Welcome to the Vortex customizer interactive %s', $operation);
    $content = '';

    if ($artifact->isStable()) {
      $content .= 'This tool will guide you through installing the latest ' . Tui::underscore('stable') . ' version of Vortex into your project.' . PHP_EOL;
    }
    elseif ($artifact->isDevelopment()) {
      $content .= 'This tool will guide you through installing the latest ' . Tui::underscore('development') . ' version of Vortex into your project.' . PHP_EOL;
    }
    else {
      $content .= sprintf('This tool will guide you through installing a ' . Tui::underscore('custom') . ' version of Vortex into your project at commit "%s".', $artifact->getRef()) . PHP_EOL;
    }

    $content .= PHP_EOL;

    if ($this->config->isVortexProject()) {
      $content .= 'It looks like Vortex is already installed into this project.' . PHP_EOL;
      $content .= PHP_EOL;
    }

    if ($this->config->getNoInteraction()) {
      $content .= 'The Vortex customizer will try to discover the settings from the environment and will install configuration relevant to your site.' . PHP_EOL;
      $content .= PHP_EOL;
      $content .= 'Existing committed files may be modified. You may need to resolve some of the changes manually.' . PHP_EOL;

      $title = sprintf('Welcome to the Vortex customizer non-interactive %s', $operation);
    }
    else {
      $content .= 'You will be asked a few questions to tailor the configuration to your site.' . PHP_EOL;
      $content .= 'No changes will be made until you confirm everything at the end.' . PHP_EOL;
      $content .= PHP_EOL;

      if ($this->config->isVortexProject()) {
        $content .= 'If you proceed, some committed files may be modified after confirmation, and you may need to resolve some of the changes manually.' . PHP_EOL;
        $content .= PHP_EOL;
      }

      $content .= 'Press ' . Tui::yellow('Ctrl+C') . ' at any time to exit the install.' . PHP_EOL;
      $content .= 'Press ' . Tui::yellow('Ctrl+U') . ' at any time to go back to the previous step.' . PHP_EOL;
    }

    Tui::box($content, $title);
  }

  /**
   * Display the footer after the installation finished.
   *
   * @param string|null $registry_file
   *   Path of the registry of project changes the update replaced, or NULL
   *   when the update replaced none.
   * @param string|null $report_file
   *   Path of the report of what the installation did to each template file,
   *   or NULL when none was written.
   * @param array<string, int> $report_summary
   *   Count of template files per report status.
   */
  public function footer(?string $registry_file = NULL, ?string $report_file = NULL, array $report_summary = []): void {
    $output = '';
    $prefix = '  ';

    if ($this->config->isVortexProject()) {
      $title = 'Finished updating Vortex';
      $output .= 'Please review the changes and commit the required files.';
      $output .= $this->renderReport($report_file, $report_summary);

      if ($registry_file !== NULL) {
        $output .= PHP_EOL . PHP_EOL;
        $output .= 'Project changes replaced by this update are recorded in:' . PHP_EOL;
        $output .= $prefix . File::toRelative($registry_file, (string) $this->config->getDst()) . PHP_EOL;
      }
    }
    else {
      $title = 'Finished installing Vortex';

      $output .= 'Add and commit all files:' . PHP_EOL;
      $output .= $prefix . 'git add -A' . PHP_EOL;
      $output .= $prefix . 'git commit -m "Initial commit."';
      $output .= $this->renderReport($report_file, $report_summary) . PHP_EOL;
    }

    Tui::box($output, $title);
  }

  /**
   * Render the count of files per status and the path of the report.
   *
   * @param string|null $report_file
   *   Path of the report, or NULL when none was written.
   * @param array<string, int> $report_summary
   *   Count of template files per report status.
   *
   * @return string
   *   The rendered lines, prefixed with a blank line, or an empty string.
   */
  protected function renderReport(?string $report_file, array $report_summary): string {
    if ($report_file === NULL) {
      return '';
    }

    $counts = array_map(fn(string $status, int $count): string => sprintf('%d %s', $count, $status), array_keys($report_summary), $report_summary);

    $output = PHP_EOL . PHP_EOL;
    $output .= 'Files: ' . implode(', ', $counts) . PHP_EOL;
    $output .= 'Status and diff of every file are recorded in:' . PHP_EOL;

    return $output . '  ' . File::toRelative($report_file, (string) $this->config->getDst());
  }

  /**
   * Display how to build the site and set up its services.
   */
  public function footerBuild(): void {
    $output = '';
    $prefix = '  ';

    $responses = $this->answers->values;
    $starter = $responses[Starter::id()] ?? Starter::LOAD_DATABASE_DEMO;
    $is_profile = in_array($starter, [Starter::INSTALL_PROFILE_CORE, Starter::INSTALL_PROFILE_DRUPALCMS], TRUE);

    // The demo database is already here, and an image comes with its database.
    $is_database = !$is_profile && ($responses[ProvisionType::id()] ?? ProvisionType::DATABASE) === ProvisionType::DATABASE;
    $flow = $responses[DataFlow::id()] ?? NULL;
    $has_pull = $is_database && $flow !== DataFlow::SANITIZED_PUSH_IMAGE && !$this->config->get(Config::IS_DEMO);

    if ($has_pull) {
      $output .= 'Pull the database:' . PHP_EOL;
      $output .= $prefix . './scripts/vortex-tooling.sh' . PHP_EOL;

      // A copy from outside of the project is sanitized in the site's own
      // containers.
      $from = Env::parseDotenv($this->config->getDst() . '/.env')['VORTEX_DB_PULL_FROM'] ?? '';
      if ($flow !== DataFlow::RAW_PULL && $from === 'origin') {
        $output .= $prefix . 'ahoy up' . PHP_EOL;
      }

      $output .= $prefix . './vendor/bin/vortex pull db' . PHP_EOL;
      $output .= PHP_EOL;
    }

    $output .= 'Build the site:' . PHP_EOL;
    if ($is_profile) {
      $output .= $prefix . 'VORTEX_PROVISION_TYPE=profile ahoy fresh' . PHP_EOL;
    }
    else {
      $output .= $prefix . 'ahoy fresh' . PHP_EOL;
    }
    $output .= PHP_EOL;

    if ($is_profile) {
      $output .= 'Export database after build:' . PHP_EOL;
      $output .= $prefix . './vendor/bin/vortex export db' . PHP_EOL;
      $output .= PHP_EOL;
    }

    $handler_output = $this->processor->postInstall($this->answers, $this->config);
    if (!empty($handler_output)) {
      $output .= $handler_output;
    }

    Tui::box($output, 'Ready to build');
  }

}
