<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * Converts a dependency audit report to SARIF.
 *
 * SARIF is the format that code scanning tools read. Neither 'composer audit'
 * nor 'npm audit' can write it.
 */
class AuditSarif {

  /**
   * Map each package to the line it is declared on in the lock file.
   *
   * A finding then points at the package entry rather than at the top of the
   * file. Composer names a package in a "name" member, npm keys it by its
   * install path. The first declaration of a package wins.
   *
   * @param string $lock_file
   *   Path to the lock file.
   * @param string $format
   *   Report format.
   *
   * @return array<string, int>
   *   Line numbers keyed by package name.
   */
  public static function findLockLines(string $lock_file, string $format): array {
    if (!is_file($lock_file)) {
      return [];
    }

    $pattern = $format === 'npm' ? '/^\s*"node_modules\/([^"]+)": \{$/' : '/^\s*"name": "([^"\/]+\/[^"]+)",$/';

    $lines = [];
    foreach (explode("\n", (string) file_get_contents($lock_file)) as $index => $line) {
      if (preg_match($pattern, $line, $matches) === 1 && !isset($lines[$matches[1]])) {
        $lines[$matches[1]] = $index + 1;
      }
    }

    // A nested npm package has the path of its parent before its name. The
    // entry at the top level comes first.
    foreach ($lines as $path => $line) {
      $parts = explode('/node_modules/', strval($path));
      $lines += [end($parts) => $line];
    }

    return $lines;
  }

  /**
   * Read the advisory ids and package names that an audit-ci allowlist accepts.
   *
   * Entries apply the way audit-ci applies them: the first entry for an id
   * wins, 'active' must be set, and an 'expiry' must parse and lie in the
   * future.
   * Comments and trailing commas are stripped outside strings, so JSONC parses.
   *
   * Path entries are skipped: they accept an advisory on some dependency paths
   * only, and a finding covers the whole package.
   *
   * @param string $content
   *   Content of the allowlist file.
   *
   * @return array{advisories: array<int, string>, packages: array<int, string>}|null
   *   Allowlisted advisory ids and package names, or NULL when the content
   *   cannot be parsed.
   */
  public static function parseAllowlist(string $content): ?array {
    $string = '"(?:\\\\.|[^"\\\\])*"';
    $keep_string = static fn(array $matches): string => $matches[1] ?? '';

    $content = (string) preg_replace_callback('~(' . $string . ')|//[^\n]*|/\*(?:[^*]|\*+[^*/])*\*+/~', $keep_string, $content);
    $content = (string) preg_replace_callback('~(' . $string . ')|,(?=\s*[}\]])~', $keep_string, $content);

    $config = json_decode($content);
    if (json_last_error() !== JSON_ERROR_NONE || ($config !== NULL && !$config instanceof \stdClass)) {
      return NULL;
    }

    $entries = [];
    $list = $config->allowlist ?? NULL;

    foreach (is_array($list) ? $list : [] as $entry) {
      if (is_string($entry)) {
        $key = $entry;
        $value = (object) ['active' => TRUE];
      }
      elseif ($entry instanceof \stdClass && get_object_vars($entry) !== []) {
        $key = (string) array_key_first(get_object_vars($entry));
        $value = get_object_vars($entry)[$key];
      }
      else {
        continue;
      }

      if (!array_key_exists($key, $entries)) {
        $entries[$key] = $value;
      }
    }

    $allowlist = ['advisories' => [], 'packages' => []];

    foreach ($entries as $key => $value) {
      // PHP turns a numeric key into an integer.
      $key = strval($key);

      if (preg_match('/[>|]/', $key) === 1 || !self::isAllowlistEntryActive($value)) {
        continue;
      }

      $allowlist[str_starts_with($key, 'GHSA') ? 'advisories' : 'packages'][] = $key;
    }

    return $allowlist;
  }

  /**
   * Check whether an audit-ci allowlist entry applies now.
   *
   * @param mixed $entry
   *   Allowlist entry value.
   *
   * @return bool
   *   TRUE when the entry is active and has not expired.
   */
  protected static function isAllowlistEntryActive(mixed $entry): bool {
    $truthy = static fn(mixed $value): bool => !in_array($value, [NULL, FALSE, 0, 0.0, ''], TRUE);

    if (!$entry instanceof \stdClass || !$truthy($entry->active ?? NULL)) {
      return FALSE;
    }

    $expiry = $entry->expiry ?? NULL;
    if (!$truthy($expiry)) {
      return TRUE;
    }

    $time = NULL;

    if (is_int($expiry) || is_float($expiry)) {
      $time = $expiry / 1000;
    }
    elseif (is_string($expiry)) {
      foreach (['!Y-m-d', '!Y-m-d\TH:i:s\Z', '!Y-m-d\TH:i:s.u\Z'] as $format) {
        $date = \DateTimeImmutable::createFromFormat($format, $expiry, new \DateTimeZone('UTC'));
        $time = $date instanceof \DateTimeImmutable ? $date->getTimestamp() : $time;
      }
    }

    return $time !== NULL && $time > 0 && time() < $time;
  }

  /**
   * Read a string member of a report entry.
   *
   * @param object $entry
   *   Report entry.
   * @param string $key
   *   Member name.
   * @param string $default
   *   Value used when the member is missing or is not a string.
   *
   * @return string
   *   The member value or the default.
   */
  protected static function getText(object $entry, string $key, string $default): string {
    $value = $entry->{$key} ?? NULL;

    return is_string($value) ? $value : $default;
  }

  /**
   * Map an advisory severity to a SARIF level.
   *
   * @param string $severity
   *   Lowercase advisory severity.
   *
   * @return string
   *   The SARIF level.
   */
  protected static function getSeverityLevel(string $severity): string {
    return match ($severity) {
      'critical', 'high' => 'error',
      'info' => 'note',
      default => 'warning',
    };
  }

  /**
   * Map an advisory severity to a code scanning security severity score.
   *
   * @param string $severity
   *   Lowercase advisory severity.
   *
   * @return string|null
   *   The score, or NULL for an unknown severity.
   */
  protected static function getSeverityScore(string $severity): ?string {
    return match ($severity) {
      'critical' => '9.5',
      'high' => '8.0',
      'medium', 'moderate' => '5.5',
      'low' => '3.0',
      default => NULL,
    };
  }

  /**
   * Read the advisories from a 'composer audit' report.
   *
   * Composer groups advisories by package and names the advisory itself; the
   * reference falls back through CVE to the Packagist advisory id. Advisories
   * accepted through 'config.policy' arrive under 'ignored-advisories' and are
   * not read.
   *
   * @param \stdClass $report
   *   Decoded report.
   *
   * @return array<int, array<string, string|null>>
   *   Findings.
   */
  protected static function findComposerAdvisories(\stdClass $report): array {
    $findings = [];

    $advisories = $report->advisories ?? NULL;
    if (!$advisories instanceof \stdClass) {
      return $findings;
    }

    foreach (get_object_vars($advisories) as $entries) {
      // Composer writes a list whose keys have a gap as an object.
      if ($entries instanceof \stdClass) {
        $entries = get_object_vars($entries);
      }

      if (!is_array($entries)) {
        continue;
      }

      foreach ($entries as $entry) {
        if (!$entry instanceof \stdClass) {
          continue;
        }

        $id = self::getText($entry, 'advisoryId', 'composer-audit/advisory');
        $cve = self::getText($entry, 'cve', '');
        $link = self::getText($entry, 'link', '');
        $severity = strtolower(self::getText($entry, 'severity', ''));

        if ($link === '') {
          if (str_starts_with($id, 'PKSA-')) {
            $link = 'https://packagist.org/security-advisories/' . $id;
          }
          elseif ($cve !== '') {
            $link = 'https://www.cve.org/CVERecord?id=' . $cve;
          }
        }

        $findings[] = [
          'id' => $id,
          'package' => self::getText($entry, 'packageName', 'unknown package'),
          'title' => self::getText($entry, 'title', 'Known security advisory'),
          'versions' => self::getText($entry, 'affectedVersions', '*'),
          'reference' => $cve !== '' ? $cve : $id,
          'link' => $link,
          'level' => self::getSeverityLevel($severity),
          'score' => self::getSeverityScore($severity),
        ];
      }
    }

    return $findings;
  }

  /**
   * Read the advisories from an 'npm audit' report.
   *
   * The report nests advisories under each package in "via", where an entry is
   * either an advisory object or the name of the package that pulls it in. Each
   * advisory object becomes its own finding.
   *
   * An allowlisted advisory is left out, so code scanning raises no alert for
   * it. audit-ci matches an advisory entry against the GitHub advisory id and a
   * package entry against the name of the vulnerable package.
   *
   * @param \stdClass $report
   *   Decoded report.
   * @param array{advisories: array<int, string>, packages: array<int, string>} $allowlist
   *   Allowlisted advisory ids and package names.
   *
   * @return array<int, array<string, string|null>>
   *   Findings.
   */
  protected static function findNpmAdvisories(\stdClass $report, array $allowlist): array {
    $findings = [];

    $vulnerabilities = $report->vulnerabilities ?? NULL;
    if (!$vulnerabilities instanceof \stdClass) {
      return $findings;
    }

    foreach (get_object_vars($vulnerabilities) as $package => $vulnerability) {
      $via = $vulnerability instanceof \stdClass ? ($vulnerability->via ?? NULL) : NULL;
      if (!is_array($via)) {
        continue;
      }

      foreach ($via as $entry) {
        if (!$entry instanceof \stdClass) {
          continue;
        }

        $link = self::getText($entry, 'url', '');
        $severity = strtolower(self::getText($entry, 'severity', ''));
        $cvss = $entry->cvss ?? NULL;
        $cvss = $cvss instanceof \stdClass ? ($cvss->score ?? NULL) : NULL;
        $parts = explode('/', $link);
        $id = $link === '' ? 'npm-audit/advisory' : end($parts);

        if (in_array($id, $allowlist['advisories'], TRUE) || in_array((string) $package, $allowlist['packages'], TRUE)) {
          continue;
        }

        $findings[] = [
          'id' => $id,
          'package' => (string) $package,
          'title' => self::getText($entry, 'title', 'Known security advisory'),
          'versions' => self::getText($entry, 'range', '*'),
          'reference' => $id,
          'link' => $link,
          'level' => self::getSeverityLevel($severity),
          'score' => is_int($cvss) || is_float($cvss) ? (string) $cvss : self::getSeverityScore($severity),
        ];
      }
    }

    return $findings;
  }

  /**
   * Read the abandoned packages from a 'composer audit' report.
   *
   * @param \stdClass $report
   *   Decoded report.
   *
   * @return array<int, array<string, string>>
   *   Abandoned packages with their suggested replacements.
   */
  protected static function findAbandonedPackages(\stdClass $report): array {
    $abandoned = $report->abandoned ?? NULL;
    if (!$abandoned instanceof \stdClass) {
      return [];
    }

    $packages = [];
    foreach (get_object_vars($abandoned) as $package => $replacement) {
      $packages[] = ['package' => (string) $package, 'replacement' => is_string($replacement) ? $replacement : ''];
    }

    return $packages;
  }

  /**
   * Read the dependency policy matches from a 'composer audit' report.
   *
   * Composer reports dependency policy matches, the built-in malware policy
   * among them, under "filter", and they fail the audit like an advisory does.
   *
   * @param \stdClass $report
   *   Decoded report.
   *
   * @return array<int, array<string, string>>
   *   Policy matches.
   */
  protected static function findPolicyMatches(\stdClass $report): array {
    $filter = $report->filter ?? NULL;
    if (!$filter instanceof \stdClass) {
      return [];
    }

    $policies = [];
    foreach (get_object_vars($filter) as $package => $entries) {
      if (!is_array($entries)) {
        continue;
      }

      foreach ($entries as $entry) {
        if (!$entry instanceof \stdClass) {
          continue;
        }

        $list = self::getText($entry, 'listName', 'policy');

        $policies[] = [
          'package' => (string) $package,
          'list' => $list,
          'constraint' => self::getText($entry, 'constraint', '*'),
          'url' => self::getText($entry, 'url', ''),
          'reason' => self::getText($entry, 'reason', ''),
          'rule' => 'composer-audit/policy-' . $list,
        ];
      }
    }

    return $policies;
  }

  /**
   * Build the SARIF report from a decoded audit report.
   *
   * A finding is fingerprinted by its rule and package rather than by its
   * location, so an alert survives the lock file changing around it.
   *
   * @param \stdClass $report
   *   Decoded report.
   * @param string $format
   *   Report format.
   * @param string $lock_file
   *   Path to the lock file the findings are located in.
   * @param array<string, int> $lock_lines
   *   Line numbers keyed by package name.
   * @param array{advisories: array<int, string>, packages: array<int, string>} $allowlist
   *   Allowlisted npm advisory ids and package names.
   *
   * @return array{'$schema': string, version: string, runs: array{array{tool: array<string, mixed>, results: list<array<string, mixed>>}}}
   *   The SARIF report.
   */
  public static function build(\stdClass $report, string $format, string $lock_file, array $lock_lines, array $allowlist): array {
    $abandoned_rule = 'composer-audit/abandoned-package';
    $abandoned_text = 'The package is no longer maintained by its author.';

    $findings = $format === 'npm' ? self::findNpmAdvisories($report, $allowlist) : self::findComposerAdvisories($report);
    $abandoned = self::findAbandonedPackages($report);
    $policies = self::findPolicyMatches($report);

    $location = fn(string $package): array => [
      'physicalLocation' => [
        'artifactLocation' => ['uri' => $lock_file],
        'region' => ['startLine' => $lock_lines[$package] ?? 1],
      ],
    ];

    // Rules are keyed by id, so a repeated id keeps its first position and
    // takes the definition of its last occurrence.
    $finding_rules = [];
    foreach ($findings as $finding) {
      $description = sprintf('%s is affected by %s. Affected versions: %s.', $finding['package'], $finding['reference'], $finding['versions']);

      $properties = ['tags' => ['security', $format]];
      if ($finding['score'] !== NULL) {
        $properties['security-severity'] = $finding['score'];
      }

      $rule = [
        'id' => $finding['id'],
        'shortDescription' => ['text' => $finding['title']],
        'fullDescription' => ['text' => $description],
        'help' => [
          'text' => $description,
          'markdown' => $finding['link'] === '' ? $description : sprintf('%s See [%s](%s).', $description, $finding['reference'], $finding['link']),
        ],
        'defaultConfiguration' => ['level' => $finding['level']],
        'properties' => $properties,
      ];

      if ($finding['link'] !== '') {
        $rule['helpUri'] = $finding['link'];
      }

      $finding_rules[(string) $finding['id']] = $rule;
    }

    $abandoned_rules = $abandoned === [] ? [] : [
      [
        'id' => $abandoned_rule,
        'shortDescription' => ['text' => 'Abandoned package'],
        'fullDescription' => ['text' => $abandoned_text],
        'help' => ['text' => $abandoned_text, 'markdown' => $abandoned_text],
        'defaultConfiguration' => ['level' => 'note'],
        'properties' => ['tags' => ['maintainability', 'composer']],
      ],
    ];

    $policy_rules = [];
    foreach ($policies as $policy) {
      $text = sprintf('The package version matched the %s dependency policy declared by its repository.', $policy['list']);

      $rule = [
        'id' => $policy['rule'],
        'shortDescription' => ['text' => 'Dependency policy: ' . $policy['list']],
        'fullDescription' => ['text' => $text],
        'help' => ['text' => $text, 'markdown' => $text],
        'defaultConfiguration' => ['level' => 'error'],
        'properties' => ['tags' => ['security', 'composer']],
      ];

      if ($policy['url'] !== '') {
        $rule['helpUri'] = $policy['url'];
      }

      $policy_rules[$policy['rule']] = $rule;
    }

    $results = [];

    foreach ($findings as $finding) {
      $results[] = [
        'ruleId' => $finding['id'],
        'level' => $finding['level'],
        'message' => ['text' => sprintf('%s: %s (affects %s).', $finding['package'], $finding['title'], $finding['versions'])],
        'locations' => [$location((string) $finding['package'])],
        'partialFingerprints' => ['vortexAudit/v1' => $finding['id'] . '|' . $finding['package']],
      ];
    }

    foreach ($abandoned as $package) {
      $results[] = [
        'ruleId' => $abandoned_rule,
        'level' => 'note',
        'message' => ['text' => $package['replacement'] === '' ? $package['package'] . ' is abandoned and suggests no replacement.' : sprintf('%s is abandoned. Use %s instead.', $package['package'], $package['replacement'])],
        'locations' => [$location($package['package'])],
        'partialFingerprints' => ['vortexAudit/v1' => $abandoned_rule . '|' . $package['package']],
      ];
    }

    foreach ($policies as $policy) {
      $results[] = [
        'ruleId' => $policy['rule'],
        'level' => 'error',
        'message' => ['text' => sprintf('%s matched the %s dependency policy (%s).', $policy['package'], $policy['list'], $policy['constraint']) . ($policy['reason'] === '' ? '' : ' ' . $policy['reason'])],
        'locations' => [$location($policy['package'])],
        'partialFingerprints' => ['vortexAudit/v1' => $policy['rule'] . '|' . $policy['package']],
      ];
    }

    return [
      '$schema' => 'https://json.schemastore.org/sarif-2.1.0.json',
      'version' => '2.1.0',
      'runs' => [
        [
          'tool' => [
            'driver' => [
              'name' => $format === 'npm' ? 'npm audit' : 'Composer Audit',
              'informationUri' => $format === 'npm' ? 'https://docs.npmjs.com/cli/commands/npm-audit' : 'https://getcomposer.org/doc/03-cli.md#audit',
              'rules' => array_merge(array_values($finding_rules), $abandoned_rules, array_values($policy_rules)),
            ],
          ],
          'results' => $results,
        ],
      ],
    ];
  }

}
