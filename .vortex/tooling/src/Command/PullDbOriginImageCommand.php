<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\DatabaseImage;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\PlaceType;
use DrevOps\VortexTooling\ImageDetails;
use DrevOps\VortexTooling\ImageReference;
use DrevOps\VortexTooling\Remote\Report;
use DrevOps\VortexTooling\SignalGuard;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Makes a sanitized dump from a database image in an origin.
 *
 * The image runs as the spare database. It never gets the name that the site's
 * database container starts from.
 */
#[AsCommand('pull db origin image', 'Make a sanitized dump from an image outside the project')]
class PullDbOriginImageCommand extends PullDbOriginCommand {

  use RegistryImageTrait;

  /**
   * Settings of an image, keyed by the end of the site's variable for each.
   */
  const LOGIN = ['NAME' => 'DATABASE', 'USERNAME' => 'USER', 'PASSWORD' => 'PASSWORD'];

  /**
   * Values of a login that are safe in the client's configuration file.
   *
   * A quote or a line break there could add an option of the client.
   */
  const LOGIN_VALUE = '/^[^\p{C}\'"`\\\\]+$/Du';

  /**
   * The image in the registry, by its digest. NULL before it is found.
   */
  protected ?ImageReference $source = NULL;

  /**
   * {@inheritdoc}
   */
  protected function findPlaceProblems(): array {
    // Hosting never reads the registry, so its settings do not matter there.
    return Location::detect($this->variables->all())->isHosting() ? [] : $this->findRegistryProblems();
  }

  /**
   * {@inheritdoc}
   */
  protected function getPlaceType(): PlaceType {
    return PlaceType::ImageOrigin;
  }

  /**
   * {@inheritdoc}
   */
  protected function findTime(): ?\DateTimeImmutable {
    $latest = DatabaseImage::getDepotImage($this->place);
    $details = $this->createImages()->findRemote($latest, $this->createLogin());

    if (!$details instanceof ImageDetails) {
      throw new \RuntimeException($this->explainMissingImage());
    }

    $this->source = $latest->withDigest($details->id);

    // Reproducible builds give every image the time 0.
    return $details->time?->getTimestamp() > 0 ? $details->time : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function describePlace(): array {
    return parent::describePlace() + ['Image' => (string) $this->source];
  }

  /**
   * {@inheritdoc}
   */
  protected function describeDownload(): string {
    return sprintf('Download the image from %s, and make %s from it in a spare database', $this->getLabel(), $this->copy);
  }

  /**
   * {@inheritdoc}
   */
  protected function download(string $path): void {
    $source = $this->source;

    if (!$source instanceof ImageReference) {
      throw new \LogicException('There is no image to pull.');
    }

    // An image can be large, so a site that does not run stops the pull first.
    $tools = $this->findContainer($this->container::SERVICE);

    SignalGuard::run(function () use ($source, $tools, $path): void {
      $images = $this->createImages();
      $is_kept = $images->find($source) instanceof ImageDetails;

      try {
        $images->pull($source, $this->createLogin());
        $this->sanitizeImage((string) $source, $tools, $this->findImageLogin($source), $path);
      }
      finally {
        if (!$is_kept) {
          $this->removeImage($source);
        }
      }
    });
  }

  /**
   * {@inheritdoc}
   *
   * The server in the image must not control the terminal.
   */
  protected function printOutput(string $data): void {
    parent::printOutput(implode("\n", array_map(Report::clean(...), explode("\n", $data))));
  }

  /**
   * Finds the login of the database in the image.
   *
   * @param \DrevOps\VortexTooling\ImageReference $image
   *   The image on this machine.
   *
   * @return array<string, string>
   *   Values keyed by the variable of the site that they replace.
   */
  protected function findImageLogin(ImageReference $image): array {
    $config = $this->createImages()->findConfig((string) $image);
    $values = [];

    foreach (is_array($config['Env'] ?? NULL) ? array_filter($config['Env'], is_string(...)) : [] as $variable) {
      [$name, $value] = explode('=', $variable, 2) + [1 => ''];
      $values[$name] = $value;
    }

    $login = [];

    foreach (self::LOGIN as $suffix => $setting) {
      // MariaDB's images prefer their own names to the ones of MySQL.
      $value = $values['MARIADB_' . $setting] ?? '';
      $value = $value === '' ? $values['MYSQL_' . $setting] ?? '' : $value;

      // The site's own login is a secret that the image must not get.
      if ($value === '') {
        throw new \RuntimeException(sprintf('The image does not name the login of its database: MARIADB_%1$s or MYSQL_%1$s has to be set in it.', $setting));
      }

      if (preg_match(self::LOGIN_VALUE, $value) !== 1) {
        throw new \RuntimeException(sprintf('The image names a login that cannot be used: %s has a quote, a backslash or a control character.', $setting));
      }

      $login[$this->dataset->loginVariable($suffix)] = $value;
    }

    return $login;
  }

  /**
   * Removes the image with the real data.
   *
   * @param \DrevOps\VortexTooling\ImageReference $image
   *   The image. It does not have to exist.
   */
  protected function removeImage(ImageReference $image): void {
    $process = $this->capture(['docker', 'image', 'rm', (string) $image]);

    if (!$process->isSuccessful() && stripos($process->getErrorOutput(), 'no such image') === FALSE) {
      $this->printError(sprintf('The image was not removed, and it can hold real data. Remove it with "docker image rm %s".', $image));
    }
  }

}
