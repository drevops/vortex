<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Prompts\Handlers;

use DrevOps\VortexInstaller\Utils\Converter;

class ProfileCustom extends AbstractHandler {

  /**
   * {@inheritdoc}
   */
  public static function processWeight(): int {
    return 280;
  }

  /**
   * {@inheritdoc}
   */
  public function addedAfter(): string {
    return '1.30.1';
  }

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'Custom profile machine name';
  }

  /**
   * {@inheritdoc}
   */
  public function placeholder(array $responses): ?string {
    return 'E.g. my_profile';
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
  public function dependsOn(): ?array {
    return [Profile::id() => [Profile::CUSTOM]];
  }

  /**
   * {@inheritdoc}
   */
  public function shouldRun(array $responses): bool {
    return isset($responses[Profile::id()]) && $responses[Profile::id()] === Profile::CUSTOM;
  }

  /**
   * {@inheritdoc}
   */
  public function discover(): null|string|bool|array {
    $profile_handler = new Profile($this->config);
    $profile_handler->setWebroot($this->webroot);
    $discovered = $profile_handler->discoverName();

    if (!empty($discovered) && !in_array($discovered, [Profile::STANDARD, Profile::MINIMAL, Profile::DEMO_UMAMI], TRUE)) {
      return $discovered;
    }

    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function validate(): ?callable {
    return function (string $v): ?string {
      // 'Profile::process()' writes a value with '/' to '.env' as a contrib
      // profile or recipe path and never builds a filesystem path from it.
      if (str_contains($v, '/')) {
        return preg_match('#^[A-Za-z0-9_./-]+$#', $v) ? NULL : 'Please enter a valid profile path: only letters, numbers, underscores, hyphens, dots, and slashes are allowed.';
      }

      return !empty($v) && Converter::machine($v) !== $v ? 'Please enter a valid profile name: only lowercase letters, numbers, and underscores are allowed.' : NULL;
    };
  }

  /**
   * {@inheritdoc}
   */
  public function transform(): ?callable {
    return trim(...);
  }

  /**
   * {@inheritdoc}
   */
  public function process(): void {
    // No processing needed: the Profile handler processes the final value.
  }

}
