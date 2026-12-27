<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * Something that a rule found in the settings.
 */
readonly class Finding {

  /**
   * Constructs a finding.
   *
   * @param \DrevOps\VortexTooling\Rule $rule
   *   The rule.
   * @param string $text
   *   What it found, and how to fix it.
   */
  public function __construct(public Rule $rule, public string $text) {}

  /**
   * Describes the finding in 1 text.
   *
   * @return string
   *   The text, with the name of the rule after it.
   */
  public function describe(): string {
    return sprintf('%s [%s]', $this->text, $this->rule->value);
  }

}
