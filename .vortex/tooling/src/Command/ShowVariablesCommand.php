<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Redactor;
use DrevOps\VortexTooling\Setting;
use DrevOps\VortexTooling\Variable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\Table;

/**
 * Prints every value in use and where it came from.
 *
 * Lists the variables that start with 'VORTEX_' and the settings that the
 * application's commands declare.
 */
#[AsCommand('show variables', 'Print every value in use and where it came from, with secrets hidden')]
class ShowVariablesCommand extends VortexCommand {

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $this->step('print-variables', 'Print the variables', $this->printVariables(...));
  }

  /**
   * Prints the variables, sorted by name.
   */
  protected function printVariables(): void {
    $declared = $this->findDeclared();
    $known = array_keys($this->variables->all() + $declared);
    $names = array_filter($known, static fn(string $name): bool => isset($declared[$name]) || str_starts_with($name, 'VORTEX_'));
    sort($names, SORT_STRING);

    $table = new Table($this->output);
    $table->setStyle('compact');
    $table->setHeaders(['Variable', 'From', 'Value']);

    foreach ($names as $name) {
      [$setting, $default] = $declared[$name] ?? [NULL, NULL];
      $variable = ($setting instanceof Setting ? $setting->findValue($this->variables) : $this->variables->get($name)) ?? ($default === NULL ? NULL : new Variable($default, 'default'));

      $value = $this->formatValue($name, $variable, $setting);
      $table->addRow([$name, $variable->source ?? '-', OutputFormatter::escape($value)]);
    }

    $table->render();
  }

  /**
   * Finds the settings that the application's commands declare.
   *
   * @return array<string, array{\DrevOps\VortexTooling\Setting, string|null}>
   *   Each setting and its default, keyed by variable name.
   */
  protected function findDeclared(): array {
    $declared = [];

    // The application creates the remote command only for '@environment'.
    foreach ([...array_values($this->getApplication()?->all() ?? []), new RemoteCommand($this, '')] as $command) {
      if (!$command instanceof VortexCommand) {
        continue;
      }

      foreach ($command->getAllSettings() as $settings) {
        foreach ($settings->all() as $property => $setting) {
          if ($this->isUnused($setting)) {
            continue;
          }

          $declared[$setting->variable] ??= [$setting, $settings->getDefault($property)];
        }
      }
    }

    return $declared;
  }

  /**
   * Checks whether a setting is of a migration that the project does not have.
   *
   * @param \DrevOps\VortexTooling\Setting $setting
   *   The setting.
   *
   * @return bool
   *   TRUE if the setting is of a numbered dataset that is not pulled.
   */
  protected function isUnused(Setting $setting): bool {
    foreach (Dataset::cases() as $dataset) {
      if ($dataset->getUnnumbered() instanceof Dataset && str_starts_with($setting->variable, $dataset->variable(''))) {
        return ($this->variables->get($dataset->variable('PULL_FROM'))->value ?? '') === '';
      }
    }

    return FALSE;
  }

  /**
   * Formats a value for printing, with secrets hidden.
   *
   * @param string $name
   *   The variable name.
   * @param \DrevOps\VortexTooling\Variable|null $variable
   *   The value, or NULL if there is none.
   * @param \DrevOps\VortexTooling\Setting|null $setting
   *   The setting, or NULL if no command declares it.
   *
   * @return string
   *   The text to print.
   */
  protected function formatValue(string $name, ?Variable $variable, ?Setting $setting): string {
    return match (TRUE) {
      !$variable instanceof Variable => '(not set)',
      $variable->value === '' => '(empty)',
      $setting instanceof Setting ? $setting->isSecret() : Redactor::isSecretName($name) => Redactor::REPLACEMENT,
      default => Redactor::redactUrls($variable->value),
    };
  }

}
