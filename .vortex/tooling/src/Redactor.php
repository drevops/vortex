<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * Hides secrets in values that are printed.
 */
class Redactor {

  /**
   * Text printed in place of a secret.
   */
  const REPLACEMENT = '[redacted]';

  /**
   * Checks whether a variable holds a secret, by its name.
   *
   * @param string $name
   *   The variable name.
   *
   * @return bool
   *   TRUE if the name is one of a secret.
   */
  public static function isSecretName(string $name): bool {
    return preg_match('/PASS|SECRET|TOKEN|KEY|AUTH|CREDENTIAL|WEBHOOK|_USER$|_URL_ADDRESS$|^VORTEX_FETCH_[A-Z0-9_]*_URL$/', $name) === 1;
  }

  /**
   * Hides the credentials of every URL in a value.
   *
   * @param string $value
   *   The value.
   *
   * @return string
   *   The value with the credentials replaced.
   */
  public static function redactUrls(string $value): string {
    return (string) preg_replace('#//[^/?\#\s]*@#', '//' . self::REPLACEMENT . '@', $value);
  }

}
