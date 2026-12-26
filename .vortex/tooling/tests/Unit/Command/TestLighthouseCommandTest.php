<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Command\TestLighthouseCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for the 'test lighthouse' command.
 */
#[CoversClass(TestLighthouseCommand::class)]
#[Group('cli')]
class TestLighthouseCommandTest extends CommandTestCase {

  const CHROME_FLAGS = '--headless=new --no-sandbox --disable-dev-shm-usage';

  const GOOD = '{"categories":{"performance":{"score":0.91},"accessibility":{"score":1},"best-practices":{"score":0.96},"seo":{"score":0.8}}}';

  const POOR = '{"categories":{"performance":{"score":0.42},"accessibility":{"score":0.87},"best-practices":{"score":1},"seo":{"score":null}}}';

  const GOOD_ROW = '| 91 | 100 | 96 | 80 |';

  const CAT = 'docker compose exec -T cli cat ';

  const CURL = 'docker compose exec -T cli curl -fsSL --max-time 60 ';

  /**
   * Tests a run that audits every page.
   *
   * @param array<string, mixed> $input
   *   The command input.
   * @param array<string, string> $env
   *   Environment variables.
   * @param array<string, array{0?: string, 1?: int}> $responses
   *   Responses of Docker. Reports have good scores by default.
   * @param list<string> $fetched
   *   URLs of the sitemaps that are read.
   * @param list<array{string, string, string}> $pages
   *   The URL, the report name and the scores in the summary of each page.
   * @param list<string> $expected
   *   Strings that the output has ('* ') or does not have ('! ').
   * @param int $exit_code
   *   The exit code.
   */
  #[DataProvider('dataProviderAudit')]
  public function testAudit(array $input, array $env, array $responses, array $fetched, array $pages, array $expected, int $exit_code = 0): void {
    self::envSetMultiple($env);
    $this->createPrograms(['docker'], $responses + [self::CAT . '*' => [self::GOOD]]);

    $tester = $this->runCommand(['command' => 'test lighthouse'] + $input);

    $output = $tester->getDisplay() . $tester->getErrorOutput();
    $this->assertSame($exit_code, $tester->getStatusCode(), $output);
    $this->assertStringContainsOrNot($output, $expected);

    $dir = $env['VORTEX_LIGHTHOUSE_REPORT_DIR'] ?? '.logs/lighthouse';
    $form_factor = $env['VORTEX_LIGHTHOUSE_FORM_FACTOR'] ?? 'mobile';
    $chrome_flags = $env['VORTEX_LIGHTHOUSE_CHROME_FLAGS'] ?? self::CHROME_FLAGS;
    $write = sprintf('docker compose exec -T cli sh -c cat > "$1" sh %s/summary.md < ', $dir);
    $summary = sprintf("## Lighthouse audit (%s)\n\n| Page | Performance | Accessibility | Best practices | SEO |\n|---|---|---|---|---|\n", $form_factor);

    $calls = array_map(static fn(string $url): string => self::CURL . $url, $fetched);
    $calls[] = 'docker compose exec -T cli mkdir -p ' . $dir;
    $calls[] = 'docker compose exec -T cli sh -c rm -f "$1"/*.report.html "$1"/*.report.json sh ' . $dir;
    $calls[] = $write . $summary;

    foreach ($pages as [$url, $name, $scores]) {
      $calls[] = sprintf('docker compose run --rm -T lighthouse lighthouse %s --quiet --chrome-flags=%s --only-categories=performance,accessibility,best-practices,seo --output=json --output=html --output-path=%s/%s%s', $url, $chrome_flags, $dir, $name, $form_factor === 'desktop' ? ' --preset=desktop' : '');
      $calls[] = sprintf('%s%s/%s.report.json', self::CAT, $dir, $name);
      $summary .= sprintf("| %s %s\n", $url, $scores);
      $calls[] = $write . $summary;
    }

    $this->assertSame($calls, $this->getCalls());
    $this->assertDirectoryDoesNotExist($dir, 'The report directory of the host is not touched.');
  }

  public static function dataProviderAudit(): array {
    $front = ['http://webserver:8080/', '01-front', self::GOOD_ROW];
    $long = str_repeat('a', 300);

    $sitemap = implode("\r\n", [
      '<?xml version="1.0"?>',
      '<urlset>',
      '<url><loc>https://www.example.com/</loc></url>',
      '<url><loc>',
      '  http://example-site.docker.amazee.io/node/1',
      '</loc></url>',
      '<url><loc> </loc></url>',
      '<url><loc>https://www.example.com/search?a=1&amp;b=2</loc></url>',
      '<url><loc>https://www.example.com/node/4</loc></url>',
      '</urlset>',
    ]);

    $sitemap_index = '<sitemapindex><sitemap><loc>https://www.example.com/sitemaps/pages</loc></sitemap><sitemap><loc>https://www.example.com/sitemap.xml?page=2</loc></sitemap><sitemap><loc>https://www.example.com/sitemap.xml?page=3</loc></sitemap></sitemapindex>';

    return [
      'default page' => [
        [],
        [],
        [],
        [],
        [$front],
        [
          '* Pages to audit: 1',
          '* Form factor: mobile',
          '* Reports: .logs/lighthouse',
          '* [TASK] Audit http://webserver:8080/',
          '* Performance: 91',
          '* Accessibility: 100',
          '* Best practices: 96',
          '* SEO: 80',
          '* [ OK ] http://webserver:8080/',
          '* Summary: .logs/lighthouse/summary.md',
          '* [ OK ] audit-pages',
          '! (budget',
          '! Discovering pages',
          '! check-budgets',
        ],
      ],
      // Arguments replace the configured list, and a repeated page is audited
      // once.
      'pages given as arguments' => [
        ['pages' => ['about-us', 'https://example.com/news?page=2', '/about-us']],
        ['VORTEX_LIGHTHOUSE_URLS' => '/configured'],
        [],
        [],
        [['http://webserver:8080/about-us', '01-about-us', self::GOOD_ROW], ['https://example.com/news?page=2', '02-news-page-2', self::GOOD_ROW]],
        ['* Pages to audit: 2', '! /configured'],
      ],
      'long path is cut in the report name' => [
        ['pages' => ['/search?q=' . $long]],
        [],
        [],
        [],
        [['http://webserver:8080/search?q=' . $long, '01-search-q-' . str_repeat('a', 91), self::GOOD_ROW]],
        ['* Pages to audit: 1'],
      ],
      'numeric path' => [
        ['pages' => ['/0']],
        [],
        [],
        [],
        [['http://webserver:8080/0', '01-0', self::GOOD_ROW]],
        ['* Pages to audit: 1'],
      ],
      'desktop with custom settings' => [
        [],
        [
          'VORTEX_LIGHTHOUSE_BASE_URL' => 'http://web.local/',
          'VORTEX_LIGHTHOUSE_URLS' => '/, /node/1 ,/node/1',
          'VORTEX_LIGHTHOUSE_FORM_FACTOR' => 'desktop',
          'VORTEX_LIGHTHOUSE_REPORT_DIR' => 'reports/lh',
          'VORTEX_LIGHTHOUSE_CHROME_FLAGS' => '--headless=new',
        ],
        [],
        [],
        [['http://web.local/', '01-front', self::GOOD_ROW], ['http://web.local/node/1', '02-node-1', self::GOOD_ROW]],
        ['* Pages to audit: 2', '* Form factor: desktop', '* Reports: reports/lh', '* Summary: reports/lh/summary.md'],
      ],
      // The base URL replaces the hosts, the front page is not repeated and
      // the 4th page is over the limit.
      'pages of a sitemap' => [
        [],
        ['VORTEX_LIGHTHOUSE_SITEMAP' => '/sitemap.xml', 'VORTEX_LIGHTHOUSE_SITEMAP_LIMIT' => '3'],
        [self::CURL . 'http://webserver:8080/sitemap.xml' => [$sitemap]],
        ['http://webserver:8080/sitemap.xml'],
        [$front, ['http://webserver:8080/node/1', '02-node-1', self::GOOD_ROW], ['http://webserver:8080/search?a=1&b=2', '03-search-a-1-b-2', self::GOOD_ROW]],
        [
          '* Discovering pages from the sitemap http://webserver:8080/sitemap.xml.',
          '* Discovered 3 page(s) from the sitemap.',
          '* Pages to audit: 3',
          '! /node/4',
        ],
      ],
      // The first 2 sitemaps reach the limit, so the 3rd is not read.
      'pages of a sitemap index' => [
        [],
        ['VORTEX_LIGHTHOUSE_URLS' => '/about', 'VORTEX_LIGHTHOUSE_SITEMAP' => 'https://www.example.com/sitemap.xml', 'VORTEX_LIGHTHOUSE_SITEMAP_LIMIT' => '2'],
        [
          self::CURL . 'https://www.example.com/sitemap.xml' => [$sitemap_index],
          self::CURL . 'http://webserver:8080/sitemaps/pages' => ['<urlset><url><loc>https://www.example.com/node/2</loc></url></urlset>'],
          self::CURL . 'http://webserver:8080/sitemap.xml?page=2' => ['<urlset><url><loc>https://www.example.com/node/3</loc></url><url><loc>https://www.example.com/node/4</loc></url></urlset>'],
        ],
        ['https://www.example.com/sitemap.xml', 'http://webserver:8080/sitemaps/pages', 'http://webserver:8080/sitemap.xml?page=2'],
        [['http://webserver:8080/about', '01-about', self::GOOD_ROW], ['http://webserver:8080/node/2', '02-node-2', self::GOOD_ROW], ['http://webserver:8080/node/3', '03-node-3', self::GOOD_ROW]],
        ['* Discovered 2 page(s) from the sitemap.', '* Pages to audit: 3', '! /node/4', '! page=3'],
      ],
      'page of a sitemap with a query and no path' => [
        [],
        ['VORTEX_LIGHTHOUSE_SITEMAP' => '/sitemap.xml'],
        [self::CURL . 'http://webserver:8080/sitemap.xml' => ['<urlset><url><loc>https://www.example.com?back=/a</loc></url></urlset>']],
        ['http://webserver:8080/sitemap.xml'],
        [$front, ['http://webserver:8080/?back=/a', '02-back-a', self::GOOD_ROW]],
        ['* Pages to audit: 2'],
      ],
      'sitemap index in a sitemap index is ignored' => [
        [],
        ['VORTEX_LIGHTHOUSE_SITEMAP' => '/sitemap.xml'],
        [
          self::CURL . 'http://webserver:8080/sitemap.xml' => ['<sitemapindex><sitemap><loc>https://www.example.com/sitemaps/nested</loc></sitemap></sitemapindex>'],
          self::CURL . 'http://webserver:8080/sitemaps/nested' => ['<sitemapindex><sitemap><loc>https://www.example.com/sitemaps/deep</loc></sitemap></sitemapindex>'],
        ],
        ['http://webserver:8080/sitemap.xml', 'http://webserver:8080/sitemaps/nested'],
        [$front],
        ['* Discovered 0 page(s) from the sitemap.', '* Pages to audit: 1'],
      ],
      'scores that meet their budgets' => [
        [],
        [
          'VORTEX_LIGHTHOUSE_BUDGET_PERFORMANCE' => '91',
          'VORTEX_LIGHTHOUSE_BUDGET_ACCESSIBILITY' => '100',
          'VORTEX_LIGHTHOUSE_BUDGET_BEST_PRACTICES' => '90',
          'VORTEX_LIGHTHOUSE_BUDGET_SEO' => '80',
        ],
        [],
        [],
        [$front],
        [
          '* Performance: 91 (budget 91)',
          '* Accessibility: 100 (budget 100)',
          '* Best practices: 96 (budget 90)',
          '* SEO: 80 (budget 80)',
          '* [ OK ] check-budgets',
          '! below budget',
        ],
      ],
      'score that Lighthouse could not compute' => [
        [],
        [],
        [self::CAT . '*' => [self::POOR]],
        [],
        [['http://webserver:8080/', '01-front', '| 42 | 87 | 100 | n/a |']],
        ['* SEO: n/a'],
      ],
      'categories missing from the report' => [
        [],
        [],
        [self::CAT . '*' => ['{"categories":{"performance":{"score":0.5},"seo":{}}}']],
        [],
        [['http://webserver:8080/', '01-front', '| 50 | n/a | n/a | n/a |']],
        ['* Performance: 50', '* Accessibility: n/a', '* SEO: n/a'],
      ],
      // Every page is audited before the command fails, and a category
      // without a score counts as below its budget.
      'scores below their budgets' => [
        [],
        [
          'VORTEX_LIGHTHOUSE_URLS' => '/ /slow',
          'VORTEX_LIGHTHOUSE_BUDGET_PERFORMANCE' => '50',
          'VORTEX_LIGHTHOUSE_BUDGET_ACCESSIBILITY' => '90',
          'VORTEX_LIGHTHOUSE_BUDGET_SEO' => '70',
        ],
        [self::CAT . '.logs/lighthouse/02-slow.report.json' => [self::POOR]],
        [],
        [$front, ['http://webserver:8080/slow', '02-slow', '| 42 (below 50) | 87 (below 90) | 100 | n/a (below 70) |']],
        [
          '* Performance: 91 (budget 50)',
          '* Performance: 42 (budget 50) - below budget',
          '* Accessibility: 87 (budget 90) - below budget',
          '* Best practices: 100',
          '* SEO: n/a (budget 70) - below budget',
          '* Summary: .logs/lighthouse/summary.md',
          '* [FAIL] check-budgets',
          '* Lighthouse found 3 score(s) below the budget.',
        ],
        1,
      ],
    ];
  }

  /**
   * Tests a run that stops.
   *
   * @param array<string, string> $env
   *   Environment variables.
   * @param array<string, array{0?: string, 1?: int}> $responses
   *   Responses of Docker.
   * @param list<string> $expected
   *   Strings that the output has ('* ') or does not have ('! ').
   */
  #[DataProvider('dataProviderFailure')]
  public function testFailure(array $env, array $responses, array $expected): void {
    self::envSetMultiple($env);
    $this->createPrograms(['docker'], $responses + [self::CAT . '*' => [self::GOOD]]);

    $tester = $this->runCommand(['command' => 'test lighthouse']);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsOrNot($tester->getDisplay() . $tester->getErrorOutput(), $expected);
  }

  public static function dataProviderFailure(): array {
    $sitemap = ['VORTEX_LIGHTHOUSE_SITEMAP' => '/sitemap.xml'];
    $write = 'docker compose exec -T cli sh -c cat > "$1" sh .logs/lighthouse/summary.md < ';
    $header = "## Lighthouse audit (mobile)\n\n| Page | Performance | Accessibility | Best practices | SEO |\n|---|---|---|---|---|\n";
    $no_report = ['* Lighthouse did not write the report .logs/lighthouse/01-front.report.json.', '! [ OK ] http://webserver:8080/'];

    return [
      'sitemap cannot be fetched' => [
        $sitemap,
        [self::CURL . '*' => ['', 22]],
        ['* Unable to fetch the sitemap http://webserver:8080/sitemap.xml.', '! [TASK] Audit'],
      ],
      'sitemap is empty' => [
        $sitemap,
        [],
        ['* Unable to fetch the sitemap http://webserver:8080/sitemap.xml.'],
      ],
      'child sitemap cannot be fetched' => [
        $sitemap,
        [
          self::CURL . 'http://webserver:8080/sitemap.xml' => ['<sitemapindex><sitemap><loc>https://www.example.com/sitemaps/pages</loc></sitemap></sitemapindex>'],
          self::CURL . 'http://webserver:8080/sitemaps/pages' => ['', 22],
        ],
        ['* Unable to fetch the sitemap http://webserver:8080/sitemaps/pages.'],
      ],
      'no pages' => [
        ['VORTEX_LIGHTHOUSE_URLS' => ','],
        [],
        ['* No pages to audit. Set VORTEX_LIGHTHOUSE_URLS or VORTEX_LIGHTHOUSE_SITEMAP.', '! [TASK] Audit'],
      ],
      'report directory cannot be created' => [
        [],
        ['docker compose exec -T cli mkdir *' => ['', 1]],
        ['* Unable to create the report directory .logs/lighthouse.', '! [TASK] Audit'],
      ],
      'previous reports cannot be removed' => [
        [],
        ['docker compose exec -T cli sh -c rm *' => ['', 1]],
        ['* Unable to remove the previous reports from .logs/lighthouse.', '! [TASK] Audit'],
      ],
      'summary cannot be written' => [
        [],
        [$write . $header => ['', 1]],
        ['* Unable to write the summary .logs/lighthouse/summary.md.', '! [TASK] Audit http'],
      ],
      'summary cannot be updated after a page' => [
        [],
        [$write . $header . '| http://webserver:8080/ ' . self::GOOD_ROW . "\n" => ['', 1]],
        ['* [TASK] Audit http', '* Unable to write the summary .logs/lighthouse/summary.md.', '! [ OK ] http://webserver:8080/'],
      ],
      'page cannot be audited' => [
        [],
        ['docker compose run *' => ['Runtime error encountered: ERRORED_DOCUMENT_REQUEST', 1]],
        ['* Runtime error encountered: ERRORED_DOCUMENT_REQUEST', '* [FAIL] http://webserver:8080/', '* Lighthouse could not audit http://webserver:8080/.'],
      ],
      'report cannot be read' => [[], [self::CAT . '*' => ['', 1]], $no_report],
      'report is empty' => [[], [self::CAT . '*' => ['']], $no_report],
      'report is not JSON' => [[], [self::CAT . '*' => ['<html>Not JSON</html>']], $no_report],
      'unsupported form factor' => [
        ['VORTEX_LIGHTHOUSE_FORM_FACTOR' => 'tablet'],
        [],
        ['* [FAIL] VORTEX_LIGHTHOUSE_FORM_FACTOR must be mobile or desktop, but it is "tablet".'],
      ],
      'budget above 100' => [
        ['VORTEX_LIGHTHOUSE_BUDGET_SEO' => '101'],
        [],
        ['* [FAIL] VORTEX_LIGHTHOUSE_BUDGET_SEO must be from 0 to 100, but it is "101".'],
      ],
      'budget that is not a number' => [
        ['VORTEX_LIGHTHOUSE_BUDGET_BEST_PRACTICES' => 'high'],
        [],
        ['* [FAIL] VORTEX_LIGHTHOUSE_BUDGET_BEST_PRACTICES must be a whole number, but it is "high"'],
      ],
      'negative budget' => [
        ['VORTEX_LIGHTHOUSE_BUDGET_PERFORMANCE' => '-1'],
        [],
        ['* [FAIL] VORTEX_LIGHTHOUSE_BUDGET_PERFORMANCE must be from 0 to 100, but it is "-1".'],
      ],
      'sitemap limit that is not a number' => [
        ['VORTEX_LIGHTHOUSE_SITEMAP_LIMIT' => 'all'],
        [],
        ['* [FAIL] VORTEX_LIGHTHOUSE_SITEMAP_LIMIT must be a whole number, but it is "all"'],
      ],
      'negative sitemap limit' => [
        ['VORTEX_LIGHTHOUSE_SITEMAP_LIMIT' => '-1'],
        [],
        ['* [FAIL] VORTEX_LIGHTHOUSE_SITEMAP_LIMIT must be 0 or more, but it is "-1".'],
      ],
    ];
  }

  public function testErrorsOfTheContainerArePrinted(): void {
    file_put_contents('bin/docker', "#!" . PHP_BINARY . "\n<?php fwrite(STDERR, 'service \"cli\" is not running'); exit(1);");
    chmod('bin/docker', 0755);

    $tester = $this->runCommand(['command' => 'test lighthouse']);

    $this->assertStringContainsString('service "cli" is not running', $tester->getErrorOutput());
  }

}
