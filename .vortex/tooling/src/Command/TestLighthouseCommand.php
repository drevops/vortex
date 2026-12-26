<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Setting;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Process\Process;

/**
 * Audits pages with Lighthouse and compares the scores with budgets.
 *
 * It runs on the host. Lighthouse and Chrome are in the 'lighthouse'
 * container. The reports are in a volume that the host may not see, so the
 * 'cli' container reads and writes them.
 */
#[AsCommand('test lighthouse', 'Audit performance, accessibility, best practices and SEO of pages')]
class TestLighthouseCommand extends VortexCommand {

  /**
   * Titles of the audited categories, keyed by Lighthouse ID.
   */
  const CATEGORIES = [
    'performance' => 'Performance',
    'accessibility' => 'Accessibility',
    'best-practices' => 'Best practices',
    'seo' => 'SEO',
  ];

  /**
   * Largest length of the page's path in the name of a report.
   */
  const MAX_NAME_LENGTH = 100;

  #[Setting('VORTEX_LIGHTHOUSE_BASE_URL', 'URL of the site, as the Lighthouse container reaches it', option: 'base-url')]
  protected string $baseUrl = 'http://webserver:8080';

  #[Setting('VORTEX_LIGHTHOUSE_URLS', 'Paths or URLs to audit, separated with commas or spaces', option: 'urls')]
  protected string $urls = '/';

  #[Setting('VORTEX_LIGHTHOUSE_SITEMAP', 'Path or URL of a sitemap with more pages to audit. The base URL replaces their hosts', option: 'sitemap')]
  protected string $sitemap = '';

  #[Setting('VORTEX_LIGHTHOUSE_SITEMAP_LIMIT', 'Largest number of pages to audit from the sitemap', option: 'sitemap-limit')]
  protected int $sitemapLimit = 10;

  #[Setting('VORTEX_LIGHTHOUSE_FORM_FACTOR', 'Device to emulate: mobile or desktop', option: 'form-factor')]
  protected string $formFactor = 'mobile';

  #[Setting('VORTEX_LIGHTHOUSE_BUDGET_PERFORMANCE', 'Lowest performance score, up to 100. 0 for no check', option: 'budget-performance')]
  protected int $budgetPerformance = 0;

  #[Setting('VORTEX_LIGHTHOUSE_BUDGET_ACCESSIBILITY', 'Lowest accessibility score, up to 100. 0 for no check', option: 'budget-accessibility')]
  protected int $budgetAccessibility = 0;

  #[Setting('VORTEX_LIGHTHOUSE_BUDGET_BEST_PRACTICES', 'Lowest best practices score, up to 100. 0 for no check', option: 'budget-best-practices')]
  protected int $budgetBestPractices = 0;

  #[Setting('VORTEX_LIGHTHOUSE_BUDGET_SEO', 'Lowest SEO score, up to 100. 0 for no check', option: 'budget-seo')]
  protected int $budgetSeo = 0;

  #[Setting('VORTEX_LIGHTHOUSE_REPORT_DIR', "Directory for the reports, relative to the project's root directory", option: 'report-dir')]
  protected string $reportDir = '.logs/lighthouse';

  #[Setting('VORTEX_LIGHTHOUSE_CHROME_FLAGS', 'Flags of Chrome', option: 'chrome-flags')]
  protected string $chromeFlags = '--headless=new --no-sandbox --disable-dev-shm-usage';

  /**
   * URLs of the pages to audit.
   *
   * @var list<string>
   */
  protected array $pages = [];

  /**
   * Number of scores that are below their budget.
   */
  protected int $breaches = 0;

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    parent::configure();

    $this->addArgument('pages', InputArgument::IS_ARRAY, 'Paths or URLs to audit instead of VORTEX_LIGHTHOUSE_URLS');
  }

  /**
   * {@inheritdoc}
   */
  protected function startup(): array {
    $problems = parent::startup();

    if (!in_array($this->formFactor, ['mobile', 'desktop'], TRUE)) {
      $problems[] = sprintf('VORTEX_LIGHTHOUSE_FORM_FACTOR must be mobile or desktop, but it is "%s".', $this->formFactor);
    }

    if ($this->sitemapLimit < 0) {
      $problems[] = sprintf('VORTEX_LIGHTHOUSE_SITEMAP_LIMIT must be 0 or more, but it is "%d".', $this->sitemapLimit);
    }

    foreach ($this->getBudgets() as $id => $budget) {
      if ($budget < 0 || $budget > 100) {
        $problems[] = sprintf('VORTEX_LIGHTHOUSE_BUDGET_%s must be from 0 to 100, but it is "%d".', strtoupper(str_replace('-', '_', $id)), $budget);
      }
    }

    return $problems;
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $this->pages = [];
    $this->breaches = 0;

    $this->step('find-pages', 'Find the pages to audit', $this->findPages(...));
    $this->step('prepare-reports', 'Prepare the directory for the reports', $this->prepareReports(...));
    $this->step('audit-pages', 'Audit the pages', $this->auditPages(...));

    if (array_sum($this->getBudgets()) > 0) {
      $this->step('check-budgets', 'Compare the scores with the budgets', $this->checkBudgets(...));
    }
  }

  /**
   * Gets the budgets.
   *
   * @return array<string, int>
   *   The lowest accepted scores, keyed by category ID.
   */
  protected function getBudgets(): array {
    return [
      'performance' => $this->budgetPerformance,
      'accessibility' => $this->budgetAccessibility,
      'best-practices' => $this->budgetBestPractices,
      'seo' => $this->budgetSeo,
    ];
  }

  /**
   * Collects the given pages and those of the sitemap.
   */
  protected function findPages(): void {
    $given = array_filter((array) $this->input->getArgument('pages'), is_string(...));
    $given = $given === [] ? (preg_split('/[\s,]+/', $this->urls, -1, PREG_SPLIT_NO_EMPTY) ?: []) : $given;
    $pages = array_map($this->resolveUrl(...), array_values($given));

    if ($this->sitemap !== '') {
      $url = $this->resolveUrl($this->sitemap);
      $this->printNote(sprintf('Discovering pages from the sitemap %s.', $url));

      $found = $this->readSitemap($url, $this->sitemapLimit);
      $this->printNote(sprintf('Discovered %d page(s) from the sitemap.', count($found)));

      $pages = [...$pages, ...$found];
    }

    $this->pages = array_values(array_unique($pages));

    if ($this->pages === []) {
      throw new \RuntimeException('No pages to audit. Set VORTEX_LIGHTHOUSE_URLS or VORTEX_LIGHTHOUSE_SITEMAP.');
    }

    $this->printNote(sprintf('Pages to audit: %d', count($this->pages)));
    $this->printNote(sprintf('Form factor: %s', $this->formFactor));
    $this->printNote(sprintf('Reports: %s', $this->reportDir));
  }

  /**
   * Creates the directory for the reports and removes the previous ones.
   *
   * Other tools can keep their results in the same directory.
   */
  protected function prepareReports(): void {
    if (!$this->runInCli(['mkdir', '-p', $this->reportDir])->isSuccessful()) {
      throw new \RuntimeException(sprintf('Unable to create the report directory %s.', $this->reportDir));
    }

    if (!$this->runInCli(['sh', '-c', 'rm -f "$1"/*.report.html "$1"/*.report.json', 'sh', $this->reportDir])->isSuccessful()) {
      throw new \RuntimeException(sprintf('Unable to remove the previous reports from %s.', $this->reportDir));
    }
  }

  /**
   * Audits every page.
   *
   * The summary is written again after every page, so a failed audit leaves
   * the scores of the pages before it.
   */
  protected function auditPages(): void {
    $summary = sprintf("## Lighthouse audit (%s)\n\n| Page | %s |\n|---|---|---|---|---|\n", $this->formFactor, implode(' | ', self::CATEGORIES));
    $this->writeSummary($summary);

    foreach ($this->pages as $position => $url) {
      $this->runTask('Audit ' . $url, $url, function () use ($position, $url, &$summary): void {
        $summary .= $this->auditPage($url, $this->reportDir . '/' . $this->buildReportName($position + 1, $url)) . "\n";
        $this->writeSummary($summary);
      });
    }

    $this->printNote(sprintf('Summary: %s', $this->getSummaryPath()));
  }

  /**
   * Fails when a score is below its budget.
   */
  protected function checkBudgets(): void {
    if ($this->breaches > 0) {
      throw new \RuntimeException(sprintf('Lighthouse found %d score(s) below the budget.', $this->breaches));
    }
  }

  /**
   * Audits a page and prints its scores.
   *
   * @param string $url
   *   The URL.
   * @param string $report
   *   Path of the reports, without an extension.
   *
   * @return string
   *   The row of the page in the summary.
   */
  protected function auditPage(string $url, string $report): string {
    $command_line = [
      'docker', 'compose', 'run', '--rm', '-T', 'lighthouse', 'lighthouse',
      $url,
      '--quiet',
      '--chrome-flags=' . $this->chromeFlags,
      '--only-categories=' . implode(',', array_keys(self::CATEGORIES)),
      '--output=json',
      '--output=html',
      '--output-path=' . $report,
    ];

    if ($this->formFactor === 'desktop') {
      $command_line[] = '--preset=desktop';
    }

    if (!$this->runProcess($command_line, $this->variables->all())->isSuccessful()) {
      throw new \RuntimeException(sprintf('Lighthouse could not audit %s.', $url));
    }

    $scores = $this->readScores($report . '.report.json');
    $row = '| ' . $url . ' |';

    foreach ($this->getBudgets() as $id => $budget) {
      $score = $scores[$id] ?? NULL;
      $cell = $score === NULL ? 'n/a' : (string) $score;
      $line = self::CATEGORIES[$id] . ': ' . $cell;

      if ($budget > 0) {
        $line .= sprintf(' (budget %d)', $budget);

        if ($score === NULL || $score < $budget) {
          $this->breaches++;
          $line .= ' - below budget';
          $cell .= sprintf(' (below %d)', $budget);
        }
      }

      $this->printNote($line);
      $row .= ' ' . $cell . ' |';
    }

    return $row;
  }

  /**
   * Reads the scores of a JSON report.
   *
   * @param string $report
   *   Path of the report.
   *
   * @return array<string, int|null>
   *   Scores from 0 to 100, keyed by category ID. NULL for a category that
   *   Lighthouse could not score.
   */
  protected function readScores(string $report): array {
    $data = json_decode($this->runInCli(['cat', $report])->getOutput(), TRUE);

    if (!is_array($data)) {
      throw new \RuntimeException(sprintf('Lighthouse did not write the report %s.', $report));
    }

    $scores = [];

    foreach (is_array($data['categories'] ?? NULL) ? $data['categories'] : [] as $id => $category) {
      $score = is_array($category) ? $category['score'] ?? NULL : NULL;
      $scores[(string) $id] = is_int($score) || is_float($score) ? (int) round($score * 100) : NULL;
    }

    return $scores;
  }

  /**
   * Writes the summary.
   *
   * @param string $content
   *   The content.
   */
  protected function writeSummary(string $content): void {
    if (!$this->runInCli(['sh', '-c', 'cat > "$1"', 'sh', $this->getSummaryPath()], $content)->isSuccessful()) {
      throw new \RuntimeException(sprintf('Unable to write the summary %s.', $this->getSummaryPath()));
    }
  }

  /**
   * Gets the path of the summary.
   *
   * @return string
   *   The path.
   */
  protected function getSummaryPath(): string {
    return $this->reportDir . '/summary.md';
  }

  /**
   * Runs a program in the 'cli' container and prints only its errors.
   *
   * @param list<string> $command_line
   *   The program and its arguments.
   * @param string|null $input
   *   The standard input, or NULL for none.
   *
   * @return \Symfony\Component\Process\Process
   *   The finished process.
   */
  protected function runInCli(array $command_line, ?string $input = NULL): Process {
    $process = $this->capture(['docker', 'compose', 'exec', '-T', 'cli', ...$command_line], $input);
    $errors = trim($process->getErrorOutput());

    if ($errors !== '') {
      $this->printError($errors);
    }

    return $process;
  }

  /**
   * Reads the pages of a sitemap.
   *
   * The sitemaps of a sitemap index are read too, but not an index in them.
   *
   * @param string $url
   *   URL of the sitemap.
   * @param int $limit
   *   The largest number of pages.
   * @param bool $is_nested
   *   Whether a sitemap index lists this sitemap.
   *
   * @return list<string>
   *   URLs of the pages. The base URL replaces their hosts, because the public
   *   host is not reachable in the containers.
   */
  protected function readSitemap(string $url, int $limit, bool $is_nested = FALSE): array {
    // The host of the base URL is known only on the Docker network.
    $process = $this->runInCli(['curl', '-fsSL', '--max-time', '60', $url]);
    $content = $process->getOutput();

    if (!$process->isSuccessful() || $content === '') {
      throw new \RuntimeException(sprintf('Unable to fetch the sitemap %s.', $url));
    }

    $is_index = str_contains($content, '<sitemapindex');

    if ($is_index && $is_nested) {
      return [];
    }

    $pages = [];

    foreach ($this->findLocations($content) as $location) {
      if (count($pages) >= $limit) {
        break;
      }

      $resolved = $this->resolveUrl($this->getPath($location));
      $pages = [...$pages, ...($is_index ? $this->readSitemap($resolved, $limit - count($pages), TRUE) : [$resolved])];
    }

    return $pages;
  }

  /**
   * Finds the '<loc>' values of a sitemap.
   *
   * @param string $content
   *   The sitemap.
   *
   * @return list<string>
   *   The values that are not empty.
   */
  protected function findLocations(string $content): array {
    preg_match_all('#<loc>([^<]*)</loc>#', str_replace(["\r", "\n"], '', $content), $matches);

    $locations = array_map(static fn(string $location): string => trim(str_replace('&amp;', '&', $location)), $matches[1]);

    return array_values(array_filter($locations, static fn(string $location): bool => $location !== ''));
  }

  /**
   * Resolves a path against the base URL.
   *
   * @param string $page
   *   The path. An absolute URL is returned as it is.
   *
   * @return string
   *   The URL.
   */
  protected function resolveUrl(string $page): string {
    if (str_contains($page, '://')) {
      return $page;
    }

    return preg_replace('#/$#', '', $this->baseUrl) . '/' . preg_replace('#^/#', '', $page);
  }

  /**
   * Gets the path of a URL, with its query and fragment.
   *
   * @param string $url
   *   The URL.
   *
   * @return string
   *   The path, or '/' if there is none.
   */
  protected function getPath(string $url): string {
    $position = strpos($url, '://');

    $address = $position === FALSE ? $url : substr($url, $position + 3);
    $path = substr($address, strcspn($address, '/?#'));

    return str_starts_with($path, '/') ? $path : '/' . $path;
  }

  /**
   * Builds the name of a page's reports.
   *
   * @param int $number
   *   Position of the page, which keeps the names of similar paths apart.
   * @param string $url
   *   URL of the page.
   *
   * @return string
   *   The name, without an extension.
   */
  protected function buildReportName(int $number, string $url): string {
    $name = ltrim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $this->getPath($url)), '-');
    // File systems limit the length of a file name.
    $name = rtrim(substr($name, 0, self::MAX_NAME_LENGTH), '-');

    return sprintf('%02d-%s', $number, $name === '' ? 'front' : $name);
  }

}
