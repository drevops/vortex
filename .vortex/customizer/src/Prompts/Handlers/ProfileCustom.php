<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Prompts\Handlers;

use DrevOps\VortexCustomizer\Utils\Converter;

class ProfileCustom extends AbstractHandler {

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'Custom profile machine name';
  }

  /**
   * {@inheritdoc}
   */
  public function hint(array $responses): ?string {
    return NULL;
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
    // Get the discovered profile from the Profile handler.
    $profile_handler = new Profile($this->config);
    $profile_handler->setWebroot($this->webroot);
    $discovered = $profile_handler->discoverName();

    // Only return discovered value if it's a custom profile.
    if (!empty($discovered) && !in_array($discovered, [Profile::STANDARD, Profile::MINIMAL, Profile::DEMO_UMAMI], TRUE)) {
      return $discovered;
    }

    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function validate(): ?callable {
    return fn(string $v): ?string => !empty($v) && Converter::machine($v) !== $v && !static::isProfilePath($v) ?
      'Please enter a valid profile name: only lowercase letters, numbers, and underscores are allowed.' : NULL;
  }

  /**
   * Check whether a value is a path to a contrib profile or a recipe.
   *
   * Profile::process() writes a path only to '.env', so a path is limited to
   * characters that keep that line intact.
   */
  public static function isProfilePath(string $value): bool {
    return str_contains($value, '/') && preg_match('#^/?(?:(?:\.{1,2}|[a-z0-9_-]+(?:\.[a-z0-9_-]+)*)/)+[a-z0-9_-]+(?:\.[a-z0-9_-]+)*$#D', $value) === 1;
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
    // This handler doesn't need processing - the Profile handler will handle
    // the final result.
  }

}
