<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Prompts\Handlers;

use AlexSkrypnyk\Prompty\PromptyStepInterface;
use DrevOps\VortexInstaller\Prompts\PromptType;

/**
 * The interface for the prompt handlers.
 *
 * Each handler is a Prompty flow step: it decides whether it is asked and what
 * its widget shows.
 */
interface HandlerInterface extends PromptyStepInterface {

  /**
   * Reserved dependency key for system-state conditions.
   */
  const DEPENDS_ON_SYSTEM = '_system';

  /**
   * Reserved dependency value for fresh install condition.
   */
  const DEPENDS_ON_FRESH_INSTALL = '_fresh_install';

  /**
   * Origin of an answer supplied with the --prompts option.
   */
  const ORIGIN_GIVEN = 'given';

  /**
   * Origin of an answer read from the prompt's environment variable.
   */
  const ORIGIN_ENVIRONMENT = 'environment';

  /**
   * Origin of an answer read from the destination project.
   */
  const ORIGIN_DISCOVERED = 'discovered';

  /**
   * Origin of an answer that comes from the handler.
   */
  const ORIGIN_DEFAULT = 'default';

  /**
   * The unique identifier of the handler.
   */
  public static function id(): string;

  /**
   * Get the environment variable name for this handler.
   *
   * @return string
   *   The environment variable name in the format VORTEX_INSTALLER_PROMPT_*.
   */
  public static function envName(): string;

  /**
   * Get the position of this handler in the processing chain.
   *
   * Handlers are processed from the lowest weight up, broadly in reverse of
   * the order they are prompted in, so that string replacements process more
   * specific values before more generic ones.
   *
   * @return int
   *   The weight.
   */
  public static function processWeight(): int;

  /**
   * Get the prompt type for this handler.
   *
   * @return \DrevOps\VortexInstaller\Prompts\PromptType
   *   The prompt type enum case.
   */
  public function type(): PromptType;

  /**
   * Get dependency conditions for this handler.
   *
   * Returns an associative array where keys are handler IDs and values are
   * arrays of acceptable values. The handler should only run when the
   * dependency handler's response matches one of the acceptable values.
   *
   * @return array<string, array<mixed>>|null
   *   The dependency conditions, or NULL if no dependencies.
   */
  public function dependsOn(): ?array;

  /**
   * Label for the handler.
   *
   * @return string
   *   The label for the handler.
   */
  public function label(): string;

  /**
   * Optional description for the handler.
   *
   * @param array $responses
   *   Array of collected responses.
   *
   * @return string|null
   *   The description text, or NULL if not applicable.
   */
  public static function description(array $responses): ?string;

  /**
   * Optional hint for the handler.
   *
   * @param array $responses
   *   Array of collected responses.
   *
   * @return string|null
   *   The hint text for the handler, or NULL if none.
   */
  public function hint(array $responses): ?string;

  /**
   * Optional placeholder.
   *
   * @return string|null
   *   The placeholder text for the handler, or NULL if none.
   */
  public function placeholder(array $responses): ?string;

  /**
   * Get whether the handler's value is required.
   *
   * @return bool
   *   TRUE if the handler is required, FALSE otherwise.
   */
  public function isRequired(): bool;

  /**
   * Get the options for select/multiselect handlers.
   *
   * @param array $responses
   *   Array of collected responses.
   *
   * @return array|null
   *   The options array, or null if not applicable.
   */
  public function options(array $responses): ?array;

  /**
   * Check if the handler should run based on collected responses.
   *
   * @param array $responses
   *   Array of collected responses.
   *
   * @return bool
   *   TRUE if the handler should run, FALSE otherwise.
   */
  public function shouldRun(array $responses): bool;

  /**
   * The default value for the handler.
   *
   * @param array $responses
   *   Array of collected responses.
   *
   * @return string|bool|array|null
   *   The default value for the handler.
   */
  public function default(array $responses): null|string|bool|array;

  /**
   * Discover the value from the existing codebase.
   *
   * @return null|string|bool|array
   *   The discovered value, or NULL if it could not be discovered.
   */
  public function discover(): null|string|bool|array;

  /**
   * The validate callback.
   *
   * @return callable|null
   *   The validate callback, or null if none.
   */
  public function validate(): ?callable;

  /**
   * The transform callback.
   *
   * @return callable|null
   *   The transform callback, or null if none.
   */
  public function transform(): ?callable;

  /**
   * Get a resolved value if this handler's value is already determined.
   *
   * If this returns a non-empty value, the caller should use this value
   * instead of prompting the user for input. This allows handlers to
   * encapsulate logic for when values are discovered from the environment,
   * auto-selected based on other responses, or otherwise pre-determined.
   *
   * @param array $responses
   *   Current form responses for context-aware resolution.
   *
   * @return string|bool|array|null
   *   The resolved value if determined, null/empty if user input is needed.
   */
  public function resolvedValue(array $responses): null|string|bool|array;

  /**
   * Get the source of the answer that the prompt gets without being asked.
   *
   * @param array $responses
   *   Array of collected responses.
   *
   * @return string
   *   One of the ORIGIN_* constants.
   */
  public function origin(array $responses): string;

  /**
   * Get a message to display when showing the resolved value.
   *
   * The message is shown when a resolved value is used instead of prompting
   * for input.
   *
   * @param array $responses
   *   Current form responses for context-aware message generation.
   * @param mixed $resolved
   *   The resolved value from resolvedValue().
   *
   * @return string|null
   *   The message to display, or null if no message needed.
   */
  public function resolvedMessage(array $responses, mixed $resolved): ?string;

  /**
   * Check that the handler declares when each of its features was added.
   *
   * @throws \LogicException
   *   When the prompt or one of its options has no valid version.
   */
  public function assertAddedAfter(): void;

  /**
   * Set the answer supplied with the --prompts option.
   *
   * @param string|bool|array|null $override
   *   The supplied answer, which pre-fills the prompt ahead of discovery and
   *   the handler default.
   */
  public function setOverride(null|string|bool|array $override): static;

  /**
   * Set the responses.
   *
   * @param array $responses
   *   The responses.
   */
  public function setResponses(array $responses): static;

  /**
   * Set the webroot directory name.
   *
   * @param string $webroot
   *   The webroot directory name.
   */
  public function setWebroot(string $webroot): static;

  /**
   * Process the discovered value once all the responses are collected.
   */
  public function process(): void;

  /**
   * Actions to perform and messages to print after installation is complete.
   */
  public function postInstall(): ?string;

  /**
   * Actions to perform and messages to print after build is complete.
   *
   * @param string $result
   *   The result of the build operation.
   *
   * @return string|null
   *   The output to display, or NULL if none.
   */
  public function postBuild(string $result): ?string;

}
