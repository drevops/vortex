<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Prompts;

/**
 * A rejected answer, with the ID of the prompt it belongs to.
 */
class PromptException extends \RuntimeException {

  /**
   * Constructor.
   *
   * @param string|null $prompt
   *   The prompt ID, or NULL when it is not known.
   * @param string $message
   *   The error message.
   * @param \Throwable|null $previous
   *   The exception that rejected the answer.
   */
  public function __construct(
    public readonly ?string $prompt,
    string $message,
    ?\Throwable $previous = NULL,
  ) {
    parent::__construct($message, 0, $previous);
  }

}
