<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Contract;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\CopyWriter;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Form;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Mark;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Decision\Reason;
use DrevOps\VortexTooling\EnvironmentName;
use DrevOps\VortexTooling\LoadedCopy;
use DrevOps\VortexTooling\Setting;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;

/**
 * Saves the site's database as a copy.
 */
#[AsCommand('export db', "Save the site's database as a copy")]
class ExportDbCommand extends VortexCommand {

  use SanitizerTrait;

  #[Setting('VORTEX_DB_EXPORT_SANITIZE', 'Sanitize the exported data', flags: ['sanitized' => '1', 'raw' => '0'])]
  protected bool $sanitize = TRUE;

  #[Setting('VORTEX_DB_STORAGE', 'Form of a copy when the command line does not name one: dump or image. Hosting always exports a dump')]
  protected string $storage = 'dump';

  /**
   * Names of the tables. '*' stands for any characters.
   *
   * @var list<string>
   */
  #[Setting('VORTEX_DB_EXPORT_STRUCTURE_TABLES', 'Tables to export without their data')]
  protected array $structureTables = ['cache*'];

  #[Setting('VORTEX_DB_EXPORT_KEEP_DAYS', 'Remove the sanitized exports that are older than this, but never the newest one. Empty to keep them all')]
  protected ?int $keepDays = NULL;

  /**
   * The form to export to.
   */
  protected Form $form;

  /**
   * Whether the form was given on the command line.
   */
  protected bool $isFormNamed;

  /**
   * The name or the path of the file, or NULL for a new name.
   */
  protected ?string $target = NULL;

  /**
   * The directory that keeps the copies.
   */
  protected string $dir;

  /**
   * The path of the file to write.
   */
  protected string $path;

  /**
   * The path that the scripts of the export get.
   */
  protected string $scriptPath;

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    parent::configure();

    $this->addArgument('form', InputArgument::OPTIONAL, 'Form of the copy: dump or image. The value of VORTEX_DB_STORAGE by default');
    $this->addArgument('target', InputArgument::OPTIONAL, 'File to write. A name without a slash is put in VORTEX_DB_DIR. A new name by default');
  }

  /**
   * {@inheritdoc}
   */
  protected function startup(): array {
    $problems = parent::startup();

    if ($this->keepDays !== NULL && $this->keepDays < 0) {
      $problems[] = sprintf('VORTEX_DB_EXPORT_KEEP_DAYS must be 0 or more, but it is "%d".', $this->keepDays);
    }

    try {
      $this->dir = Copy::getDir($this->variables);
      $this->readArguments();
    }
    catch (\UnexpectedValueException $exception) {
      $problems[] = $exception->getMessage();
    }

    return $problems;
  }

  /**
   * Reads the form and the target from the command line.
   *
   * @throws \UnexpectedValueException
   *   If the copy cannot have that form or that name.
   */
  protected function readArguments(): void {
    $form = $this->input->getArgument('form');
    $target = $this->input->getArgument('target');

    // The form can be left out before a target.
    if (is_string($form) && !Form::tryFrom($form) instanceof Form && $target === NULL) {
      $target = $form;
      $form = NULL;
    }

    $this->isFormNamed = is_string($form);
    $name = is_string($form) ? $form : $this->storage;
    $this->form = Form::tryFrom($name) ?? throw new \UnexpectedValueException(sprintf('%s must be dump or image, but it is "%s".', $this->isFormNamed ? 'The form of the copy' : 'VORTEX_DB_STORAGE', $name));
    $this->target = is_string($target) && $target !== '' ? $target : NULL;

    if ($this->form === Form::Image) {
      if (!Location::detect($this->variables->all())->isHosting()) {
        throw new \UnexpectedValueException('"vortex export db" cannot export an image yet. Use "vortex export db dump".');
      }

      // The name of an image is not a path to write a dump to.
      if ($this->isFormNamed) {
        $this->target = NULL;
      }
    }

    if ($this->target !== NULL) {
      $this->checkTarget($this->target);
    }
  }

  /**
   * Checks that a file can have the name that was asked for.
   *
   * @param string $target
   *   The name or the path.
   *
   * @throws \UnexpectedValueException
   *   If it cannot.
   */
  protected function checkTarget(string $target): void {
    if (str_ends_with($target, '/') || is_dir($this->resolve($target))) {
      throw new \UnexpectedValueException(sprintf('"%s" is a directory. Name a file.', $target));
    }

    $copy = Copy::parse(basename($target));

    // The name of a copy is a claim about its data.
    if ($copy instanceof Copy && ($copy->dataset !== Dataset::Db || $copy->extension !== 'sql' || $copy->sanitized !== $this->sanitize)) {
      throw new \UnexpectedValueException(sprintf('"%s" is not a name for a %s dump of this database. Use another name, or leave it out.', $target, $this->sanitize ? 'sanitized' : 'raw'));
    }
  }

  /**
   * Gets the path of a name or a path.
   *
   * @param string $target
   *   A name in the directory with the copies, or a path with a slash.
   *
   * @return string
   *   The path.
   */
  protected function resolve(string $target): string {
    return str_contains($target, '/') ? $target : rtrim($this->dir, '/') . '/' . $target;
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    return new Facts(
      Operation::Export,
      Location::detect($this->variables->all()),
      mark: $this->sanitize ? Mark::Sanitized : Mark::Raw,
      isMarkNamed: isset($this->settings->findGiven($this->input)['VORTEX_DB_EXPORT_SANITIZE']),
      form: $this->form,
      isFormNamed: $this->isFormNamed,
      hasDocker: $this->container->hasDocker(),
      hasData: $this->hasTables(),
    );
  }

  /**
   * Checks whether the site's database has any tables.
   *
   * @return bool
   *   TRUE if it has.
   */
  protected function hasTables(): bool {
    return trim($this->drushQuietly('sql:query', 'SHOW TABLES')) !== '';
  }

  /**
   * {@inheritdoc}
   */
  protected function correct(Decision $decision): string {
    $this->form = Form::Dump;

    return $this->formatProgram() . ' export db dump' . ($this->input->getOption('sanitized') === TRUE ? ' --sanitized' : '');
  }

  /**
   * {@inheritdoc}
   */
  protected function getCopy(): string {
    // A new name has the time in it.
    return $this->target !== NULL ? $this->path : sprintf('a new %s copy in %s', $this->sanitize ? 'sanitized' : 'raw', $this->dir);
  }

  /**
   * {@inheritdoc}
   */
  protected function explain(Decision $decision): string {
    return $decision->reason === Reason::NoData ? 'The site has no database to export.' : parent::explain($decision);
  }

  /**
   * {@inheritdoc}
   */
  protected function describe(Decision $decision, Facts $facts): array {
    return parent::describe($decision, $facts) + ['Copy' => $this->path];
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $copy = new Copy(Dataset::Db, EnvironmentName::detect($this->variables->all())->name, $this->sanitize, new \DateTimeImmutable(), 'sql');
    $this->path = $this->resolve($this->target ?? (string) $copy);
    $this->scriptPath = $this->path;

    $contract = new Contract(
      $this->path . ' is complete, and a copy has the time in its name as its file date',
      fn(): bool => $this->isExported($copy),
      ['VORTEX_STEP_FILE' => fn(): string => $this->scriptPath],
      fn(\Closure $run) => $this->save(fn(string $path) => $this->runForPath($run, $path)),
    );

    $description = sprintf('Export the %s database to %s', $this->sanitize ? 'sanitized' : 'raw', $this->path);
    $this->step('export-db', $description, fn() => $this->save($this->export(...)), changes: 'the copies on this machine', contract: $contract);

    $days = $this->keepDays;

    if ($days !== NULL) {
      $this->step('remove-old-copies', sprintf('Remove sanitized exports older than %d days, but not the newest one', $days), fn() => $this->removeOldCopies($days), changes: 'the copies on this machine');
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function runSteps(): void {
    parent::runSteps();

    $copy = $this->target ?? basename($this->path);
    // Quotes are left out where the shell does not need them.
    $argument = preg_match('/^[\w.\/@:+-]+$/D', $copy) === 1 ? $copy : escapeshellarg($copy);

    $this->output->writeln([
      OutputFormatter::escape('Copy: ' . $this->path),
      OutputFormatter::escape('To restore it: ' . $this->formatProgram() . ' import db dump ' . $argument),
    ]);
  }

  /**
   * Saves the copy, and leaves nothing behind when it is not complete.
   *
   * @param \Closure $write
   *   Writes the dump to the path that it receives.
   */
  protected function save(\Closure $write): void {
    CopyWriter::saveExport($this->path, function (string $path) use ($write): void {
      if (!$this->sanitize) {
        $this->createPrivateFile($path);
      }

      $write($path);
    });
  }

  /**
   * Creates an empty file that only its owner can read.
   *
   * @param string $path
   *   The path.
   */
  protected function createPrivateFile(string $path): void {
    // A later chmod() would not close a file that was opened before it.
    $umask = umask(0077);

    try {
      if (!@touch($path)) {
        throw new \RuntimeException(sprintf('Unable to write to %s.', dirname($path)));
      }
    }
    finally {
      umask($umask);
    }
  }

  /**
   * Runs the script that replaces the export with a temporary path to write to.
   *
   * @param \Closure $run
   *   Runs the script.
   * @param string $path
   *   The temporary path.
   */
  protected function runForPath(\Closure $run, string $path): void {
    $this->scriptPath = $path;

    try {
      $run();
    }
    finally {
      $this->scriptPath = $this->path;
    }
  }

  /**
   * Writes the dump.
   *
   * The data arrives through the standard output, because a file that a tool
   * writes in the container is not always on this machine.
   *
   * @param string $path
   *   Path to write to.
   */
  protected function export(string $path): void {
    $command = $this->sanitize ? $this->getSanitizerCommand() : $this->getDumpCommand();
    $file = @fopen($path, 'wb');

    if ($file === FALSE) {
      throw new \RuntimeException(sprintf('Unable to write to %s.', dirname($path)));
    }

    try {
      $process = $this->streamProcess($command, $this->variables->all(), static function (string $data) use ($file, $path): void {
        if (@fwrite($file, $data) !== strlen($data)) {
          // @codeCoverageIgnoreStart
          throw new \RuntimeException(sprintf('Unable to write to %s. The disk can be full.', dirname($path)));
          // @codeCoverageIgnoreEnd
        }
      });
    }
    finally {
      fclose($file);
    }

    if (!$process->isSuccessful()) {
      throw new \RuntimeException(sprintf('%s failed with exit code %d. No copy was saved.', $this->sanitize ? 'sanitizer' : 'Drush command "sql:dump"', $process->getExitCode()));
    }
  }

  /**
   * Gets the command that writes a sanitized dump to the standard output.
   *
   * @return list<string>
   *   The command and its arguments.
   */
  protected function getSanitizerCommand(): array {
    $command = [$this->installSanitizer(), 'export', 'db', '--profile=site', '--exclude-tables=' . LoadedCopy::TABLE];

    // An empty option is an error.
    if ($this->structureTables !== []) {
      $command[] = '--structure-tables=' . implode(',', $this->structureTables);
    }

    return $this->container->wrap($command);
  }

  /**
   * Gets the command that writes a raw dump to the standard output.
   *
   * @return list<string>
   *   The command and its arguments.
   */
  protected function getDumpCommand(): array {
    return $this->getDrushCommand('sql:dump', '--skip-tables-key=common', '--skip-tables-list=' . LoadedCopy::TABLE, '--structure-tables-list=' . implode(',', $this->structureTables));
  }

  /**
   * Checks that the dump is complete and counts as an export.
   *
   * @param \DrevOps\VortexTooling\Copy $copy
   *   A copy with the mark that the dump has to have.
   *
   * @return bool
   *   TRUE if it does. A dump that is not complete throws.
   */
  protected function isExported(Copy $copy): bool {
    CopyWriter::check($this->path, (string) $copy);

    $name = basename($this->path);

    return !Copy::parse($name) instanceof Copy || Copy::isExport($name, (int) filemtime($this->path));
  }

  /**
   * Removes the sanitized exports that are too old.
   *
   * @param int $days
   *   The age to keep, in days.
   */
  protected function removeOldCopies(int $days): void {
    foreach (Copy::findOldExports($this->dir, Dataset::Db, new \DateTimeImmutable('@' . (time() - $days * 86400))) as $copy) {
      $path = $this->resolve((string) $copy);

      if (!@unlink($path)) {
        throw new \RuntimeException(sprintf('Unable to remove %s.', $path));
      }

      $this->output->writeln('       ' . OutputFormatter::escape('Removed ' . $path));
    }
  }

}
