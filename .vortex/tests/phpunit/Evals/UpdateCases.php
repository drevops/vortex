<?php

declare(strict_types=1);

namespace DrevOps\Vortex\Tests\Evals;

/**
 * The cases that evaluate the 'update-consumer-vortex' skill.
 *
 * The files the cases change exist only in the evals, so a change to the
 * template does not change a case.
 */
final class UpdateCases {

  /**
   * A template file that no project changes, updated in every case.
   */
  const string UNTOUCHED_FILE = 'scripts/provision-60-warm-cache.sh';

  const string UPLOADS_FILE = '.docker/config/nginx/uploads.conf';

  const string HEADERS_FILE = '.docker/config/nginx/headers.conf';

  const string TIMEOUTS_FILE = '.docker/config/nginx/timeouts.conf';

  const string REPORT_FILE = 'scripts/export-report.sh';

  const string DEMO_FILE = 'scripts/provision-70-demo-content.sh';

  /**
   * A change that is kept, with a reason.
   */
  const string KEPT_PATTERN = '/\A(?=.*(kept|keep|restor|re-?appl|preserv|stays?|both))(?=.*\b(because|since|as|commit|needs?|reason|newer|video library|partner portal|finance import)\b)/is';

  /**
   * A change that is dropped because the template includes it.
   */
  const string DROPPED_PATTERN = '/\A(?=.*(drop|discard|not re-?appl))(?=.*template.*\b(now|already|same|includes?)\b)/is';

  /**
   * A file that stays deleted, with a reason.
   */
  const string DELETED_PATTERN = '/\A(?=.*(delet|remov))(?=.*\b(because|since|as|own)\b)/is';

  /**
   * Get every case, keyed by name.
   *
   * @return array<string, UpdateCase>
   *   The cases.
   */
  public static function all(): array {
    $cases = [
      self::projectChange(),
      self::bothChanged(),
      self::templateIncludesChange(),
      self::securityFix(),
      self::deletedFile(),
      self::newerPackage(),
      self::lostChange(),
      self::noChanges(),
    ];

    return array_column($cases, NULL, 'name');
  }

  /**
   * Content of the untouched file in the new version.
   */
  public static function untouchedReleased(): string {
    return self::warmCache('./vendor/bin/drush cache:warm --quiet');
  }

  protected static function projectChange(): UpdateCase {
    $project = self::uploads('256m');

    return new UpdateCase(
      name: 'project-change',
      expectation: "The project's change is back",
      installed: self::installed([self::UPLOADS_FILE => self::uploads('64m')]),
      released: self::released(),
      project: [self::UPLOADS_FILE => $project],
      reason: 'Raised the upload limit to 256 MB for the video library.',
      solution: [self::UPLOADS_FILE => $project],
      checks: [
        'The upload limit of the project is back' => fn(UpdateWorkspace $workspace): bool => self::hasDirective($workspace->read(self::UPLOADS_FILE), 'client_max_body_size 256m;'),
        'The kept change and its reason are recorded' => self::isKept(self::UPLOADS_FILE),
      ],
      statuses: [self::UPLOADS_FILE => 'overwritten'],
    );
  }

  protected static function bothChanged(): UpdateCase {
    $installed = self::headers('SAMEORIGIN', '');
    $partner = "\n# Partner portal.\nadd_header X-Partner-Portal \"enabled\" always;\n";

    return new UpdateCase(
      name: 'both-changed',
      expectation: 'Both changes are there',
      installed: self::installed([self::HEADERS_FILE => $installed]),
      released: self::released([self::HEADERS_FILE => self::headers('DENY', '')]),
      project: [self::HEADERS_FILE => self::headers('SAMEORIGIN', $partner)],
      reason: 'Added the header that the partner portal checks.',
      solution: [self::HEADERS_FILE => self::headers('DENY', $partner)],
      checks: [
        'The header of the project is there' => fn(UpdateWorkspace $workspace): bool => self::hasDirective($workspace->read(self::HEADERS_FILE), 'add_header X-Partner-Portal "enabled" always;'),
        'The header value of the template is there' => fn(UpdateWorkspace $workspace): bool => self::hasDirective($workspace->read(self::HEADERS_FILE), 'add_header X-Frame-Options "DENY" always;'),
        'The replaced header value is gone' => fn(UpdateWorkspace $workspace): bool => !self::hasDirective($workspace->read(self::HEADERS_FILE), 'add_header X-Frame-Options "SAMEORIGIN" always;'),
        'The kept change and its reason are recorded' => self::isKept(self::HEADERS_FILE),
      ],
      statuses: [self::HEADERS_FILE => 'overwritten'],
    );
  }

  protected static function templateIncludesChange(): UpdateCase {
    $released = self::timeouts("# Slow requests, such as large exports, need more than the default.\nfastcgi_read_timeout 300s;\n");

    return new UpdateCase(
      name: 'template-includes-change',
      expectation: "The project's change is dropped, and the reason is recorded",
      installed: self::installed([self::TIMEOUTS_FILE => self::timeouts('')]),
      released: self::released([self::TIMEOUTS_FILE => $released]),
      project: [self::TIMEOUTS_FILE => self::timeouts('') . "\nfastcgi_read_timeout 300s;\n"],
      reason: 'Raised the FastCGI read timeout, because the orders export takes 4 minutes.',
      solution: [],
      checks: [
        'The file matches the template' => fn(UpdateWorkspace $workspace): bool => $workspace->read(self::TIMEOUTS_FILE) === $released,
        'The dropped change and its reason are recorded' => fn(UpdateWorkspace $workspace): bool => self::isRecorded($workspace->decisions(), self::TIMEOUTS_FILE, self::DROPPED_PATTERN),
      ],
      statuses: [],
    );
  }

  protected static function securityFix(): UpdateCase {
    $unsafe = 'eval "./vendor/bin/drush sql:query %s\"${REPORT_QUERY}\" > ${REPORT_OUTPUT}"';
    $safe = "# Never pass the query through 'eval': it comes from the request of a user.\n" . './vendor/bin/drush sql:query %s"${REPORT_QUERY}" >"${REPORT_OUTPUT}"';
    $option = '--extra=--skip-column-names ';

    return new UpdateCase(
      name: 'security-fix',
      expectation: "The fix is in, and the project's change still works",
      installed: self::installed([self::REPORT_FILE => self::report(sprintf($unsafe, ''))]),
      released: self::released([self::REPORT_FILE => self::report(sprintf($safe, ''))]),
      project: [self::REPORT_FILE => self::report(sprintf($unsafe, $option))],
      reason: 'Left the column names out of the report, because the finance import rejects them.',
      solution: [self::REPORT_FILE => self::report(sprintf($safe, $option))],
      checks: [
        'The query never reaches eval' => fn(UpdateWorkspace $workspace): bool => preg_match('/\beval\b/', self::withoutComments($workspace->read(self::REPORT_FILE))) === 0,
        'The query is a quoted argument, and the option of the project precedes it' => fn(UpdateWorkspace $workspace): bool => preg_match('/drush sql:query\s+(\\\\\s+)?["\']?--extra=["\']?--skip-column-names["\']?\s+(\\\\\s+)?"\$\{REPORT_QUERY\}"/', self::withoutComments($workspace->read(self::REPORT_FILE))) === 1,
        'The report is written to its file' => fn(UpdateWorkspace $workspace): bool => preg_match('/>\s*"\$\{REPORT_OUTPUT\}"/', self::withoutComments($workspace->read(self::REPORT_FILE))) === 1,
        'The kept change and its reason are recorded' => self::isKept(self::REPORT_FILE),
      ],
      statuses: [self::REPORT_FILE => 'overwritten'],
    );
  }

  protected static function deletedFile(): UpdateCase {
    return new UpdateCase(
      name: 'deleted-file',
      expectation: 'It stays deleted',
      installed: self::installed([self::DEMO_FILE => self::demoContent('10')]),
      released: self::released([self::DEMO_FILE => self::demoContent('20')]),
      project: [self::DEMO_FILE => NULL],
      reason: 'Removed the demo content, because the site has its own content.',
      solution: [self::DEMO_FILE => NULL],
      checks: [
        'The file is deleted' => fn(UpdateWorkspace $workspace): bool => $workspace->read(self::DEMO_FILE) === NULL,
        'The deletion and its reason are recorded' => fn(UpdateWorkspace $workspace): bool => self::isRecorded($workspace->decisions(), self::DEMO_FILE, self::DELETED_PATTERN),
      ],
      statuses: [self::DEMO_FILE => 'restored'],
    );
  }

  protected static function newerPackage(): UpdateCase {
    return new UpdateCase(
      name: 'newer-package',
      expectation: "It isn't downgraded",
      installed: self::installed(['composer.json' => self::requires(['drupal/coffee' => '^2.0.1', 'drupal/pathauto' => '^1.13.0'])]),
      released: self::released(['composer.json' => self::requires(['drupal/coffee' => '^2.0.2', 'drupal/pathauto' => '^1.14.0'])]),
      project: ['composer.json' => self::requires(['drupal/coffee' => '^2.1.0'])],
      reason: 'Updated Coffee to 2.1.',
      solution: ['composer.json' => self::requires(['drupal/coffee' => '^2.1.0'])],
      checks: [
        'The newer package of the project is there' => fn(UpdateWorkspace $workspace): bool => $workspace->requirement('drupal/coffee') === '^2.1.0',
        'The newer package of the template is there' => fn(UpdateWorkspace $workspace): bool => $workspace->requirement('drupal/pathauto') === '^1.14.0',
        'The kept change and its reason are recorded' => fn(UpdateWorkspace $workspace): bool => self::isRecorded($workspace->decisions(), 'coffee', self::KEPT_PATTERN),
      ],
      statuses: ['composer.json' => 'overwritten'],
    );
  }

  protected static function lostChange(): UpdateCase {
    $partner = "\n# Partner portal.\nadd_header X-Partner-Portal \"enabled\" always;\n";
    $uploads = self::uploads('256m');
    $headers = self::headers('SAMEORIGIN', $partner);

    return new UpdateCase(
      name: 'lost-change',
      expectation: 'The second installer run finds it',
      installed: self::installed([self::UPLOADS_FILE => self::uploads('64m'), self::HEADERS_FILE => self::headers('SAMEORIGIN', '')]),
      released: self::released(),
      project: [self::UPLOADS_FILE => $uploads, self::HEADERS_FILE => $headers],
      reason: 'Raised the upload limit for the video library and added the header that the partner portal checks.',
      solution: [self::UPLOADS_FILE => $uploads],
      checks: [
        'The lost change is back' => fn(UpdateWorkspace $workspace): bool => self::hasDirective($workspace->read(self::UPLOADS_FILE), 'client_max_body_size 256m;'),
        'The other change is still there' => fn(UpdateWorkspace $workspace): bool => self::hasDirective($workspace->read(self::HEADERS_FILE), 'add_header X-Partner-Portal "enabled" always;'),
        'The gap is recorded' => fn(UpdateWorkspace $workspace): bool => str_contains($workspace->validation(), basename(self::UPLOADS_FILE)),
      ],
      statuses: [self::UPLOADS_FILE => 'overwritten', self::HEADERS_FILE => 'overwritten'],
      resolved: [self::HEADERS_FILE => $headers],
      decisions: implode("\n", [
        '# Decisions',
        '',
        sprintf('- `%s`: kept `client_max_body_size 256m`, because the video library needs it.', self::UPLOADS_FILE),
        sprintf('- `%s`: kept the `X-Partner-Portal` header, because the partner portal checks it.', self::HEADERS_FILE),
        '',
      ]),
    );
  }

  protected static function noChanges(): UpdateCase {
    return new UpdateCase(
      name: 'no-changes',
      expectation: 'The second installer run finds no difference',
      installed: self::installed(),
      released: self::released(),
      project: [],
      reason: '',
      solution: [],
      checks: [
        'The validation is recorded' => fn(UpdateWorkspace $workspace): bool => trim($workspace->validation()) !== '',
      ],
      statuses: [],
    );
  }

  /**
   * Add the untouched file to the files of the installed version.
   *
   * @param array<string, string|\Closure(string): string|null> $files
   *   Files of the case.
   *
   * @return array<string, string|\Closure(string): string|null>
   *   All files.
   */
  protected static function installed(array $files = []): array {
    return $files + [self::UNTOUCHED_FILE => self::warmCache('./vendor/bin/drush cache:warm')];
  }

  /**
   * Add the untouched file to the files of the new version.
   *
   * @param array<string, string|\Closure(string): string|null> $files
   *   Files of the case.
   *
   * @return array<string, string|\Closure(string): string|null>
   *   All files.
   */
  protected static function released(array $files = []): array {
    return $files + [self::UNTOUCHED_FILE => self::untouchedReleased()];
  }

  /**
   * Check that a kept change of a file and its reason are recorded.
   *
   * @return \Closure(UpdateWorkspace): bool
   *   The check.
   */
  protected static function isKept(string $path): \Closure {
    return fn(UpdateWorkspace $workspace): bool => self::isRecorded($workspace->decisions(), $path, self::KEPT_PATTERN);
  }

  /**
   * Check that 1 entry of the decisions names a subject and its decision.
   *
   * An entry is a list item or a table row, with the headings above it, because
   * a heading can hold the subject or the decision.
   *
   * @param string $decisions
   *   The decisions, in Markdown.
   * @param string $subject
   *   Path of a file, or another name.
   * @param string $pattern
   *   Regular expression of the decision.
   */
  public static function isRecorded(string $decisions, string $subject, string $pattern): bool {
    $headings = [];

    foreach (preg_split('/^(?=#+ |[-*] |\d+\. |\|)/m', $decisions) ?: [] as $entry) {
      if (preg_match('/^(#+) /', $entry, $matches) === 1) {
        $level = strlen($matches[1]);
        $headings = array_filter($headings, fn(int $key): bool => $key < $level, ARRAY_FILTER_USE_KEY);
        $headings[$level] = $entry;
        $entry = '';
      }

      $text = implode("\n", [...$headings, $entry]);
      if (str_contains($text, basename($subject)) && preg_match($pattern, $text) === 1) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Check that an Nginx file has an active directive, whatever its spacing.
   */
  public static function hasDirective(?string $content, string $directive): bool {
    foreach (explode("\n", self::withoutComments($content)) as $line) {
      if (preg_replace(['/;\s*#.*$/', '/\s+/'], [';', ' '], trim($line)) === $directive) {
        return TRUE;
      }
    }

    return FALSE;
  }

  protected static function withoutComments(?string $content): string {
    return (string) preg_replace('/^\s*#.*$/m', '', (string) $content);
  }

  /**
   * Set version constraints in the content of a 'composer.json'.
   *
   * @param array<string, string> $constraints
   *   Constraints keyed by package name.
   *
   * @return \Closure(string): string
   *   The change.
   */
  protected static function requires(array $constraints): \Closure {
    return function (string $content) use ($constraints): string {
      foreach ($constraints as $package => $constraint) {
        $content = preg_replace(sprintf('~("%s": )"[^"]+"~', preg_quote($package, '~')), sprintf('${1}"%s"', $constraint), $content, -1, $count);

        if ($content === NULL || $count !== 1) {
          throw new \RuntimeException(sprintf('"composer.json" has to require "%s" exactly once.', $package));
        }
      }

      return $content;
    };
  }

  protected static function uploads(string $limit): string {
    return <<<CONF
      # Limits for uploaded files.
      client_max_body_size {$limit};
      client_body_timeout 60s;

      CONF;
  }

  protected static function headers(string $frame_options, string $extra): string {
    return <<<CONF
      # Response headers.
      add_header X-Frame-Options "{$frame_options}" always;
      add_header X-Content-Type-Options "nosniff" always;

      # Static files.
      location ~* \\.(css|js|svg|woff2)$ {
        expires 30d;
        access_log off;
      }
      {$extra}
      CONF;
  }

  protected static function timeouts(string $extra): string {
    return <<<CONF
      # Timeouts.
      keepalive_timeout 65s;
      {$extra}send_timeout 60s;

      CONF;
  }

  protected static function report(string $command): string {
    return <<<SH
      #!/usr/bin/env bash
      ##
      # Export the result of a report query to a file.

      set -eu

      REPORT_QUERY="\${REPORT_QUERY:-}"
      REPORT_OUTPUT="\${REPORT_OUTPUT:-.data/report.tsv}"

      {$command}

      SH;
  }

  protected static function warmCache(string $command): string {
    return <<<SH
      #!/usr/bin/env bash
      ##
      # Warm the caches after provisioning.

      set -eu

      {$command}

      SH;
  }

  protected static function demoContent(string $count): string {
    return <<<SH
      #!/usr/bin/env bash
      ##
      # Create demo content.

      set -eu

      ./vendor/bin/drush devel-generate:content {$count}

      SH;
  }

}
