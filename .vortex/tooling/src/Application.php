<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

use Composer\InstalledVersions;
use DrevOps\VortexTooling\Command\CheckLocalCommand;
use DrevOps\VortexTooling\Command\CheckSanitizerCommand;
use DrevOps\VortexTooling\Command\CheckSetupCommand;
use DrevOps\VortexTooling\Command\CheckWorktreeCommand;
use DrevOps\VortexTooling\Command\ConvertAuditCommand;
use DrevOps\VortexTooling\Command\DeployCommand;
use DrevOps\VortexTooling\Command\DrushCommand;
use DrevOps\VortexTooling\Command\ExecCommand;
use DrevOps\VortexTooling\Command\ExportDb2Command;
use DrevOps\VortexTooling\Command\ExportDbCommand;
use DrevOps\VortexTooling\Command\ExportFiles2Command;
use DrevOps\VortexTooling\Command\ExportFilesCommand;
use DrevOps\VortexTooling\Command\ImportDb2Command;
use DrevOps\VortexTooling\Command\ImportDbCommand;
use DrevOps\VortexTooling\Command\ListEnvironmentsCommand;
use DrevOps\VortexTooling\Command\LoginCommand;
use DrevOps\VortexTooling\Command\LoginRegistryCommand;
use DrevOps\VortexTooling\Command\NotifyCommand;
use DrevOps\VortexTooling\Command\OpenDbuiCommand;
use DrevOps\VortexTooling\Command\PrintSshKnownHostsCommand;
use DrevOps\VortexTooling\Command\ProvisionCommand;
use DrevOps\VortexTooling\Command\PruneImagesCommand;
use DrevOps\VortexTooling\Command\PullDb2Command;
use DrevOps\VortexTooling\Command\PullDbCommand;
use DrevOps\VortexTooling\Command\PullFiles2Command;
use DrevOps\VortexTooling\Command\PullFilesCommand;
use DrevOps\VortexTooling\Command\PullImagesCommand;
use DrevOps\VortexTooling\Command\PurgeCacheCommand;
use DrevOps\VortexTooling\Command\PushDb2Command;
use DrevOps\VortexTooling\Command\PushDbCommand;
use DrevOps\VortexTooling\Command\PushFiles2Command;
use DrevOps\VortexTooling\Command\PushFilesCommand;
use DrevOps\VortexTooling\Command\PushImagesCommand;
use DrevOps\VortexTooling\Command\RemoteCommand;
use DrevOps\VortexTooling\Command\RemoveCopyNoteCommand;
use DrevOps\VortexTooling\Command\RemoveEnvironmentCommand;
use DrevOps\VortexTooling\Command\ResetCommand;
use DrevOps\VortexTooling\Command\RunRequestCommand;
use DrevOps\VortexTooling\Command\RunStorybookCommand;
use DrevOps\VortexTooling\Command\SanitizeDbCommand;
use DrevOps\VortexTooling\Command\SanitizeFilesCommand;
use DrevOps\VortexTooling\Command\ServeCopyCommand;
use DrevOps\VortexTooling\Command\ServeFilesCommand;
use DrevOps\VortexTooling\Command\SetupCommand;
use DrevOps\VortexTooling\Command\ShowInfoCommand;
use DrevOps\VortexTooling\Command\ShowStepsCommand;
use DrevOps\VortexTooling\Command\ShowVariablesCommand;
use DrevOps\VortexTooling\Command\TakeCopyNoteCommand;
use DrevOps\VortexTooling\Command\TestLighthouseCommand;
use DrevOps\VortexTooling\Command\UpgradeCommand;
use DrevOps\VortexTooling\Command\VortexCommand;
use Symfony\Component\Console\Application as ConsoleApplication;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\HelpCommand;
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
   * Commands whose name is followed by another program's command line.
   */
  const PASSING = ['drush', 'exec'];

  /**
   * The word after '@' on the command line, or NULL without one.
   */
  protected ?string $where = NULL;

  /**
   * Constructs the application with every command registered.
   */
  public function __construct() {
    parent::__construct('Vortex', (string) InstalledVersions::getPrettyVersion('drevops/vortex-tooling'));

    $this->addCommands([
      new CheckLocalCommand(),
      new CheckSanitizerCommand(),
      new CheckSetupCommand(),
      new CheckWorktreeCommand(),
      new ConvertAuditCommand(),
      new DeployCommand(),
      new DrushCommand(),
      new ExecCommand(),
      new ExportDbCommand(),
      new ExportDb2Command(),
      new ExportFilesCommand(),
      new ExportFiles2Command(),
      new ImportDbCommand(),
      new ImportDb2Command(),
      new ListEnvironmentsCommand(),
      new LoginCommand(),
      new LoginRegistryCommand(),
      new NotifyCommand(),
      new OpenDbuiCommand(),
      new PrintSshKnownHostsCommand(),
      new ProvisionCommand(),
      new PruneImagesCommand(),
      new PullDbCommand(),
      new PullDb2Command(),
      new PullFilesCommand(),
      new PullFiles2Command(),
      new PullImagesCommand(),
      new PurgeCacheCommand(),
      new PushDbCommand(),
      new PushDb2Command(),
      new PushFilesCommand(),
      new PushFiles2Command(),
      new PushImagesCommand(),
      new RemoveCopyNoteCommand(),
      new RemoveEnvironmentCommand(),
      new ResetCommand(),
      new RunRequestCommand(),
      new RunStorybookCommand(),
      new SanitizeDbCommand(),
      new SanitizeFilesCommand(),
      new ServeCopyCommand(),
      new ServeFilesCommand(),
      new SetupCommand(),
      new ShowInfoCommand(),
      new ShowStepsCommand(),
      new ShowVariablesCommand(),
      new TakeCopyNoteCommand(),
      new TestLighthouseCommand(),
      new UpgradeCommand(),
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function run(?InputInterface $input = NULL, ?OutputInterface $output = NULL): int {
    $this->where = NULL;

    if (!$input instanceof InputInterface) {
      /** @var list<string> $arguments */
      $arguments = $_SERVER['argv'] ?? [];
      $input = new ArgvInput($this->joinCommandName($this->takeEnvironment($arguments)));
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
      $command = $this->get($name);

      // With '--help', the console gets the help command for any name.
      return $this->where === NULL || $command instanceof HelpCommand ? $command : $this->createRemoteCommand($command, $this->where);
    }

    $matches = array_filter(array_keys($this->all()), static fn(string $known): bool => str_starts_with($known, $name));
    $suggestion = $matches === [] ? '' : sprintf(' Did you mean "%s"?', implode('" or "', $matches));

    throw new CommandNotFoundException(sprintf('The command "%s" does not exist.%s Run "vortex list" to see every command.', $name, $suggestion));
  }

  /**
   * Creates the command that runs another one in an environment.
   *
   * @param \Symfony\Component\Console\Command\Command $command
   *   The command to run there.
   * @param string $where
   *   The word after '@'.
   *
   * @return \DrevOps\VortexTooling\Command\RemoteCommand
   *   The command.
   */
  protected function createRemoteCommand(Command $command, string $where): RemoteCommand {
    if (!$command instanceof VortexCommand) {
      throw new CommandNotFoundException(sprintf('"%s" cannot run in another environment. Name a different command after "@%s".', $command->getName(), $where));
    }

    $remote = new RemoteCommand($command, $where);
    $remote->setApplication($this);

    return $remote;
  }

  /**
   * Takes '@environment' off the command line.
   *
   * @param list<string> $arguments
   *   The command line, starting with the name of the executable.
   *
   * @return list<string>
   *   The command line without it. Only a word before the command name counts.
   */
  protected function takeEnvironment(array $arguments): array {
    foreach (array_slice($arguments, 1, NULL, TRUE) as $position => $argument) {
      if (str_starts_with($argument, '-')) {
        continue;
      }

      if (preg_match('/^@(.+)$/Ds', $argument, $matches) === 1) {
        $this->where = $matches[1];
        array_splice($arguments, $position, 1);
      }

      break;
    }

    return $arguments;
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

    // The options after these names are for the other program.
    if (in_array($arguments[$start], self::PASSING, TRUE)) {
      if (($arguments[$start + 1] ?? '') !== '--') {
        array_splice($arguments, $start + 1, 0, ['--']);
      }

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
