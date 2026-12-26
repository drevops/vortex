<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Contract;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Mark;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Decision\Reason;
use DrevOps\VortexTooling\LoadedCopy;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;

/**
 * Loads a copy into the site, and nothing else.
 */
#[AsCommand('import db', "Load a copy into the site's database, and nothing else")]
class ImportDbCommand extends VortexCommand {

  use DumpLoaderTrait;

  /**
   * Name that a person types to replace Production's database.
   */
  const PRODUCTION = 'prod';

  /**
   * Whether the dump was given on the command line.
   */
  protected bool $isNamed = FALSE;

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    parent::configure();

    $this->addArgument('form', InputArgument::OPTIONAL, 'The form of the copy: dump. It can be left out');
    $this->addArgument('copy', InputArgument::OPTIONAL, 'A name in VORTEX_DB_DIR, or a path with a slash in it. The copy that was pulled last by default');
  }

  /**
   * {@inheritdoc}
   */
  protected function startup(): array {
    $problems = parent::startup();

    try {
      $name = $this->findName();
      $this->isNamed = $name !== NULL;
      $this->path = $this->findPath($name);

      if ($this->path !== '') {
        $this->checkDump();
      }
    }
    catch (\RuntimeException $exception) {
      $problems[] = $exception->getMessage();
    }

    return $problems;
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    $location = Location::detect($this->variables->all());
    $is_production = $location === Location::Production;

    return new Facts(
      Operation::Import,
      $location,
      mark: Mark::Raw,
      copy: match (TRUE) {
        $this->path === '' => NULL,
        (bool) Copy::parse(basename($this->path))?->sanitized => Mark::Sanitized,
        default => Mark::Raw,
      },
      isCopyNamed: $this->isNamed,
      // Only Production's database is protected, so no other one is read.
      hasData: $is_production && $this->hasTables(),
      environment: $is_production ? self::PRODUCTION : '',
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function getCopy(): string {
    return $this->path;
  }

  /**
   * {@inheritdoc}
   */
  protected function explain(Decision $decision): string {
    if ($decision->reason === Reason::NoCopy) {
      return sprintf('There is no pulled copy in %s. Name the file to load.', Copy::getDir($this->variables));
    }

    return parent::explain($decision);
  }

  /**
   * {@inheritdoc}
   */
  protected function describe(Decision $decision, Facts $facts): array {
    $details = parent::describe($decision, $facts);
    $copy = Copy::parse(basename($this->path));

    if ($copy instanceof Copy) {
      $details['Data'] = sprintf('from %s, %s, taken %s UTC', $copy->from, $copy->sanitized ? 'sanitized' : 'raw', $copy->time->format('j M Y H:i'));
    }

    return ['Command' => $details['Command'], 'Copy' => $this->path] + $details;
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $name = basename($this->path);
    $loaded = new LoadedCopy($this->drushQuietly(...));

    $this->step(
      'load-db',
      'Drop the tables and load ' . $name,
      $this->load(...),
      changes: 'the database',
      contract: new Contract('the database has tables', $this->hasTables(...), ['VORTEX_STEP_FILE' => $this->path]),
    );

    $this->step(
      'remember-copy',
      "Write the copy's name into the database",
      fn() => $loaded->remember($name),
      changes: 'the database',
      contract: new Contract(sprintf('the table %s has the name %s', LoadedCopy::TABLE, $name), fn(): bool => $loaded->recall() === $name, ['VORTEX_STEP_COPY' => $name]),
    );
  }

  /**
   * Finds the copy that was given on the command line.
   *
   * @return string|null
   *   The name or the path, or NULL if none was given.
   */
  protected function findName(): ?string {
    $arguments = array_values(array_filter([$this->input->getArgument('form'), $this->input->getArgument('copy')], is_string(...)));

    if (($arguments[0] ?? '') === 'image') {
      throw new \RuntimeException('Only a dump can be loaded, not a database image.');
    }

    if (($arguments[0] ?? '') === 'dump') {
      array_shift($arguments);
    }

    if (count($arguments) > 1) {
      throw new \RuntimeException(sprintf('Only 1 copy can be loaded, but 2 were given: %s.', implode(' and ', $arguments)));
    }

    if (($arguments[0] ?? NULL) === '') {
      throw new \RuntimeException('The name of the copy is empty.');
    }

    return $arguments[0] ?? NULL;
  }

  /**
   * Finds the dump to load.
   *
   * @param string|null $name
   *   The name or the path that was given, or NULL for the copy that was
   *   pulled last.
   *
   * @return string
   *   The path. Empty if nothing was given and nothing was pulled.
   */
  protected function findPath(?string $name): string {
    $name ??= (string) Copy::findPulledLast(Copy::getDir($this->variables), Dataset::Db);

    return $name === '' ? '' : Copy::findPath($this->variables, $name);
  }

}
