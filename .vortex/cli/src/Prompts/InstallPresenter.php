<?php

declare(strict_types=1);

namespace DrevOps\VortexCli\Prompts;

use DrevOps\PhpTui\Answers\Answers;
use DrevOps\VortexCli\Downloader\Artifact;
use DrevOps\VortexCli\Process\Processor;
use DrevOps\VortexCli\Prompts\Handlers\Starter;
use DrevOps\VortexCli\Utils\Config;
use DrevOps\VortexCli\Utils\File;
use DrevOps\VortexCli\Utils\Strings;
use DrevOps\VortexCli\Utils\Tui;

/**
 * Presents install headers, footers, and post-build messages.
 *
 * @package DrevOps\VortexCli\Prompts
 */
class InstallPresenter {

  const BUILD_RESULT_SUCCESS = 'success';

  const BUILD_RESULT_SKIPPED = 'skipped';

  const BUILD_RESULT_FAILED = 'failed';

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

    $logo .= PHP_EOL . Tui::dim(str_pad(sprintf('CLI version: %s', $version), Tui::terminalWidth($max_header_width) - 2, ' ', STR_PAD_LEFT));

    Tui::note($logo);

    // A destination that already holds Vortex is being updated, whichever verb
    // was used to get here, so the framing follows the destination rather than
    // the command name.
    $operation = $this->config->isVortexProject() ? 'update' : 'install';

    $title = sprintf('Welcome to the Vortex CLI interactive %s', $operation);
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
      $content .= 'Vortex CLI will try to discover the settings from the environment and will install configuration relevant to your site.' . PHP_EOL;
      $content .= PHP_EOL;
      $content .= 'Existing committed files may be modified. You may need to resolve some of the changes manually.' . PHP_EOL;

      $title = sprintf('Welcome to the Vortex CLI non-interactive %s', $operation);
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

      // Check for required tools and provide conditional instructions.
      $missing_tools = $this->checkRequiredTools();
      if (!empty($missing_tools)) {
        $tools_output = 'Install required tools:' . PHP_EOL;
        foreach ($missing_tools as $tool => $instructions) {
          $tools_output .= sprintf('  %s: %s', $tool, $instructions) . PHP_EOL;
        }
        $output .= Strings::wrapLines($tools_output, $prefix);
        $output .= PHP_EOL;
      }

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
   * Display footer after build succeeded.
   */
  public function footerBuildSucceeded(): void {
    $output = '';

    $output .= 'Get site info: ahoy info' . PHP_EOL;
    $output .= 'Login:         ahoy login' . PHP_EOL;
    $output .= PHP_EOL;

    $handler_output = $this->processor->postBuild($this->answers, $this->config, self::BUILD_RESULT_SUCCESS);
    if (!empty($handler_output)) {
      $output .= $handler_output;
    }

    Tui::box($output, 'Site is ready');
  }

  /**
   * Display footer after build was skipped.
   */
  public function footerBuildSkipped(): void {
    $output = '';
    $prefix = '  ';

    $responses = $this->answers->values;
    $starter = $responses[Starter::id()] ?? Starter::LOAD_DATABASE_DEMO;
    $is_profile = in_array($starter, [Starter::INSTALL_PROFILE_CORE, Starter::INSTALL_PROFILE_DRUPALCMS], TRUE);

    $output .= 'Build the site:' . PHP_EOL;
    if ($is_profile) {
      $output .= $prefix . 'VORTEX_PROVISION_TYPE=profile ahoy build' . PHP_EOL;
    }
    else {
      $output .= $prefix . 'ahoy build' . PHP_EOL;
    }
    $output .= PHP_EOL;

    if ($is_profile) {
      $output .= 'Export database after build:' . PHP_EOL;
      $output .= $prefix . 'ahoy export-db db.sql' . PHP_EOL;
      $output .= PHP_EOL;
    }

    $handler_output = $this->processor->postBuild($this->answers, $this->config, self::BUILD_RESULT_SKIPPED);
    if (!empty($handler_output)) {
      $output .= $handler_output;
    }

    Tui::box($output, 'Ready to build');
  }

  /**
   * Display footer after build failed.
   */
  public function footerBuildFailed(): void {
    $output = '';
    $prefix = '  ';

    $output .= 'Vortex was installed, but the build process failed.' . PHP_EOL;
    $output .= PHP_EOL;
    $output .= 'Troubleshooting:' . PHP_EOL;
    $output .= $prefix . 'Check logs:' . $prefix . $prefix . 'ahoy logs' . PHP_EOL;
    $output .= $prefix . 'Retry build:' . $prefix . 'ahoy build' . PHP_EOL;
    $output .= $prefix . 'Diagnostics:' . $prefix . 'ahoy doctor' . PHP_EOL;
    $output .= PHP_EOL;

    $handler_output = $this->processor->postBuild($this->answers, $this->config, self::BUILD_RESULT_FAILED);
    if (!empty($handler_output)) {
      $output .= $handler_output;
    }

    Tui::box($output, 'Build encountered errors');
  }

  /**
   * Check for required development tools.
   *
   * @return array<string, string>
   *   Array of missing tools with installation instructions.
   */
  protected function checkRequiredTools(): array {
    $tools = [
      'docker' => [
        'name' => 'Docker',
        'command' => 'docker',
        'instructions' => 'https://www.docker.com/get-started',
      ],
      'pygmy' => [
        'name' => 'Pygmy',
        'command' => 'pygmy',
        'instructions' => 'https://github.com/pygmystack/pygmy',
      ],
      'ahoy' => [
        'name' => 'Ahoy',
        'command' => 'ahoy',
        'instructions' => 'https://github.com/ahoy-cli/ahoy',
      ],
    ];

    $missing = [];

    foreach ($tools as $tool) {
      // Use exec with output capture to avoid output to console.
      $output = [];
      $return_code = 0;
      exec(sprintf('command -v %s 2>/dev/null', $tool['command']), $output, $return_code);

      if ($return_code !== 0) {
        $missing[$tool['name']] = $tool['instructions'];
      }
    }

    return $missing;
  }

}
