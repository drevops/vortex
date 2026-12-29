<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

use DrevOps\VortexTooling\Decision\Location;

/**
 * The image that a dataset's database container starts from.
 *
 * Its variable, such as 'VORTEX_DB_IMAGE', has to name the image of a registry
 * depot. Docker Compose reads the same variable.
 */
class DatabaseImage {

  /**
   * Gets the image from its variable.
   *
   * @param \DrevOps\VortexTooling\Variables $variables
   *   The variables.
   * @param \DrevOps\VortexTooling\Place|null $depot
   *   The registry depot that has to hold the image, or NULL for any.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset.
   *
   * @return \DrevOps\VortexTooling\ImageReference
   *   The image.
   *
   * @throws \UnexpectedValueException
   *   If the variable is empty or names another image.
   */
  public static function get(Variables $variables, ?Place $depot = NULL, Dataset $dataset = Dataset::Db): ImageReference {
    $name = $dataset->variable('IMAGE');
    $value = $variables->get($name)->value ?? '';
    $depots = $depot instanceof Place ? [$depot] : self::findDepots($variables, $dataset);

    if ($depots === []) {
      $missing_registry = (new Places($variables, $dataset))->findMissingRegistry();

      throw new \UnexpectedValueException($missing_registry?->describe() ?? sprintf('%s needs a registry depot. Set %s, or a numbered one, to "registry".', $name, $dataset->variable('DEPOT')));
    }

    $names = array_map(static fn(Place $depot): string => self::getDepotImage($depot)->getName(), $depots);

    if ($value === '') {
      throw new \UnexpectedValueException(sprintf('%s is empty. Set it to "%s".', $name, $names[0]));
    }

    $image = ImageReference::parse($value);

    if (!$image instanceof ImageReference || !in_array($image->getName(), $names, TRUE)) {
      $settings = array_map(static fn(Place $depot): string => sprintf('%s and %s', $depot->settingVariable('HOST'), $depot->settingVariable('REPOSITORY')), $depots);

      throw new \UnexpectedValueException(sprintf('%s is "%s", but %s name "%s".', $name, Redactor::redactUrls($value), implode(', or ', $settings), implode('" or "', $names)));
    }

    if ($image->digest !== NULL && Location::detect($variables->all()) !== Location::Ci) {
      throw new \UnexpectedValueException(sprintf('%s is "%s", but only CI can use a digest. Set it to "%s".', $name, $value, $image->getName()));
    }

    if (($image->tag ?? ImageReference::LATEST) !== ImageReference::LATEST) {
      throw new \UnexpectedValueException(sprintf('%s is "%s", but its tag has to be "latest". Set it to "%s". To run an earlier image, use "vortex import %s image %s".', $name, $value, $image->getName(), $dataset->getName(), $value));
    }

    return $image;
  }

  /**
   * Gets the image of a registry depot, with its 'latest' tag.
   *
   * @param \DrevOps\VortexTooling\Place $depot
   *   The depot.
   *
   * @return \DrevOps\VortexTooling\ImageReference
   *   The image.
   *
   * @throws \UnexpectedValueException
   *   If the settings of the depot do not name an image.
   */
  public static function getDepotImage(Place $depot): ImageReference {
    $value = trim($depot->get('HOST'), '/') . '/' . trim($depot->get('REPOSITORY'), '/');
    $image = ImageReference::parse($value);

    if (!$image instanceof ImageReference || $image->tag !== NULL || $image->digest !== NULL) {
      throw new \UnexpectedValueException(sprintf('%s and %s have to name an image without a tag, but they are "%s".', $depot->settingVariable('HOST'), $depot->settingVariable('REPOSITORY'), Redactor::redactUrls($value)));
    }

    return $image->withTag(ImageReference::LATEST);
  }

  /**
   * Finds the depot that holds an image.
   *
   * @param \DrevOps\VortexTooling\Variables $variables
   *   The variables.
   * @param \DrevOps\VortexTooling\ImageReference $image
   *   The image, with any tag.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset.
   *
   * @return \DrevOps\VortexTooling\Place|null
   *   The depot, or NULL if none does.
   */
  public static function findDepot(Variables $variables, ImageReference $image, Dataset $dataset = Dataset::Db): ?Place {
    foreach (self::findDepots($variables, $dataset) as $depot) {
      if (self::getDepotImage($depot)->getName() === $image->getName()) {
        return $depot;
      }
    }

    return NULL;
  }

  /**
   * Finds the depots of a dataset that are in a registry.
   *
   * @param \DrevOps\VortexTooling\Variables $variables
   *   The variables.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset.
   *
   * @return list<\DrevOps\VortexTooling\Place>
   *   The depots.
   */
  public static function findDepots(Variables $variables, Dataset $dataset = Dataset::Db): array {
    return array_values(array_filter((new Places($variables, $dataset))->getDepots(), static fn(Place $depot): bool => $depot->provider === Provider::Registry));
  }

}
