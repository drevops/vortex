<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Prompts\Handlers;

use DrevOps\VortexInstaller\Utils\Env;
use DrevOps\VortexInstaller\Utils\File;
use DrevOps\VortexInstaller\Utils\JsonManipulator;
use DrevOps\VortexInstaller\Utils\Validator;

class Webroot extends AbstractHandler {

  const WEB = 'web';

  const DOCROOT = 'docroot';

  /**
   * {@inheritdoc}
   */
  public static function processWeight(): int {
    return 20;
  }

  /**
   * {@inheritdoc}
   */
  public function addedAfter(): string {
    return '1.15.0';
  }

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'Custom web root directory';
  }

  /**
   * {@inheritdoc}
   */
  public function hint(array $responses): ?string {
    return 'Custom directory where the web server serves the site.';
  }

  /**
   * {@inheritdoc}
   */
  public function placeholder(array $responses): ?string {
    return 'E.g. ' . implode(', ', [self::WEB, self::DOCROOT]);
  }

  /**
   * {@inheritdoc}
   */
  public function isRequired(): bool {
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function default(array $responses): null|string|bool|array {
    if (isset($responses[HostingProvider::id()])) {
      return match ($responses[HostingProvider::id()]) {
        HostingProvider::ACQUIA => self::DOCROOT,
        HostingProvider::LAGOON => self::WEB,
        default => self::WEB,
      };
    }

    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function discover(): null|string|bool|array {
    $v = Env::getFromDotenv('WEBROOT', $this->destinationDir);

    if (!empty($v)) {
      return $v;
    }

    $v = JsonManipulator::fromFile($this->destinationDir . '/composer.json')?->getProperty('extra.drupal-scaffold.locations.web-root');
    if (!empty($v)) {
      try {
        $v = File::toRelative($v, $this->destinationDir);
      }
      catch (\Exception) {
        $v = NULL;
      }
    }

    if (!empty($v)) {
      return $v;
    }

    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function validate(): ?callable {
    return fn($v): ?string => Validator::isDirname($v) ? NULL : 'Please enter a valid webroot name: only lowercase letters, numbers, and underscores are allowed.';
  }

  /**
   * {@inheritdoc}
   */
  public function transform(): ?callable {
    return fn(string $v): string => rtrim($v, '/');
  }

  /**
   * {@inheritdoc}
   */
  public function resolvedValue(array $responses): null|string|bool|array {
    $discovered = $this->discover();

    if ($discovered !== NULL) {
      return $discovered;
    }

    if (($responses[HostingProvider::id()] ?? '') === HostingProvider::ACQUIA) {
      return self::DOCROOT;
    }

    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function resolvedMessage(array $responses, mixed $resolved): ?string {
    if (is_string($resolved)) {
      return sprintf('Web root will be set to "%s".', $resolved);
    }

    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function process(): void {
    $v = $this->getResponseAsString();
    $t = $this->tmpDir;
    $webroot = self::WEB;

    if ($v === $webroot) {
      return;
    }

    // The value names the directory the web root is renamed to, so a path
    // would move it outside the staging directory.
    if (!Validator::isDirname($v)) {
      throw new \RuntimeException(sprintf('Invalid web root "%s": expected a single directory name.', $v));
    }

    File::replaceContentAsync([
      sprintf('%s/', $webroot) => $v . '/',
      sprintf('%s\/', $webroot) => $v . '\/',
      sprintf(': %s', $webroot) => ': ' . $v,
      sprintf('!%s', $webroot) => '!' . $v,
      sprintf('/\/%s\//', $webroot) => '/' . $v . '/',
      sprintf('/\'\/%s\'/', $webroot) => "'/" . $v . "'",
      sprintf("=> '%s'", $webroot) => "=> '" . $v . "'",
    ]);

    File::replaceContentAsync(fn(string $content): string => preg_replace('/=' . preg_quote($webroot, '/') . '\b/', '=' . $v, $content) ?? $content);

    File::rename($t . '/' . $webroot, $t . '/' . $v);
  }

}
