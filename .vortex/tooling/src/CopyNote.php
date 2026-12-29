<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Mark;

/**
 * A note that says whether a copy that Acquia makes has to be sanitized.
 *
 * It is a JSON file in the copies directory of the environment that gets the
 * copy, with the keys 'mark', 'environment' and 'expires'. A copy of the files
 * leaves that directory out, and a note counts only in the environment that it
 * names. Without a valid note, a copy has to be sanitized.
 */
class CopyNote {

  /**
   * Seconds that a note is valid. It has to outlive the longest copy.
   */
  const LIFETIME = 10800;

  /**
   * Absolute path of the note.
   */
  public readonly string $path;

  /**
   * Constructs the note.
   *
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The data that is copied.
   * @param \DrevOps\VortexTooling\Variables $variables
   *   The variables of the environment.
   */
  public function __construct(Dataset $dataset, Variables $variables) {
    // VORTEX_DB_DIR can name a directory that is read-only on Acquia.
    $this->path = sprintf('%s/%s.copy-note.json', Copy::getAcquiaDir($variables), strtolower($dataset->value));
  }

  /**
   * Creates the note of a dataset that a hook or another machine named.
   *
   * @param mixed $name
   *   The name, 'db' or 'files'.
   *
   * @return self
   *   The note in the environment that this process runs in.
   */
  public static function createHere(mixed $name): self {
    $dataset = is_string($name) ? Dataset::tryFrom(strtoupper($name)) : NULL;

    if ($dataset !== Dataset::Db && $dataset !== Dataset::Files) {
      throw new \UnexpectedValueException('The dataset must be db or files.');
    }

    return new self($dataset, Variables::load((string) getcwd()));
  }

  /**
   * Writes the note, and replaces an earlier one.
   *
   * @param \DrevOps\VortexTooling\Decision\Mark $mark
   *   What the copy has to be in the end.
   * @param string $environment
   *   The hosting's name of the environment that gets the copy.
   */
  public function write(Mark $mark, string $environment): void {
    $dir = dirname($this->path);

    if (!is_dir($dir) && !@mkdir($dir, 0755, TRUE) && !is_dir($dir)) {
      throw new \RuntimeException(sprintf('Unable to create the directory %s.', $dir));
    }

    $temporary = sprintf('%s.%s.tmp', $this->path, bin2hex(random_bytes(4)));
    CopyWriter::createPrivateFile($temporary);
    $content = json_encode(['mark' => $mark->value, 'environment' => $environment, 'expires' => time() + self::LIFETIME], JSON_THROW_ON_ERROR) . "\n";

    if (@file_put_contents($temporary, $content) !== strlen($content) || !@rename($temporary, $this->path)) {
      @unlink($temporary);

      throw new \RuntimeException(sprintf('Unable to write %s.', $this->path));
    }
  }

  /**
   * Finds what a copy has to be in the end.
   *
   * @param \DrevOps\VortexTooling\Decision\Decision $decision
   *   The decision about the command that asks for the copy.
   * @param \DrevOps\VortexTooling\Decision\Facts $facts
   *   The facts of the decision.
   *
   * @return \DrevOps\VortexTooling\Decision\Mark
   *   The mark. Production is never sanitized.
   */
  public static function findMark(Decision $decision, Facts $facts): Mark {
    return $facts->location === Location::Production || $decision->data === Mark::Raw ? Mark::Raw : Mark::Sanitized;
  }

  /**
   * Reads the note.
   *
   * @param string $environment
   *   The hosting's name of the environment that gets the copy.
   *
   * @return \DrevOps\VortexTooling\Decision\Mark|null
   *   The mark, or NULL if there is no valid note for the environment.
   */
  public function read(string $environment): ?Mark {
    $data = $this->exists() ? json_decode((string) file_get_contents($this->path), TRUE) : NULL;

    if (!is_array($data) || ($data['environment'] ?? NULL) !== $environment || !is_int($data['expires'] ?? NULL) || $data['expires'] <= time()) {
      return NULL;
    }

    return is_string($data['mark'] ?? NULL) ? Mark::tryFrom($data['mark']) : NULL;
  }

  /**
   * Checks whether the note is there.
   *
   * @return bool
   *   TRUE if it is.
   *
   * @phpstan-impure
   */
  public function exists(): bool {
    clearstatcache(TRUE, $this->path);

    return is_file($this->path);
  }

  /**
   * Removes the note, if there is one.
   */
  public function remove(): void {
    if ($this->exists() && !@unlink($this->path)) {
      throw new \RuntimeException(sprintf('Unable to remove %s.', $this->path));
    }
  }

}
