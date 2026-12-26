<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Settings;
use DrevOps\VortexTooling\StartupCheck;
use DrevOps\VortexTooling\Step;
use DrevOps\VortexTooling\Variables;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Process;

/**
 * Base class of every command.
 *
 * A command declares its settings as properties with '#[Setting]' attributes
 * and lists its steps in handle().
 */
abstract class VortexCommand extends Command {

  /**
   * Commands that run when the settings have problems, to help fix them.
   */
  const WITHOUT_STARTUP = ['setup', 'check setup', 'check local'];

  /**
   * The command's settings.
   */
  protected Settings $settings;

  /**
   * The variables that the settings are filled from.
   */
  protected Variables $variables;

  /**
   * The command input.
   */
  protected InputInterface $input;

  /**
   * The command output.
   */
  protected OutputInterface $output;

  /**
   * The steps, keyed by name.
   *
   * @var array<string, \DrevOps\VortexTooling\Step>
   */
  protected array $steps = [];

  /**
   * Lists the steps by calling step().
   *
   * The settings are filled when this runs. It must not change anything.
   */
  abstract protected function handle(): void;

  /**
   * Gets the command's settings.
   *
   * @return \DrevOps\VortexTooling\Settings
   *   The settings.
   */
  public function getSettings(): Settings {
    return $this->settings;
  }

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    $this->settings = new Settings($this);
    $this->getDefinition()->addOptions($this->settings->createOptions());

    $lines = [];

    foreach ($this->settings->all() as $name => $setting) {
      $default = $this->settings->getDefault($name);

      $note = match (TRUE) {
        $default === NULL => $setting->isSecret() ? 'Required, secret' : 'Required',
        $setting->isSecret() => 'Secret',
        $default === '' => 'Default: empty',
        default => 'Default: ' . $default,
      };

      $lines[] = sprintf('  <info>%s</info>' . PHP_EOL . '    %s. %s', $setting->variable, OutputFormatter::escape($setting->description), OutputFormatter::escape($note));
    }

    if ($lines !== []) {
      $this->setHelp($this->getDescription() . PHP_EOL . PHP_EOL . '<comment>Settings:</comment>' . PHP_EOL . implode(PHP_EOL, $lines));
    }
  }

  /**
   * Runs the stages, in the same order for every command.
   */
  final protected function execute(InputInterface $input, OutputInterface $output): int {
    $this->input = $input;
    $this->output = $output;
    $this->steps = [];

    $problems = $this->startup();

    if ($problems !== [] && !in_array($this->getName(), self::WITHOUT_STARTUP, TRUE)) {
      $error_output = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;

      foreach ($problems as $problem) {
        $error_output->writeln(sprintf('<fg=red>[FAIL] %s</>', OutputFormatter::escape($problem)));
      }

      return self::FAILURE;
    }

    $this->collectFacts();
    $this->handle();
    $this->preview();
    $this->runSteps();

    return self::SUCCESS;
  }

  /**
   * Fills the settings.
   *
   * @return list<string>
   *   Every problem found, each naming its variable.
   */
  protected function startup(): array {
    $this->variables = Variables::load((string) getcwd());

    return array_merge(StartupCheck::findRefused($this->variables->committed()), $this->settings->fill($this->input, $this->variables));
  }

  /**
   * Finds out what handle() needs to know, such as what is reachable.
   */
  protected function collectFacts(): void {}

  /**
   * Adds a step.
   *
   * @param string $name
   *   The name, unique in the command.
   * @param string $description
   *   What the step does.
   * @param \Closure $run
   *   The work. It throws an exception to fail the step.
   * @param string $changes
   *   What the step changes, such as 'the database'. Empty if nothing.
   */
  protected function step(string $name, string $description, \Closure $run, string $changes = ''): void {
    if (isset($this->steps[$name])) {
      throw new \LogicException(sprintf('The step "%s" is already defined.', $name));
    }

    $this->steps[$name] = new Step($name, $description, $run, $changes);
  }

  /**
   * Prints the steps when any of them changes something.
   */
  protected function preview(): void {
    if (array_filter($this->steps, static fn(Step $step): bool => $step->changes !== '') === []) {
      return;
    }

    $table = new Table($this->output);
    $table->setStyle('compact');

    foreach ($this->steps as $step) {
      $table->addRow([
        $step->name,
        OutputFormatter::escape($step->description),
        $step->changes === '' ? '' : OutputFormatter::escape('changes ' . $step->changes),
      ]);
    }

    $table->render();
  }

  /**
   * Runs the steps in order, and stops at the first one that fails.
   */
  protected function runSteps(): void {
    foreach ($this->steps as $step) {
      $this->output->writeln(sprintf('<fg=blue>[TASK] %s</>', OutputFormatter::escape($step->description)));

      try {
        ($step->run)();
      }
      catch (\Throwable $throwable) {
        $this->output->writeln(sprintf('<fg=red>[FAIL] %s</>', $step->name));

        throw $throwable;
      }

      $this->output->writeln(sprintf('<fg=green>[ OK ] %s</>', $step->name));
    }
  }

  /**
   * Runs Drush and prints its output as it arrives.
   *
   * @param string ...$arguments
   *   The Drush command and its arguments.
   *
   * @return string
   *   The standard output.
   */
  protected function drush(string ...$arguments): string {
    // Drupal's settings read the variables of '.env' from the environment.
    $process = new Process(['./vendor/bin/drush', '-y', ...$arguments], env: $this->variables->all(), timeout: NULL);

    $process->run(function (string $type, string $data): void {
      $this->output->write($data, FALSE, OutputInterface::OUTPUT_RAW);
    });

    if (!$process->isSuccessful()) {
      // The other arguments can hold secrets.
      throw new \RuntimeException(sprintf('Drush command "%s" failed with exit code %d.', $arguments[0] ?? '', $process->getExitCode()));
    }

    return $process->getOutput();
  }

}
