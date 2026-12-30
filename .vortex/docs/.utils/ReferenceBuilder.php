<?php

declare(strict_types=1);

namespace DrevOps\Vortex\Docs;

use DrevOps\VortexTooling\Application;
use DrevOps\VortexTooling\Command\RemoteCommand;
use DrevOps\VortexTooling\Command\VortexCommand;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Place;
use DrevOps\VortexTooling\PlaceKind;
use DrevOps\VortexTooling\Provider;
use DrevOps\VortexTooling\Setting;
use Symfony\Component\Console\Command\Command;

/**
 * Builds the command and variable references from the 'vortex' application.
 */
class ReferenceBuilder {

  /**
   * Options that every command has. The page describes them once, in prose.
   */
  const COMMON_OPTIONS = ['dry-run', 'yes', 'correction-delay'];

  /**
   * Descriptions of the settings of a place, keyed by provider and setting.
   */
  const PLACE_SETTINGS = [
    'acquia' => [
      'KEY' => 'Key of the Acquia Cloud API',
      'SECRET' => 'Secret of the Acquia Cloud API',
      'APP_NAME' => 'Name of the Acquia application',
      'ENVIRONMENT' => 'Name of the Acquia environment',
      'DB_NAME' => 'Name of the database on Acquia. Databases only',
      'REMOTE_DIR' => 'Directory with the files in the environment. Files only',
      'SSH_FILE' => 'SSH key file. Unset, the first of `~/.ssh/id_ed25519`, `id_ecdsa` and `id_rsa` that exists. Empty, the keys in the SSH agent',
      'SSH_FINGERPRINT' => 'Fingerprint of an SSH key that the CI provider installed',
      'SSH_KEY' => 'Private SSH key that the CI job adds to the SSH agent',
      'BACKUP_WAIT_INTERVAL' => 'Seconds between 2 checks of a new backup. Databases only',
      'BACKUP_MAX_WAIT' => 'Seconds to wait for a new backup. Databases only',
    ],
    'ftp' => [
      'HOST' => 'FTP server',
      'USER' => 'FTP user',
      'PASS' => 'FTP password',
      'FILE' => 'Name of the file. Origins only',
      'PORT' => 'FTP port',
      'TLS' => 'Require TLS for the connection',
      'DIR' => 'Directory. Empty for the root directory of the account',
    ],
    'lagoon' => [
      'PROJECT' => 'Name of the Lagoon project',
      'ENVIRONMENT' => 'Name of the Lagoon environment',
      'INSTANCE' => 'Name of the Lagoon instance',
      'INSTANCE_GRAPHQL' => "URL of the instance's GraphQL endpoint",
      'SSH_HOST' => 'SSH host of the environments',
      'SSH_PORT' => 'SSH port of the environments',
      'SSH_FILE' => 'SSH key file. Unset, the first of `~/.ssh/id_ed25519`, `id_ecdsa` and `id_rsa` that exists. Empty, the keys in the SSH agent',
      'SSH_FINGERPRINT' => 'Fingerprint of an SSH key that the CI provider installed',
      'SSH_KEY' => 'Private SSH key that the CI job adds to the SSH agent',
      'REUSE_MAX_AGE' => 'Age in seconds of the oldest dump to use again. Databases only',
      'STATUS_RETRIES' => 'Number of checks of a new dump. Databases only',
      'STATUS_INTERVAL' => 'Seconds between 2 checks of a new dump. Databases only',
      'DOWNLOAD_TIMEOUT' => 'Seconds that the download of a dump can take. Databases only',
      'REMOTE_DIR' => 'Directory with the files in the environment. Files only',
    ],
    'registry' => [
      'HOST' => 'Host of the registry',
      'REPOSITORY' => 'Repository of the image in the registry',
      'USER' => 'Registry user',
      'PASS' => 'Registry password or token',
      'BASE' => 'Base image that the database is imported into. Depots only. The depot of `DB2` uses the base image of `DB` when it has none',
    ],
    's3' => [
      'KEY' => 'S3 access key',
      'SECRET' => 'S3 secret key',
      'BUCKET' => 'S3 bucket',
      'REGION' => 'S3 region',
      'FILE' => 'Name of the file. Origins only',
      'PREFIX' => 'Prefix of the objects. Empty for the root of the bucket',
      'STORAGE_CLASS' => 'S3 storage class of the uploaded copies. Depots only',
    ],
    'url' => [
      'ADDRESS' => 'URL of the file',
      'UNZIP_PASSWORD' => 'Password of a ZIP archive',
    ],
  ];

  /**
   * The public commands, keyed by name.
   *
   * @var array<string, \DrevOps\VortexTooling\Command\VortexCommand>
   */
  protected array $commands = [];

  /**
   * Constructs the builder.
   *
   * @param \DrevOps\VortexTooling\Application $application
   *   The application.
   * @param array<string, string> $shipped
   *   Values that the project's '.env' sets, keyed by variable.
   */
  public function __construct(protected Application $application, protected array $shipped = []) {
    foreach ($application->all() as $name => $command) {
      if ($command instanceof VortexCommand && !$command->isHidden() && $command->getName() === $name) {
        $this->commands[$name] = $command;
      }
    }

    ksort($this->commands);
  }

  /**
   * Builds the list of commands.
   *
   * @return string
   *   The Markdown, which starts at the level of a command's heading.
   */
  public function buildCommands(): string {
    $common = $this->findCommonVariables();
    $sections = [];

    foreach ($this->commands as $name => $command) {
      $parts = [sprintf('### `vortex %s`', $name), wordwrap(self::formatText($command->getDescription()) . '.', 76)];
      $parts[] = sprintf("```bash\n./vendor/bin/vortex %s\n```", $command->getSynopsis(TRUE));
      $rows = $this->buildInputRows($command);

      if ($rows !== []) {
        $parts[] = rtrim(self::buildTable(['Argument or option', 'Description'], $rows));
      }

      $variables = array_diff($this->findHelpVariables($command), $common);

      if ($variables !== []) {
        $links = array_map(static fn(string $variable): string => sprintf('- [`%s`](variables.mdx#%s)', $variable, self::createAnchor($variable)), $variables);
        $parts[] = sprintf('<details>%s<summary>Variables (%d)</summary>', "\n", count($variables));
        $parts[] = implode("\n", $links);
        $parts[] = '</details>';
      }

      $sections[] = implode("\n\n", $parts);
    }

    return implode("\n\n", $sections) . "\n";
  }

  /**
   * Builds the table of all variables.
   *
   * @param string $table
   *   The Markdown table of the variables found in the project's files.
   *
   * @return string
   *   The table with the settings of the commands added to it.
   */
  public function buildVariables(string $table): string {
    $rows = self::parseTable($table);

    foreach ($this->findSettings() as $variable => [$setting, $default]) {
      $paths = $rows[$variable][2] ?? '';
      $users = $this->describeUsers($variable);
      $rows[$variable] = [$this->describeSetting($setting), $this->describeDefault($setting, $default), implode(', ', array_filter([$paths, $users]))];
    }

    foreach ($this->findPatterns() as $name => $row) {
      $rows[$name] = $row;
    }

    ksort($rows, SORT_STRING);
    $lines = [];

    foreach ($rows as $name => $row) {
      $lines[] = [sprintf('<Anchor id="%s" />`%s`', self::createAnchor($name), $name), ...$row];
    }

    return self::buildTable(['Name', 'Description', 'Default value', 'Defined or used in'], $lines);
  }

  /**
   * Builds the tables with the settings of origins and depots.
   *
   * @return string
   *   The Markdown.
   */
  public function buildPlaces(): string {
    $sections = [];

    foreach (Provider::cases() as $provider) {
      $rows = [];
      $known = self::PLACE_SETTINGS[$provider->value] ?? [];

      foreach ($this->findPlaceSettings($provider) as $setting => $default) {
        $description = $known[$setting] ?? throw new \RuntimeException(sprintf('The setting "%s" of the provider "%s" has no description.', $setting, $provider->value));
        unset($known[$setting]);
        $rows[] = [sprintf('`%s_%s`', strtoupper($provider->value), $setting), $description . '.', $default];
      }

      if ($known !== []) {
        throw new \RuntimeException(sprintf('The provider "%s" has no setting "%s".', $provider->value, implode('", "', array_keys($known))));
      }

      $sections[] = sprintf("#### `%s`\n\n", $provider->value) . self::buildTable(['Setting', 'Description', 'Default value'], $rows);
    }

    $sections[] = "#### Every depot\n\n" . self::buildTable(['Setting', 'Description', 'Default value'], [
      ['`KEEP_DAYS`', 'Remove the copies that are older than this, but never the newest one. Empty to keep them all.', sprintf('`%d`', Place::KEEP_DAYS)],
    ]);

    return implode("\n", $sections);
  }

  /**
   * Finds the settings of a provider's places.
   *
   * @param \DrevOps\VortexTooling\Provider $provider
   *   The provider.
   *
   * @return array<string, string>
   *   The defaults as Markdown, keyed by setting.
   */
  protected function findPlaceSettings(Provider $provider): array {
    $settings = [];

    foreach (Dataset::cases() as $dataset) {
      foreach (PlaceKind::cases() as $kind) {
        if (!$provider->supports($kind)) {
          continue;
        }

        $settings += array_fill_keys($provider->getRequired($kind, $dataset), 'Required');

        foreach ($provider->getDefaults($kind, $dataset) as $setting => $default) {
          $settings[$setting] ??= match ($default) {
            NULL => 'Unset',
            '' => 'Empty',
            default => sprintf('`%s`', $default),
          };
        }
      }
    }

    return $settings;
  }

  /**
   * Finds the settings of the public commands.
   *
   * @return array<string, array{\DrevOps\VortexTooling\Setting, string|null}>
   *   The settings with their defaults, keyed by variable.
   */
  protected function findSettings(): array {
    $found = [];

    foreach ([...array_values($this->commands), new RemoteCommand(reset($this->commands) ?: throw new \RuntimeException('There are no commands.'), '')] as $command) {
      foreach ($command->getAllSettings() as $settings) {
        foreach ($settings->all() as $property => $setting) {
          $found[$setting->variable] ??= [$setting, $settings->getDefault($property)];
        }
      }
    }

    return $found;
  }

  /**
   * Finds the settings whose names have a part that varies.
   *
   * @return array<string, array{string, string, string}>
   *   The cells of the table, keyed by name.
   */
  protected function findPatterns(): array {
    $found = [];

    foreach ($this->commands as $name => $command) {
      preg_match_all('/^  <info>(\S*\\\\?<\S+)<\/info>\R\s+(.+)\. Default: empty$/m', $command->getHelp(), $matches, PREG_SET_ORDER);

      foreach ($matches as $match) {
        $found[str_replace('\\', '', $match[1])] = [self::formatText($match[2]) . '.', 'Empty', sprintf('`vortex %s`', $name)];
      }
    }

    return $found;
  }

  /**
   * Finds the variables that the help of a command lists.
   *
   * @param \Symfony\Component\Console\Command\Command $command
   *   The command.
   *
   * @return list<string>
   *   The variables, in the order of the help.
   */
  protected function findHelpVariables(Command $command): array {
    preg_match_all('/^  <info>(\S+)<\/info>$/m', $command->getHelp(), $matches);

    return array_map(static fn(string $name): string => str_replace('\\', '', $name), $matches[1]);
  }

  /**
   * Finds the variables that every command reads.
   *
   * @return list<string>
   *   The variables.
   */
  protected function findCommonVariables(): array {
    return array_values(array_intersect(...array_values(array_map($this->findHelpVariables(...), $this->commands))));
  }

  /**
   * Builds the rows with the arguments and the options of a command.
   *
   * @param \Symfony\Component\Console\Command\Command $command
   *   The command.
   *
   * @return list<array{string, string}>
   *   The rows.
   */
  protected function buildInputRows(Command $command): array {
    $rows = [];

    foreach ($command->getNativeDefinition()->getArguments() as $argument) {
      $rows[] = [sprintf('`%s`', $argument->getName()), self::formatText($argument->getDescription()) . '.'];
    }

    foreach ($command->getNativeDefinition()->getOptions() as $option) {
      if (in_array($option->getName(), self::COMMON_OPTIONS, TRUE)) {
        continue;
      }

      $name = '--' . $option->getName() . ($option->acceptValue() ? '=' . strtoupper($option->getName()) : '');
      $name = ($option->getShortcut() === NULL ? '' : sprintf('`-%s`, ', $option->getShortcut())) . sprintf('`%s`', $name);
      $rows[] = [$name, self::formatText($option->getDescription()) . '.'];
    }

    return $rows;
  }

  /**
   * Describes a setting.
   *
   * @param \DrevOps\VortexTooling\Setting $setting
   *   The setting.
   *
   * @return string
   *   The Markdown.
   */
  protected function describeSetting(Setting $setting): string {
    $text = self::formatText($setting->description) . '.';

    if ($setting->fallbacks !== []) {
      $text .= '<br/><br/>Also read from: ' . implode(', ', array_map(static fn(string $name): string => sprintf('`%s`', $name), $setting->fallbacks)) . '.';
    }

    return $text;
  }

  /**
   * Describes the default of a setting, and the value that the project ships.
   *
   * @param \DrevOps\VortexTooling\Setting $setting
   *   The setting.
   * @param string|null $default
   *   The default, or NULL if the setting is required.
   *
   * @return string
   *   The Markdown.
   */
  protected function describeDefault(Setting $setting, ?string $default): string {
    $text = match (TRUE) {
      $default === NULL => $setting->isSecret() ? 'Required, secret' : 'Required',
      $setting->isSecret() => 'Empty, secret',
      $default === '' => 'Empty',
      default => self::formatCode($default),
    };

    $shipped = $this->shipped[$setting->variable] ?? '';

    return $shipped === '' || $shipped === $default ? $text : sprintf('%s<br/><br/>In `.env`: %s', $text, self::formatCode($shipped));
  }

  /**
   * Formats a value as code that fits in a table cell.
   *
   * A line break ends a table row, so each line gets its own code span.
   *
   * @param string $value
   *   The value.
   *
   * @return string
   *   The Markdown.
   */
  protected static function formatCode(string $value): string {
    return implode('<br/>', array_map(static fn(string $line): string => $line === '' ? '' : sprintf('`%s`', str_replace('|', '\|', $line)), explode("\n", $value)));
  }

  /**
   * Describes which commands read a variable.
   *
   * @param string $variable
   *   The variable.
   *
   * @return string
   *   The Markdown.
   */
  protected function describeUsers(string $variable): string {
    $users = array_keys(array_filter($this->commands, fn(VortexCommand $command): bool => in_array($variable, $this->findHelpVariables($command), TRUE)));

    return count($users) === count($this->commands) ? 'Every `vortex` command' : implode(', ', array_map(static fn(string $name): string => sprintf('`vortex %s`', $name), $users));
  }

  /**
   * Parses a Markdown table of variables.
   *
   * @param string $table
   *   The table.
   *
   * @return array<string, array{string, string, string}>
   *   The cells after the name, keyed by name.
   */
  protected static function parseTable(string $table): array {
    $rows = [];

    foreach (explode("\n", $table) as $line) {
      if (preg_match('/^\| <a id="[^"]+"><\/a>`([^`]+)`\s+\| (.*) \| (.*?) \| (.*?) \|$/', $line, $matches) === 1) {
        $rows[$matches[1]] = [trim($matches[2]), trim($matches[3]), trim($matches[4])];
      }
    }

    return $rows;
  }

  /**
   * Builds a Markdown table.
   *
   * @param list<string> $header
   *   The header cells.
   * @param list<list<string>> $rows
   *   The rows.
   *
   * @return string
   *   The table.
   */
  protected static function buildTable(array $header, array $rows): string {
    $lines = [$header, array_fill(0, count($header), '---'), ...$rows];

    return implode("\n", array_map(static fn(array $cells): string => '| ' . implode(' | ', $cells) . ' |', $lines)) . "\n";
  }

  /**
   * Formats the text of the help as Markdown.
   *
   * @param string $text
   *   The text.
   *
   * @return string
   *   The text with its code in backticks and its MDX characters escaped.
   */
  protected static function formatText(string $text): string {
    $text = preg_replace("/'([\\w-]+\\.yml)'/", '$1', $text);
    $code = '~\'(vortex [^\']+)\'|(?<![\w/.`])((?:[A-Z][A-Z0-9]*_[A-Z0-9_]+(?:=\S*[^\s.,])?)|--[a-z][a-z-]*|\~?\.?/?[\w-]*/[\w./-]*\w|\.env(?:\.local)?|\bid_[a-z]+|[\w-]+\.(?:log|yml|json|sh|php))(?![\w`])~';
    $text = preg_replace_callback($code, static fn(array $matches): string => sprintf('`%s`', $matches[1] !== '' ? $matches[1] : $matches[2]), (string) $text);

    return (string) preg_replace('/(`[^`]*`)(*SKIP)(*F)|([<{|*])/', '\\\\$2', (string) $text);
  }

  /**
   * Creates the anchor of a variable.
   *
   * @param string $variable
   *   The variable.
   *
   * @return string
   *   The anchor.
   */
  protected static function createAnchor(string $variable): string {
    return trim((string) preg_replace('/[^a-z0-9_]+/', '', strtolower($variable)), '_');
  }

}
