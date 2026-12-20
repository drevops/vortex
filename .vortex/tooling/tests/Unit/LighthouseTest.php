<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\Tests\Exceptions\QuitErrorException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests for the Lighthouse script.
 *
 * The script defines functions, so every test runs in its own process.
 */
#[Group('utility')]
#[RunTestsInSeparateProcesses]
class LighthouseTest extends UnitTestCase {

  protected const REPORT_DIR = '.logs/lighthouse';

  protected const CHROME_FLAGS = '--headless=new --no-sandbox --disable-dev-shm-usage';

  protected const GOOD = '{"categories":{"performance":{"score":0.91},"accessibility":{"score":1},"best-practices":{"score":0.96},"seo":{"score":0.8}}}';

  protected const POOR = '{"categories":{"performance":{"score":0.42},"accessibility":{"score":0.87},"best-practices":{"score":1},"seo":{"score":null}}}';

  protected const PREPARE_MKDIR = "docker compose exec -T cli mkdir -p '.logs/lighthouse'";

  protected const PREPARE_RM = "docker compose exec -T cli sh -c 'rm -f \"\$1\"/*.report.html \"\$1\"/*.report.json' sh '.logs/lighthouse'";

  protected const AUDIT_FRONT = "docker compose run --rm -T lighthouse lighthouse 'http://webserver:8080/' '--quiet' '--chrome-flags=--headless=new --no-sandbox --disable-dev-shm-usage' '--only-categories=performance,accessibility,best-practices,seo' '--output=json' '--output=html' '--output-path=.logs/lighthouse/01-front'";

  protected const READ_FRONT = "docker compose exec -T cli cat '.logs/lighthouse/01-front.report.json'";

  protected const ROW_FRONT = '| http://webserver:8080/ | 91 | 100 | 96 | 80 |';

  protected function setUp(): void {
    parent::setUp();

    self::envUnsetPrefix('VORTEX_LIGHTHOUSE_');
  }

  #[DataProvider('dataProviderLighthouse')]
  public function testLighthouse(array $args, array $env_vars, array $files, array $commands, array $fetches, array $expected, bool $fails = FALSE): void {
    $GLOBALS['argv'] = array_merge(['vortex-lighthouse'], $args);
    $this->envSetMultiple($env_vars);
    $this->createDirectoryStructure(self::$tmp, $files);

    if ($commands !== []) {
      $this->mockPassthruMultiple($commands);
    }

    if ($fetches !== []) {
      $this->mockShellExecCommands($fetches);
    }

    try {
      $output = $this->runScript('src/vortex-lighthouse', $fails ? 1 : NULL, self::$tmp);
    }
    catch (QuitErrorException $e) {
      $this->assertLighthouseResult($e->getOutput(), $expected, $env_vars, $files);

      throw $e;
    }

    $this->assertLighthouseResult($output, $expected, $env_vars, $files);
  }

  public static function dataProviderLighthouse(): array {
    $long = str_repeat('a', 300);
    $stem = 'search-q-' . str_repeat('a', 91);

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

    $desktop_rows = ['| http://web.local/ | 91 | 100 | 96 | 80 |', '| http://web.local/node/1 | 91 | 100 | 96 | 80 |'];

    return [
      'audit the default page' => [
        'args' => [],
        'env_vars' => [],
        'files' => [],
        'commands' => [
          ['cmd' => self::PREPARE_MKDIR],
          ['cmd' => self::PREPARE_RM],
          self::summary([]),
          ['cmd' => self::AUDIT_FRONT],
          self::summary([self::ROW_FRONT]),
        ],
        'fetches' => [
          ['cmd' => self::READ_FRONT, 'value' => self::GOOD],
        ],
        'expected' => [
          '* [INFO] Started Lighthouse audit.',
          '* Pages to audit: 1',
          '* Form factor: mobile',
          '* Reports: .logs/lighthouse',
          '* [TASK] Auditing http://webserver:8080/.',
          '* Performance: 91',
          '* Accessibility: 100',
          '* Best practices: 96',
          '* SEO: 80',
          '* [ OK ] Audited http://webserver:8080/.',
          '* Summary: .logs/lighthouse/summary.md',
          '* [ OK ] Finished Lighthouse audit.',
          '! (budget',
          '! Discovering pages',
        ],
      ],

      // Arguments replace the configured list, and a repeated page is audited
      // once.
      'audit pages passed as arguments' => [
        'args' => ['about-us', 'https://example.com/news?page=2', '/about-us'],
        'env_vars' => ['VORTEX_LIGHTHOUSE_URLS' => '/configured'],
        'files' => [],
        'commands' => [
          ['cmd' => self::PREPARE_MKDIR],
          ['cmd' => self::PREPARE_RM],
          self::summary([]),
          self::audit('http://webserver:8080/about-us', '01-about-us'),
          self::summary(['| http://webserver:8080/about-us | 91 | 100 | 96 | 80 |']),
          self::audit('https://example.com/news?page=2', '02-news-page-2'),
          self::summary(['| http://webserver:8080/about-us | 91 | 100 | 96 | 80 |', '| https://example.com/news?page=2 | 91 | 100 | 96 | 80 |']),
        ],
        'fetches' => [
          self::read('01-about-us', self::GOOD),
          self::read('02-news-page-2', self::GOOD),
        ],
        'expected' => [
          '* Pages to audit: 2',
          '* Audited http://webserver:8080/about-us.',
          '* Audited https://example.com/news?page=2.',
          '! /configured',
        ],
      ],

      'cut a long path in the report name' => [
        'args' => ['/search?q=' . $long],
        'env_vars' => [],
        'files' => [],
        'commands' => [
          ['cmd' => self::PREPARE_MKDIR],
          ['cmd' => self::PREPARE_RM],
          self::summary([]),
          self::audit('http://webserver:8080/search?q=' . $long, '01-' . $stem),
          self::summary(['| http://webserver:8080/search?q=' . $long . ' | 91 | 100 | 96 | 80 |']),
        ],
        'fetches' => [
          self::read('01-' . $stem, self::GOOD),
        ],
        'expected' => [
          '* Finished Lighthouse audit.',
        ],
      ],

      'name a page with a numeric path' => [
        'args' => ['/0'],
        'env_vars' => [],
        'files' => [],
        'commands' => [
          ['cmd' => self::PREPARE_MKDIR],
          ['cmd' => self::PREPARE_RM],
          self::summary([]),
          self::audit('http://webserver:8080/0', '01-0'),
          self::summary(['| http://webserver:8080/0 | 91 | 100 | 96 | 80 |']),
        ],
        'fetches' => [
          self::read('01-0', self::GOOD),
        ],
        'expected' => [
          '* Finished Lighthouse audit.',
        ],
      ],

      // Files on the host are left alone, because every report file is
      // written through the 'cli' container.
      'audit configured pages on desktop with custom settings' => [
        'args' => [],
        'env_vars' => [
          'VORTEX_LIGHTHOUSE_BASE_URL' => 'http://web.local/',
          'VORTEX_LIGHTHOUSE_URLS' => '/, /node/1 ,/node/1',
          'VORTEX_LIGHTHOUSE_FORM_FACTOR' => 'desktop',
          'VORTEX_LIGHTHOUSE_REPORT_DIR' => 'reports/lh',
          'VORTEX_LIGHTHOUSE_CHROME_FLAGS' => '--headless=new',
        ],
        'files' => [
          'reports' => [
            'lh' => [
              'summary.md' => '| http://stale.example.com/ | 1 | 1 | 1 | 1 |',
            ],
          ],
        ],
        'commands' => [
          ['cmd' => "docker compose exec -T cli mkdir -p 'reports/lh'"],
          ['cmd' => "docker compose exec -T cli sh -c 'rm -f \"\$1\"/*.report.html \"\$1\"/*.report.json' sh 'reports/lh'"],
          self::summary([], 'desktop', 'reports/lh'),
          ['cmd' => "docker compose run --rm -T lighthouse lighthouse 'http://web.local/' '--quiet' '--chrome-flags=--headless=new' '--only-categories=performance,accessibility,best-practices,seo' '--output=json' '--output=html' '--output-path=reports/lh/01-front' '--preset=desktop'"],
          self::summary([$desktop_rows[0]], 'desktop', 'reports/lh'),
          ['cmd' => "docker compose run --rm -T lighthouse lighthouse 'http://web.local/node/1' '--quiet' '--chrome-flags=--headless=new' '--only-categories=performance,accessibility,best-practices,seo' '--output=json' '--output=html' '--output-path=reports/lh/02-node-1' '--preset=desktop'"],
          self::summary($desktop_rows, 'desktop', 'reports/lh'),
        ],
        'fetches' => [
          ['cmd' => "docker compose exec -T cli cat 'reports/lh/01-front.report.json'", 'value' => self::GOOD],
          ['cmd' => "docker compose exec -T cli cat 'reports/lh/02-node-1.report.json'", 'value' => self::GOOD],
        ],
        'expected' => [
          '* Pages to audit: 2',
          '* Form factor: desktop',
          '* Reports: reports/lh',
          '* Summary: reports/lh/summary.md',
          '* Finished Lighthouse audit.',
        ],
      ],

      // Hosts are replaced with the base URL, a '<loc>' wrapped across lines
      // is read, the front page is not repeated and the 4th page is over the
      // limit.
      'audit pages discovered from the sitemap' => [
        'args' => [],
        'env_vars' => [
          'VORTEX_LIGHTHOUSE_SITEMAP' => '/sitemap.xml',
          'VORTEX_LIGHTHOUSE_SITEMAP_LIMIT' => '3',
        ],
        'files' => [],
        'commands' => [
          ['cmd' => self::PREPARE_MKDIR],
          ['cmd' => self::PREPARE_RM],
          self::summary([]),
          self::audit('http://webserver:8080/', '01-front'),
          self::summary([self::ROW_FRONT]),
          self::audit('http://webserver:8080/node/1', '02-node-1'),
          self::summary([self::ROW_FRONT, '| http://webserver:8080/node/1 | 91 | 100 | 96 | 80 |']),
          self::audit('http://webserver:8080/search?a=1&b=2', '03-search-a-1-b-2'),
          self::summary([self::ROW_FRONT, '| http://webserver:8080/node/1 | 91 | 100 | 96 | 80 |', '| http://webserver:8080/search?a=1&b=2 | 91 | 100 | 96 | 80 |']),
        ],
        'fetches' => [
          self::fetch('http://webserver:8080/sitemap.xml', $sitemap),
          self::read('01-front', self::GOOD),
          self::read('02-node-1', self::GOOD),
          self::read('03-search-a-1-b-2', self::GOOD),
        ],
        'expected' => [
          '* [TASK] Discovering pages from the sitemap http://webserver:8080/sitemap.xml.',
          '* [ OK ] Discovered 3 page(s) from the sitemap.',
          '* Pages to audit: 3',
          '! /node/4',
          '* Finished Lighthouse audit.',
        ],
      ],

      // A child sitemap needs no '.xml' suffix, and the 3rd child is not
      // fetched because the first 2 already reach the limit.
      'follow a sitemap index' => [
        'args' => [],
        'env_vars' => [
          'VORTEX_LIGHTHOUSE_URLS' => '/about',
          'VORTEX_LIGHTHOUSE_SITEMAP' => 'https://www.example.com/sitemap.xml',
          'VORTEX_LIGHTHOUSE_SITEMAP_LIMIT' => '2',
        ],
        'files' => [],
        'commands' => [
          ['cmd' => self::PREPARE_MKDIR],
          ['cmd' => self::PREPARE_RM],
          self::summary([]),
          self::audit('http://webserver:8080/about', '01-about'),
          self::summary(['| http://webserver:8080/about | 91 | 100 | 96 | 80 |']),
          self::audit('http://webserver:8080/node/2', '02-node-2'),
          self::summary(['| http://webserver:8080/about | 91 | 100 | 96 | 80 |', '| http://webserver:8080/node/2 | 91 | 100 | 96 | 80 |']),
          self::audit('http://webserver:8080/node/3', '03-node-3'),
          self::summary(['| http://webserver:8080/about | 91 | 100 | 96 | 80 |', '| http://webserver:8080/node/2 | 91 | 100 | 96 | 80 |', '| http://webserver:8080/node/3 | 91 | 100 | 96 | 80 |']),
        ],
        'fetches' => [
          self::fetch('https://www.example.com/sitemap.xml', $sitemap_index),
          self::fetch('http://webserver:8080/sitemaps/pages', '<urlset><url><loc>https://www.example.com/node/2</loc></url></urlset>'),
          self::fetch('http://webserver:8080/sitemap.xml?page=2', '<urlset><url><loc>https://www.example.com/node/3</loc></url><url><loc>https://www.example.com/node/4</loc></url></urlset>'),
          self::read('01-about', self::GOOD),
          self::read('02-node-2', self::GOOD),
          self::read('03-node-3', self::GOOD),
        ],
        'expected' => [
          '* Discovered 2 page(s) from the sitemap.',
          '* Pages to audit: 3',
          '! /node/4',
          '! page=3',
          '* Finished Lighthouse audit.',
        ],
      ],

      'ignore a sitemap index nested in a sitemap index' => [
        'args' => [],
        'env_vars' => ['VORTEX_LIGHTHOUSE_SITEMAP' => '/sitemap.xml'],
        'files' => [],
        'commands' => [
          ['cmd' => self::PREPARE_MKDIR],
          ['cmd' => self::PREPARE_RM],
          self::summary([]),
          ['cmd' => self::AUDIT_FRONT],
          self::summary([self::ROW_FRONT]),
        ],
        'fetches' => [
          self::fetch('http://webserver:8080/sitemap.xml', '<sitemapindex><sitemap><loc>https://www.example.com/sitemaps/nested</loc></sitemap></sitemapindex>'),
          self::fetch('http://webserver:8080/sitemaps/nested', '<sitemapindex><sitemap><loc>https://www.example.com/sitemaps/deep</loc></sitemap></sitemapindex>'),
          ['cmd' => self::READ_FRONT, 'value' => self::GOOD],
        ],
        'expected' => [
          '* Discovered 0 page(s) from the sitemap.',
          '* Pages to audit: 1',
          '* Finished Lighthouse audit.',
        ],
      ],

      'pass when every score meets its budget' => [
        'args' => [],
        'env_vars' => [
          'VORTEX_LIGHTHOUSE_BUDGET_PERFORMANCE' => '91',
          'VORTEX_LIGHTHOUSE_BUDGET_ACCESSIBILITY' => '100',
          'VORTEX_LIGHTHOUSE_BUDGET_BEST_PRACTICES' => '90',
          'VORTEX_LIGHTHOUSE_BUDGET_SEO' => '80',
        ],
        'files' => [],
        'commands' => [
          ['cmd' => self::PREPARE_MKDIR],
          ['cmd' => self::PREPARE_RM],
          self::summary([]),
          ['cmd' => self::AUDIT_FRONT],
          self::summary([self::ROW_FRONT]),
        ],
        'fetches' => [
          ['cmd' => self::READ_FRONT, 'value' => self::GOOD],
        ],
        'expected' => [
          '* Performance: 91 (budget 91)',
          '* Accessibility: 100 (budget 100)',
          '* Best practices: 96 (budget 90)',
          '* SEO: 80 (budget 80)',
          '! below budget',
          '* Finished Lighthouse audit.',
        ],
      ],

      'report a score Lighthouse could not compute without a budget' => [
        'args' => [],
        'env_vars' => [],
        'files' => [],
        'commands' => [
          ['cmd' => self::PREPARE_MKDIR],
          ['cmd' => self::PREPARE_RM],
          self::summary([]),
          ['cmd' => self::AUDIT_FRONT],
          self::summary(['| http://webserver:8080/ | 42 | 87 | 100 | n/a |']),
        ],
        'fetches' => [
          ['cmd' => self::READ_FRONT, 'value' => self::POOR],
        ],
        'expected' => [
          '* SEO: n/a',
          '* Finished Lighthouse audit.',
        ],
      ],

      'report categories missing from the report' => [
        'args' => [],
        'env_vars' => [],
        'files' => [],
        'commands' => [
          ['cmd' => self::PREPARE_MKDIR],
          ['cmd' => self::PREPARE_RM],
          self::summary([]),
          ['cmd' => self::AUDIT_FRONT],
          self::summary(['| http://webserver:8080/ | 50 | n/a | n/a | n/a |']),
        ],
        'fetches' => [
          ['cmd' => self::READ_FRONT, 'value' => '{"categories":{"performance":{"score":0.5},"seo":{}}}'],
        ],
        'expected' => [
          '* Performance: 50',
          '* Accessibility: n/a',
          '* SEO: n/a',
          '* Finished Lighthouse audit.',
        ],
      ],

      // Every page is audited before the audit fails, and a category
      // Lighthouse could not score counts as below its budget.
      'fail when scores are below their budgets' => [
        'args' => [],
        'env_vars' => [
          'VORTEX_LIGHTHOUSE_URLS' => '/ /slow',
          'VORTEX_LIGHTHOUSE_BUDGET_PERFORMANCE' => '50',
          'VORTEX_LIGHTHOUSE_BUDGET_ACCESSIBILITY' => '90',
          'VORTEX_LIGHTHOUSE_BUDGET_SEO' => '70',
        ],
        'files' => [],
        'commands' => [
          ['cmd' => self::PREPARE_MKDIR],
          ['cmd' => self::PREPARE_RM],
          self::summary([]),
          ['cmd' => self::AUDIT_FRONT],
          self::summary([self::ROW_FRONT]),
          self::audit('http://webserver:8080/slow', '02-slow'),
          self::summary([self::ROW_FRONT, '| http://webserver:8080/slow | 42 (below 50) | 87 (below 90) | 100 | n/a (below 70) |']),
        ],
        'fetches' => [
          ['cmd' => self::READ_FRONT, 'value' => self::GOOD],
          self::read('02-slow', self::POOR),
        ],
        'expected' => [
          '* Performance: 91 (budget 50)',
          '* Performance: 42 (budget 50) - below budget',
          '* Accessibility: 87 (budget 90) - below budget',
          '* Best practices: 100',
          '* SEO: n/a (budget 70) - below budget',
          '* Audited http://webserver:8080/slow.',
          '* Summary: .logs/lighthouse/summary.md',
          '* [FAIL] Lighthouse found 3 score(s) below the budget.',
          '! Finished Lighthouse audit.',
        ],
        'fails' => TRUE,
      ],

      'fail when the sitemap cannot be fetched' => [
        'args' => [],
        'env_vars' => ['VORTEX_LIGHTHOUSE_SITEMAP' => '/sitemap.xml'],
        'files' => [],
        'commands' => [],
        'fetches' => [
          self::fetch('http://webserver:8080/sitemap.xml', NULL),
        ],
        'expected' => [
          '* [FAIL] Unable to fetch the sitemap http://webserver:8080/sitemap.xml.',
          '! Auditing',
        ],
        'fails' => TRUE,
      ],

      'fail when the sitemap is empty' => [
        'args' => [],
        'env_vars' => ['VORTEX_LIGHTHOUSE_SITEMAP' => '/sitemap.xml'],
        'files' => [],
        'commands' => [],
        'fetches' => [
          self::fetch('http://webserver:8080/sitemap.xml', ''),
        ],
        'expected' => [
          '* [FAIL] Unable to fetch the sitemap http://webserver:8080/sitemap.xml.',
        ],
        'fails' => TRUE,
      ],

      'fail when a child sitemap cannot be fetched' => [
        'args' => [],
        'env_vars' => ['VORTEX_LIGHTHOUSE_SITEMAP' => '/sitemap.xml'],
        'files' => [],
        'commands' => [],
        'fetches' => [
          self::fetch('http://webserver:8080/sitemap.xml', '<sitemapindex><sitemap><loc>https://www.example.com/sitemaps/pages</loc></sitemap></sitemapindex>'),
          self::fetch('http://webserver:8080/sitemaps/pages', FALSE),
        ],
        'expected' => [
          '* [FAIL] Unable to fetch the sitemap http://webserver:8080/sitemaps/pages.',
        ],
        'fails' => TRUE,
      ],

      'fail when there are no pages to audit' => [
        'args' => [],
        'env_vars' => ['VORTEX_LIGHTHOUSE_URLS' => ','],
        'files' => [],
        'commands' => [],
        'fetches' => [],
        'expected' => [
          '* [FAIL] No pages to audit. Set VORTEX_LIGHTHOUSE_URLS or VORTEX_LIGHTHOUSE_SITEMAP.',
          '! Auditing',
        ],
        'fails' => TRUE,
      ],

      'fail when the report directory cannot be created' => [
        'args' => [],
        'env_vars' => [],
        'files' => [],
        'commands' => [
          ['cmd' => self::PREPARE_MKDIR, 'result_code' => 1],
        ],
        'fetches' => [],
        'expected' => [
          '* [FAIL] Unable to create the report directory .logs/lighthouse.',
          '! Auditing',
        ],
        'fails' => TRUE,
      ],

      'fail when the previous reports cannot be removed' => [
        'args' => [],
        'env_vars' => [],
        'files' => [],
        'commands' => [
          ['cmd' => self::PREPARE_MKDIR],
          ['cmd' => self::PREPARE_RM, 'result_code' => 1],
        ],
        'fetches' => [],
        'expected' => [
          '* [FAIL] Unable to remove the previous reports from .logs/lighthouse.',
          '! Auditing',
        ],
        'fails' => TRUE,
      ],

      'fail when the summary cannot be written' => [
        'args' => [],
        'env_vars' => [],
        'files' => [],
        'commands' => [
          ['cmd' => self::PREPARE_MKDIR],
          ['cmd' => self::PREPARE_RM],
          self::summary([]) + ['result_code' => 1],
        ],
        'fetches' => [],
        'expected' => [
          '* [FAIL] Unable to write the summary .logs/lighthouse/summary.md.',
          '! Auditing',
        ],
        'fails' => TRUE,
      ],

      'fail when the summary cannot be updated after a page' => [
        'args' => [],
        'env_vars' => [],
        'files' => [],
        'commands' => [
          ['cmd' => self::PREPARE_MKDIR],
          ['cmd' => self::PREPARE_RM],
          self::summary([]),
          ['cmd' => self::AUDIT_FRONT],
          self::summary([self::ROW_FRONT]) + ['result_code' => 1],
        ],
        'fetches' => [
          ['cmd' => self::READ_FRONT, 'value' => self::GOOD],
        ],
        'expected' => [
          '* [FAIL] Unable to write the summary .logs/lighthouse/summary.md.',
          '! Audited http://webserver:8080/.',
        ],
        'fails' => TRUE,
      ],

      // The summary keeps its header, so a failed audit leaves no rows of the
      // previous run.
      'fail when Lighthouse cannot audit a page' => [
        'args' => [],
        'env_vars' => [],
        'files' => [],
        'commands' => [
          ['cmd' => self::PREPARE_MKDIR],
          ['cmd' => self::PREPARE_RM],
          self::summary([]),
          ['cmd' => self::AUDIT_FRONT, 'output' => 'Runtime error encountered: ERRORED_DOCUMENT_REQUEST', 'result_code' => 1],
        ],
        'fetches' => [],
        'expected' => [
          '* [TASK] Auditing http://webserver:8080/.',
          '* [FAIL] Lighthouse could not audit http://webserver:8080/.',
          '! Finished Lighthouse audit.',
        ],
        'fails' => TRUE,
      ],

      'fail when Lighthouse writes no report' => [
        'args' => [],
        'env_vars' => [],
        'files' => [],
        'commands' => [
          ['cmd' => self::PREPARE_MKDIR],
          ['cmd' => self::PREPARE_RM],
          self::summary([]),
          ['cmd' => self::AUDIT_FRONT],
        ],
        'fetches' => [
          ['cmd' => self::READ_FRONT, 'value' => NULL],
        ],
        'expected' => [
          '* [FAIL] Lighthouse did not write the report .logs/lighthouse/01-front.report.json.',
        ],
        'fails' => TRUE,
      ],

      'fail when Lighthouse writes an empty report' => [
        'args' => [],
        'env_vars' => [],
        'files' => [],
        'commands' => [
          ['cmd' => self::PREPARE_MKDIR],
          ['cmd' => self::PREPARE_RM],
          self::summary([]),
          ['cmd' => self::AUDIT_FRONT],
        ],
        'fetches' => [
          ['cmd' => self::READ_FRONT, 'value' => ''],
        ],
        'expected' => [
          '* [FAIL] Lighthouse did not write the report .logs/lighthouse/01-front.report.json.',
        ],
        'fails' => TRUE,
      ],

      'fail when Lighthouse writes an invalid report' => [
        'args' => [],
        'env_vars' => [],
        'files' => [],
        'commands' => [
          ['cmd' => self::PREPARE_MKDIR],
          ['cmd' => self::PREPARE_RM],
          self::summary([]),
          ['cmd' => self::AUDIT_FRONT],
        ],
        'fetches' => [
          ['cmd' => self::READ_FRONT, 'value' => '<html>Not JSON</html>'],
        ],
        'expected' => [
          '* [FAIL] Lighthouse did not write the report .logs/lighthouse/01-front.report.json.',
        ],
        'fails' => TRUE,
      ],

      'reject an unsupported form factor' => [
        'args' => [],
        'env_vars' => ['VORTEX_LIGHTHOUSE_FORM_FACTOR' => 'tablet'],
        'files' => [],
        'commands' => [],
        'fetches' => [],
        'expected' => ["* [FAIL] Unsupported form factor 'tablet'. Use 'mobile' or 'desktop'."],
        'fails' => TRUE,
      ],

      'reject a budget above 100' => [
        'args' => [],
        'env_vars' => ['VORTEX_LIGHTHOUSE_BUDGET_SEO' => '101'],
        'files' => [],
        'commands' => [],
        'fetches' => [],
        'expected' => ["* [FAIL] SEO budget '101' must be a number from 0 to 100."],
        'fails' => TRUE,
      ],

      'reject a budget that is not a number' => [
        'args' => [],
        'env_vars' => ['VORTEX_LIGHTHOUSE_BUDGET_BEST_PRACTICES' => 'high'],
        'files' => [],
        'commands' => [],
        'fetches' => [],
        'expected' => ["* [FAIL] Best practices budget 'high' must be a number from 0 to 100."],
        'fails' => TRUE,
      ],

      'reject a negative budget' => [
        'args' => [],
        'env_vars' => ['VORTEX_LIGHTHOUSE_BUDGET_PERFORMANCE' => '-1'],
        'files' => [],
        'commands' => [],
        'fetches' => [],
        'expected' => ["* [FAIL] Performance budget '-1' must be a number from 0 to 100."],
        'fails' => TRUE,
      ],

      'reject a sitemap limit that is not a number' => [
        'args' => [],
        'env_vars' => ['VORTEX_LIGHTHOUSE_SITEMAP_LIMIT' => 'all'],
        'files' => [],
        'commands' => [],
        'fetches' => [],
        'expected' => ["* [FAIL] Sitemap limit 'all' must be a number."],
        'fails' => TRUE,
      ],
    ];
  }

  /**
   * Assert the script output and that the host report directory is untouched.
   *
   * @param string $output
   *   The script output.
   * @param array<int, string> $expected
   *   Output strings for assertStringContainsOrNot().
   * @param array<string, string> $env_vars
   *   The environment variables of the run.
   * @param array<string, mixed> $files
   *   The files created before the run.
   */
  protected function assertLighthouseResult(string $output, array $expected, array $env_vars, array $files): void {
    $this->assertStringContainsOrNot($output, $expected);

    $report_dir = self::$tmp . '/' . ($env_vars['VORTEX_LIGHTHOUSE_REPORT_DIR'] ?? self::REPORT_DIR);

    if ($files === []) {
      $this->assertDirectoryDoesNotExist($report_dir, 'The host report directory is not created.');

      return;
    }

    $this->assertStringEqualsFile($report_dir . '/summary.md', '| http://stale.example.com/ | 1 | 1 | 1 | 1 |', 'A summary on the host is not written to.');
  }

  /**
   * Mock shell_exec() calls, checking each command.
   *
   * @param array<int, array{cmd: string, value: string|null|false}> $responses
   *   The expected commands with their return values, in call order.
   */
  protected function mockShellExecCommands(array $responses): void {
    $this->addMockResponses('shell_exec', $responses);

    $this->registerMock('shell_exec', 'DrevOps\\VortexTooling', function (string $command): string|null|false {
      $response = $this->getNextMockResponse('shell_exec');
      $expected = is_string($response['cmd'] ?? NULL) ? $response['cmd'] : '';
      $value = $response['value'] ?? NULL;

      if ($expected !== $command) {
        throw new \RuntimeException(sprintf('shell_exec() called with unexpected command. Expected "%s", got "%s".', $expected, $command));
      }

      return is_string($value) || $value === FALSE ? $value : NULL;
    });
  }

  /**
   * Build an expected Lighthouse audit for the default report directory.
   *
   * @param string $url
   *   The page URL.
   * @param string $name
   *   The report name.
   *
   * @return array{cmd: string}
   *   The passthru() response.
   */
  protected static function audit(string $url, string $name): array {
    $args = [
      $url,
      '--quiet',
      '--chrome-flags=' . self::CHROME_FLAGS,
      '--only-categories=performance,accessibility,best-practices,seo',
      '--output=json',
      '--output=html',
      '--output-path=' . self::REPORT_DIR . '/' . $name,
    ];

    return ['cmd' => 'docker compose run --rm -T lighthouse lighthouse ' . implode(' ', array_map(escapeshellarg(...), $args))];
  }

  /**
   * Build an expected summary write through the 'cli' container.
   *
   * @param array<int, string> $rows
   *   The table rows written so far.
   * @param string $form_factor
   *   The form factor in the heading.
   * @param string $dir
   *   The report directory.
   *
   * @return array{cmd: string}
   *   The passthru() response.
   */
  protected static function summary(array $rows, string $form_factor = 'mobile', string $dir = self::REPORT_DIR): array {
    $content = sprintf("## Lighthouse audit (%s)\n\n| Page | Performance | Accessibility | Best practices | SEO |\n|---|---|---|---|---|\n", $form_factor);

    foreach ($rows as $row) {
      $content .= $row . "\n";
    }

    return ['cmd' => "printf '%s' " . escapeshellarg($content) . " | docker compose exec -T cli sh -c 'cat > \"\$1\"' sh " . escapeshellarg($dir . '/summary.md')];
  }

  /**
   * Build an expected report read for the default report directory.
   *
   * @param string $name
   *   The report name.
   * @param string|null|false $value
   *   The report content.
   *
   * @return array{cmd: string, value: string|null|false}
   *   The shell_exec() response.
   */
  protected static function read(string $name, string|null|false $value): array {
    return ['cmd' => 'docker compose exec -T cli cat ' . escapeshellarg(self::REPORT_DIR . '/' . $name . '.report.json'), 'value' => $value];
  }

  /**
   * Build an expected sitemap fetch.
   *
   * @param string $url
   *   The sitemap URL.
   * @param string|null|false $value
   *   The sitemap content.
   *
   * @return array{cmd: string, value: string|null|false}
   *   The shell_exec() response.
   */
  protected static function fetch(string $url, string|null|false $value): array {
    return ['cmd' => 'docker compose exec -T cli curl -fsSL ' . escapeshellarg($url), 'value' => $value];
  }

}
