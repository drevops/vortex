<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

use Composer\InstalledVersions;
use DrevOps\VortexTooling\Command\CheckLocalCommand;
use DrevOps\VortexTooling\Command\CheckWorktreeCommand;
use DrevOps\VortexTooling\Command\ConvertAuditCommand;
use DrevOps\VortexTooling\Command\DeployCommand;
use DrevOps\VortexTooling\Command\ExportDbCommand;
use DrevOps\VortexTooling\Command\ImportDbCommand;
use DrevOps\VortexTooling\Command\ListEnvironmentsCommand;
use DrevOps\VortexTooling\Command\LoginCommand;
use DrevOps\VortexTooling\Command\NotifyCommand;
use DrevOps\VortexTooling\Command\OpenDbuiCommand;
use DrevOps\VortexTooling\Command\PrintSshKnownHostsCommand;
use DrevOps\VortexTooling\Command\ProvisionCommand;
use DrevOps\VortexTooling\Command\PullDbCommand;
use DrevOps\VortexTooling\Command\PushDbCommand;
use DrevOps\VortexTooling\Command\ResetCommand;
use DrevOps\VortexTooling\Command\RunStorybookCommand;
use DrevOps\VortexTooling\Command\SanitizeDbCommand;
use DrevOps\VortexTooling\Command\SetupCommand;
use DrevOps\VortexTooling\Command\ShowInfoCommand;
use DrevOps\VortexTooling\Command\ShowStepsCommand;
use DrevOps\VortexTooling\Command\ShowVariablesCommand;
use DrevOps\VortexTooling\Command\TestLighthouseCommand;
use DrevOps\VortexTooling\Command\UpgradeCommand;
use Symfony\Component\Console\Application as ConsoleApplication;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\CommandNotFoundException;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The 'vortex' command line application.
 *
 * A command name can have several words, such as 'show variables'.
 */
class Application extends ConsoleApplication {

  /**
   * Constructs the application with every command registered.
   */
  public function __construct() {
    parent::__construct('Vortex', (string) InstalledVersions::getPrettyVersion('drevops/vortex-tooling'));

    $this->addCommands([
      new CheckLocalCommand(),
      new CheckWorktreeCommand(),
      new ConvertAuditCommand(),
      new DeployCommand(),
      new ExportDbCommand(),
      new ImportDbCommand(),
      new ListEnvironmentsCommand(),
      new LoginCommand(),
      new NotifyCommand(),
      new OpenDbuiCommand(),
      new PrintSshKnownHostsCommand(),
      new ProvisionCommand(),
      new PullDbCommand(),
      new PushDbCommand(),
      new ResetCommand(),
      new RunStorybookCommand(),
      new SanitizeDbCommand(),
      new SetupCommand(),
      new ShowInfoCommand(),
      new ShowStepsCommand(),
      new ShowVariablesCommand(),
      new TestLighthouseCommand(),
      new UpgradeCommand(),
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function run(?InputInterface $input = NULL, ?OutputInterface $output = NULL): int {
    if (!$input instanceof InputInterface) {
      /** @var list<string> $arguments */
      $arguments = $_SERVER['argv'] ?? [];
      $input = new ArgvInput($this->joinCommandName($arguments));
    }

    return parent::run($input, $output);
  }

  /**
   * Finds a command by its exact name.
   *
   * Symfony also accepts any unambiguous beginning of a name, so a typo could
   * run a command that replaces a database.
   *
   * @param string $name
   *   The command name.
   *
   * @return \Symfony\Component\Console\Command\Command
   *   The command.
   */
  public function find(string $name): Command {
    if ($this->has($name)) {
      return $this->get($name);
    }

    $matches = array_filter(array_keys($this->all()), static fn(string $known): bool => str_starts_with($known, $name));
    $suggestion = $matches === [] ? '' : sprintf(' Did you mean "%s"?', implode('" or "', $matches));

    throw new CommandNotFoundException(sprintf('The command "%s" does not exist.%s Run "vortex list" to see every command.', $name, $suggestion));
  }

  /**
   * Joins the words of a command name into 1 argument.
   *
   * @param list<string> $arguments
   *   The command line, starting with the name of the executable.
   *
   * @return list<string>
   *   The command line with the longest matching command name joined.
   */
  protected function joinCommandName(array $arguments): array {
    $words = array_filter(array_slice($arguments, 1, NULL, TRUE), static fn(string $argument): bool => !str_starts_with($argument, '-'));
    $start = array_key_first($words);

    if ($start === NULL) {
      return $arguments;
    }

    if ($arguments[$start] === 'help') {
      $start++;
    }

    for ($length = count($arguments) - $start; $length > 1; $length--) {
      $name = implode(' ', array_slice($arguments, $start, $length));

      if ($this->has($name)) {
        array_splice($arguments, $start, $length, [$name]);
        break;
      }
    }

    return $arguments;
  }

}
