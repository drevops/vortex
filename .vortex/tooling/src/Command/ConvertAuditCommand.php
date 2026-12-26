<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\AuditSarif;
use DrevOps\VortexTooling\Setting;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;

/**
 * Converts a dependency audit JSON report to a SARIF report.
 */
#[AsCommand('convert audit', 'Convert a dependency audit report to SARIF')]
class ConvertAuditCommand extends VortexCommand {

  /**
   * The lock file of each report format.
   */
  const LOCK_FILES = ['composer' => 'composer.lock', 'npm' => 'package-lock.json'];

  #[Setting('VORTEX_CONVERT_AUDIT_SARIF_FILE', 'Audit report to convert')]
  protected string $report = '.logs/audit/composer-audit.json';

  #[Setting('VORTEX_CONVERT_AUDIT_SARIF_FORMAT', 'Format of the report: composer or npm')]
  protected string $format = 'composer';

  #[Setting('VORTEX_CONVERT_AUDIT_SARIF_LOCK_FILE', 'Lock file that the findings are located in. Empty for the usual one of the format')]
  protected string $lockFile = '';

  #[Setting('VORTEX_CONVERT_AUDIT_SARIF_ALLOWLIST_FILE', 'audit-ci configuration whose allowlist applies to npm findings. Empty for package-audit.jsonc next to the lock file', option: 'allowlist-file')]
  protected string $allowlistFile = '';

  #[Setting('VORTEX_CONVERT_AUDIT_SARIF_RESULT_FILE', 'SARIF report to write. Empty for the path of the audit report with the .sarif extension', option: 'result-file')]
  protected string $resultFile = '';

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    parent::configure();

    $this->addArgument('report', InputArgument::OPTIONAL, 'Audit report to convert, instead of VORTEX_CONVERT_AUDIT_SARIF_FILE');
    $this->addArgument('format', InputArgument::OPTIONAL, 'Format of the report, instead of VORTEX_CONVERT_AUDIT_SARIF_FORMAT');
    $this->addArgument('lock-file', InputArgument::OPTIONAL, 'Lock file, instead of VORTEX_CONVERT_AUDIT_SARIF_LOCK_FILE');
  }

  /**
   * {@inheritdoc}
   */
  protected function startup(): array {
    $problems = parent::startup();

    $this->report = $this->findArgument('report') ?? $this->report;
    $this->format = $this->findArgument('format') ?? $this->format;
    $this->lockFile = $this->findArgument('lock-file') ?? $this->lockFile;

    if (!isset(self::LOCK_FILES[$this->format])) {
      return [...$problems, sprintf("Unknown report format %s. Use 'composer' or 'npm'.", $this->format)];
    }

    if ($this->lockFile === '') {
      $this->lockFile = self::LOCK_FILES[$this->format];
    }

    if ($this->allowlistFile === '') {
      $this->allowlistFile = dirname($this->lockFile) . '/package-audit.jsonc';
    }

    if ($this->resultFile === '') {
      $this->resultFile = preg_replace('/\.json$/', '', $this->report) . '.sarif';
    }

    return $problems;
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $this->step('convert-report', 'Convert the audit findings to SARIF', $this->convertReport(...));
  }

  /**
   * Finds an argument that is not empty.
   *
   * An empty argument counts as absent, so a later one can be given without
   * an earlier one.
   *
   * @param string $name
   *   Name of the argument.
   *
   * @return string|null
   *   The value, or NULL if it is absent.
   */
  protected function findArgument(string $name): ?string {
    $value = $this->input->getArgument($name);

    return is_string($value) && $value !== '' ? $value : NULL;
  }

  /**
   * Converts the report and writes the result.
   */
  protected function convertReport(): void {
    if (!is_file($this->report)) {
      throw new \RuntimeException(sprintf('Audit report %s does not exist.', $this->report));
    }

    $report = json_decode((string) file_get_contents($this->report));

    if ($report === NULL || $report === FALSE) {
      throw new \RuntimeException(sprintf('Audit report %s is not valid JSON.', $this->report));
    }

    $this->printNote('Format:    ' . $this->format);
    $this->printNote('Report:    ' . $this->report);
    $this->printNote('Lock file: ' . $this->lockFile);

    $allowlist = $this->format === 'npm' ? $this->readAllowlist() : ['advisories' => [], 'packages' => []];

    // A failed audit writes a report that has only an error.
    if (!$report instanceof \stdClass || !property_exists($report, $this->format === 'npm' ? 'vulnerabilities' : 'advisories')) {
      throw new \RuntimeException(sprintf('Unable to convert %s.', $this->report));
    }

    $sarif = AuditSarif::build($report, $this->format, $this->lockFile, AuditSarif::findLockLines($this->lockFile, $this->format), $allowlist);
    $this->writeResult($sarif);

    $this->printNote('Findings:  ' . count($sarif['runs'][0]['results']));
    $this->printNote('Report:    ' . $this->resultFile);
  }

  /**
   * Reads the allowlist of npm findings and prints which one is used.
   *
   * @return array{advisories: array<int, string>, packages: array<int, string>}
   *   Allowlisted advisory ids and package names.
   */
  protected function readAllowlist(): array {
    $empty = ['advisories' => [], 'packages' => []];

    if (!is_file($this->allowlistFile)) {
      $this->printNote('Allowlist: none');

      return $empty;
    }

    $allowlist = AuditSarif::parseAllowlist((string) file_get_contents($this->allowlistFile));
    $this->printNote('Allowlist: ' . $this->allowlistFile . ($allowlist === NULL ? ' could not be parsed and is not applied.' : ''));

    return $allowlist ?? $empty;
  }

  /**
   * Writes the SARIF report.
   *
   * @param array<string, mixed> $sarif
   *   The SARIF report.
   */
  protected function writeResult(array $sarif): void {
    $dir = dirname($this->resultFile);
    $json = json_encode($sarif, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    if (!is_dir($dir)) {
      @mkdir($dir, 0777, TRUE);
    }

    if ($json === FALSE || @file_put_contents($this->resultFile, $json . PHP_EOL) === FALSE) {
      throw new \RuntimeException(sprintf('Unable to convert %s.', $this->report));
    }
  }

}
