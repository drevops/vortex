<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

use DrevOps\EnvironmentDetector\Environment;
use DrevOps\EnvironmentDetector\Platforms\Acquia;
use DrevOps\EnvironmentDetector\Platforms\Lagoon;

/**
 * A copy of a database or of files, described by its name.
 *
 * The name is '<dataset>.<from>.<sanitized|raw>.<UTC time>[.<extension>]', such
 * as 'db.prod.sanitized.20261225-020000.sql'. A file with any other name
 * counts as raw, and is never picked.
 *
 * The file date of an export is the time in its name, and the file date of a
 * pulled copy is the time of the pull. Comparing the 2 finds the exports.
 */
class Copy implements \Stringable {

  /**
   * Format of the time in a name.
   */
  const TIME_FORMAT = 'Ymd-His';

  /**
   * Pattern of a name.
   */
  const PATTERN = '/^(?<dataset>(?:db|files)2?)\.(?<from>[A-Za-z0-9._-]+)\.(?<mark>sanitized|raw)\.(?<time>\d{8}-\d{6})(?:\.(?<extension>sql|tar\.gz))?$/D';

  /**
   * Directory that has the shared storage of every environment on Acquia.
   */
  protected static string $acquiaStorage = '/mnt/gfs';

  /**
   * The environment or the origin that the data came from.
   */
  public readonly string $from;

  /**
   * The time when the copy was taken, in UTC.
   */
  public readonly \DateTimeImmutable $time;

  /**
   * Constructs a copy.
   *
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset.
   * @param string $from
   *   The environment or the origin. Characters that a name cannot have, such
   *   as the slash of a branch, become hyphens.
   * @param bool $sanitized
   *   Whether the data is sanitized.
   * @param \DateTimeInterface $time
   *   The time when the copy was taken.
   * @param string $extension
   *   The extension without the leading dot. Empty for a directory.
   */
  public function __construct(
    public readonly Dataset $dataset,
    string $from,
    public readonly bool $sanitized,
    \DateTimeInterface $time,
    public readonly string $extension = '',
  ) {
    $this->from = (string) preg_replace('/[^A-Za-z0-9._-]/', '-', $from);
    $this->time = \DateTimeImmutable::createFromInterface($time)->setTimezone(new \DateTimeZone('UTC'));

    if (preg_match(self::PATTERN, (string) $this) !== 1) {
      throw new \InvalidArgumentException(sprintf('"%s" is not a valid name for a copy.', $this));
    }
  }

  /**
   * Gets the name.
   */
  public function __toString(): string {
    $name = sprintf('%s.%s.%s.%s', strtolower($this->dataset->value), $this->from, $this->sanitized ? 'sanitized' : 'raw', $this->time->format(self::TIME_FORMAT));

    return $this->extension === '' ? $name : $name . '.' . $this->extension;
  }

  /**
   * Reads a name.
   *
   * @param string $name
   *   The name of a file or a directory, without a path.
   *
   * @return self|null
   *   The copy, or NULL if a copy cannot have this name.
   */
  public static function parse(string $name): ?self {
    if (preg_match(self::PATTERN, $name, $matches) !== 1) {
      return NULL;
    }

    $time = \DateTimeImmutable::createFromFormat('!' . self::TIME_FORMAT, $matches['time'], new \DateTimeZone('UTC'));

    // PHP turns a date that does not exist, such as 30 February, into another.
    if (!$time instanceof \DateTimeImmutable || $time->format(self::TIME_FORMAT) !== $matches['time']) {
      return NULL;
    }

    return new self(Dataset::from(strtoupper($matches['dataset'])), $matches['from'], $matches['mark'] === 'sanitized', $time, $matches['extension'] ?? '');
  }

  /**
   * Reads the tag of an image.
   *
   * @param string|null $tag
   *   The tag, or NULL if the image has none.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset of the image.
   *
   * @return self|null
   *   The copy, or NULL if the tag is not the name of one.
   */
  public static function parseTag(?string $tag, Dataset $dataset = Dataset::Db): ?self {
    $copy = self::parse(strtolower($dataset->value) . '.' . $tag);

    return $copy?->extension === '' ? $copy : NULL;
  }

  /**
   * Gets the tag of the copy's image: the name without the dataset.
   *
   * @return string
   *   The tag, such as 'prod.sanitized.20261225-020000'.
   */
  public function toTag(): string {
    return substr((string) $this->asImage(), strlen($this->dataset->value) + 1);
  }

  /**
   * Gets the same copy in the form of an image, which has no extension.
   *
   * @return self
   *   The copy.
   */
  public function asImage(): self {
    return new self($this->dataset, $this->from, $this->sanitized, $this->time);
  }

  /**
   * Gets the same copy with the 'sanitized' mark.
   *
   * @return self
   *   The copy.
   */
  public function asSanitized(): self {
    return new self($this->dataset, $this->from, TRUE, $this->time, $this->extension);
  }

  /**
   * Checks whether the data came from an origin, outside the project.
   *
   * @return bool
   *   TRUE if it did, FALSE if it came from an environment.
   */
  public function isFromOrigin(): bool {
    return preg_match('/^origin\d*$/D', $this->from) === 1;
  }

  /**
   * Finds the copy with the latest time in its name.
   *
   * @param iterable<string> $names
   *   The names, such as those in a depot. Names that are not of copies are
   *   left out.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset.
   * @param bool $sanitized
   *   The mark that the copy has to have.
   *
   * @return self|null
   *   The copy, or NULL if there is none.
   */
  public static function findNewest(iterable $names, Dataset $dataset, bool $sanitized): ?self {
    $newest = NULL;

    foreach ($names as $name) {
      $copy = self::parse($name);

      if (!$copy instanceof self || $copy->dataset !== $dataset || $copy->sanitized !== $sanitized) {
        continue;
      }

      if (!$newest instanceof self || [$copy->time, (string) $copy] > [$newest->time, (string) $newest]) {
        $newest = $copy;
      }
    }

    return $newest;
  }

  /**
   * Finds the copy to push: exported here, or pulled from an origin.
   *
   * @param string $dir
   *   The directory with the copies.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset.
   * @param bool $sanitized
   *   The mark that the copy has to have.
   *
   * @return self|null
   *   The copy with the latest time in its name, or NULL if there is none.
   */
  public static function findForPush(string $dir, Dataset $dataset, bool $sanitized): ?self {
    $copies = array_filter(self::readDir($dir, $dataset), static fn(int $date, string $name): bool => self::isExport($name, $date) || self::parse($name)?->isFromOrigin(), ARRAY_FILTER_USE_BOTH);

    return self::findNewest(array_keys($copies), $dataset, $sanitized);
  }

  /**
   * Finds the newest copy that was exported here, and never a pulled one.
   *
   * @param string $dir
   *   The directory with the copies.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset.
   * @param bool $sanitized
   *   The mark that the copy has to have.
   *
   * @return self|null
   *   The copy with the latest time in its name, or NULL if there is none.
   */
  public static function findNewestExport(string $dir, Dataset $dataset, bool $sanitized): ?self {
    return self::findNewest(self::findExports($dir, $dataset), $dataset, $sanitized);
  }

  /**
   * Finds the copies that were exported here.
   *
   * @param string $dir
   *   The directory with the copies.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset.
   *
   * @return list<string>
   *   The names.
   */
  protected static function findExports(string $dir, Dataset $dataset): array {
    return array_keys(array_filter(self::readDir($dir, $dataset), static fn(int $date, string $name): bool => self::isExport($name, $date), ARRAY_FILTER_USE_BOTH));
  }

  /**
   * Finds the copy that was pulled last, and never an export.
   *
   * @param string $dir
   *   The directory with the copies.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset.
   *
   * @return self|null
   *   The copy, sanitized or raw, or NULL if there is none.
   */
  public static function findPulledLast(string $dir, Dataset $dataset): ?self {
    $last = NULL;
    $last_date = 0;

    foreach (self::readDir($dir, $dataset) as $name => $date) {
      if (self::isExport($name, $date)) {
        continue;
      }

      $copy = self::parse($name);

      if (!$last instanceof self || [$date, $copy?->time] > [$last_date, $last->time]) {
        $last = $copy;
        $last_date = $date;
      }
    }

    return $last;
  }

  /**
   * Finds the sanitized exports that are old enough to remove.
   *
   * @param string $dir
   *   The directory with the copies.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset.
   * @param \DateTimeInterface $before
   *   The time that the names of the exports have to be earlier than.
   *
   * @return list<self>
   *   The copies. Never the newest sanitized export, a raw or a pulled copy.
   */
  public static function findOldExports(string $dir, Dataset $dataset, \DateTimeInterface $before): array {
    return array_values(array_filter(self::findOld(self::findExports($dir, $dataset), $dataset, $before), static fn(self $copy): bool => $copy->sanitized));
  }

  /**
   * Finds the copies that are old enough to remove.
   *
   * @param list<string> $names
   *   The names, such as those in a depot. Names that are not of copies are
   *   left out.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset.
   * @param \DateTimeInterface $before
   *   The time that the names have to be earlier than.
   *
   * @return list<self>
   *   The copies. Never the newest sanitized or the newest raw one.
   */
  public static function findOld(array $names, Dataset $dataset, \DateTimeInterface $before): array {
    $newest = [(string) self::findNewest($names, $dataset, TRUE), (string) self::findNewest($names, $dataset, FALSE)];
    $old = [];

    foreach (array_diff($names, $newest) as $name) {
      $copy = self::parse($name);

      if ($copy?->dataset === $dataset && $copy->time < $before) {
        $old[] = $copy;
      }
    }

    return $old;
  }

  /**
   * Finds the path of a copy that a person named.
   *
   * @param \DrevOps\VortexTooling\Variables $variables
   *   The variables.
   * @param string $name
   *   A name in the directory with the copies, or a path with a slash.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset.
   *
   * @return string
   *   The path.
   */
  public static function findPath(Variables $variables, string $name, Dataset $dataset = Dataset::Db): string {
    return str_contains($name, '/') ? $name : rtrim(self::getDir($variables, $dataset), '/') . '/' . $name;
  }

  /**
   * Gets the directory that keeps the copies.
   *
   * @param \DrevOps\VortexTooling\Variables $variables
   *   The variables.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset. Copies of files are kept with those of their database.
   *
   * @return string
   *   The directory. A relative one starts at the project's root directory.
   */
  public static function getDir(Variables $variables, Dataset $dataset = Dataset::Db): string {
    $name = $dataset->getCopiesVariable();
    $dir = $variables->get($name)?->value;

    if ($dir === '') {
      throw new \UnexpectedValueException(sprintf('%s is empty. Set it to the directory that keeps the copies.', $name));
    }

    return $dir === NULL ? self::getDefaultDir($variables) : (rtrim($dir, '/') ?: '/');
  }

  /**
   * Gets the directory that keeps the copies when no setting names one.
   *
   * @param \DrevOps\VortexTooling\Variables $variables
   *   The variables.
   *
   * @return string
   *   The directory. A relative one starts at the project's root directory.
   */
  public static function getDefaultDir(Variables $variables): string {
    $platform = Environment::getActivePlatform();

    if ($platform instanceof Acquia) {
      return self::getAcquiaDir($variables);
    }

    if (!$platform instanceof Lagoon) {
      return './.data';
    }

    // The files directories outlive a deployment, and Drupal resolves a
    // relative one from the web root.
    $private = rtrim(($variables->get('DRUPAL_PRIVATE_FILES')->value ?? '') ?: 'sites/default/files/private', '/');

    if (!str_starts_with($private, '/')) {
      $private = './' . (($variables->get('WEBROOT')->value ?? '') ?: 'web') . '/' . $private;
    }

    return $private . '/copies';
  }

  /**
   * Gets the directory for copies that an environment on Acquia has.
   *
   * It outlives a deployment, and a copy of the files between environments
   * leaves it out.
   *
   * @param \DrevOps\VortexTooling\Variables $variables
   *   The variables of the environment.
   *
   * @return string
   *   The absolute path. The directory can be missing.
   */
  public static function getAcquiaDir(Variables $variables): string {
    $group = $variables->get('AH_SITE_GROUP')->value ?? '';
    $environment = $variables->get('AH_SITE_ENVIRONMENT')->value ?? '';

    if ($group === '' || $environment === '') {
      throw new \UnexpectedValueException('AH_SITE_GROUP and AH_SITE_ENVIRONMENT have to name the environment on Acquia, to find the directory for its copies.');
    }

    return sprintf('%s/%s.%s/nobackup/copies', self::$acquiaStorage, $group, $environment);
  }

  /**
   * Checks whether a copy was exported on this machine.
   *
   * @param string $name
   *   The name of the copy.
   * @param int $date
   *   The date of its file, as a Unix timestamp.
   *
   * @return bool
   *   TRUE if it was exported here, FALSE if it was pulled.
   */
  public static function isExport(string $name, int $date): bool {
    return self::parse($name)?->time->getTimestamp() === $date;
  }

  /**
   * Reads the copies of a dataset from a directory.
   *
   * @param string $dir
   *   The directory.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset.
   *
   * @return array<string, int>
   *   File dates as Unix timestamps, keyed by name. Databases are dumps, and
   *   files are directories.
   */
  protected static function readDir(string $dir, Dataset $dataset): array {
    clearstatcache();

    $is_database = $dataset->isDatabase();
    $dates = [];

    foreach (is_dir($dir) ? scandir($dir) ?: [] : [] as $name) {
      $copy = self::parse($name);
      $path = $dir . '/' . $name;

      if ($copy?->dataset !== $dataset || $copy->extension !== ($is_database ? 'sql' : '') || !($is_database ? is_file($path) : is_dir($path))) {
        continue;
      }

      $dates[$name] = (int) filemtime($path);
    }

    return $dates;
  }

}
