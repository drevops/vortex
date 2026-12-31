<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Prompts\Handlers;

use Composer\Json\JsonFile;
use DrevOps\VortexInstaller\Prompts\PromptType;
use DrevOps\VortexInstaller\Utils\Config;
use DrevOps\VortexInstaller\Utils\Converter;
use DrevOps\VortexInstaller\Utils\Env;
use DrevOps\VortexInstaller\Utils\File;
use DrevOps\VortexInstaller\Utils\Tui;
use DrevOps\VortexInstaller\Utils\Version;

abstract class AbstractHandler implements HandlerInterface {

  /**
   * The destination directory.
   */
  protected string $destinationDir;

  /**
   * The temporary directory.
   */
  protected string $tmpDir;

  /**
   * The webroot directory.
   */
  protected string $webroot;

  /**
   * The response value for the current handler.
   *
   * @var string|bool|array
   */
  protected null|string|bool|array $response = NULL;

  /**
   * Array of all responses.
   */
  protected array $responses;

  /**
   * The answer supplied with the --prompts option.
   */
  protected null|string|bool|array $override = NULL;

  /**
   * Constructor.
   */
  public function __construct(
    protected Config $config,
  ) {
    $this->destinationDir = $this->config->getDestination();
    $this->tmpDir = $this->config->get(Config::TMP);
  }

  /**
   * {@inheritdoc}
   */
  public static function id(): string {
    $reflector = new \ReflectionClass(static::class);

    $filename = $reflector->getFileName();

    if ($filename === FALSE) {
      throw new \RuntimeException(sprintf('Unable to determine the filename of the handler class "%s".', static::class));
    }

    return Converter::machine(Converter::pascal2snake(str_replace('Handler', '', basename($filename, '.php'))));
  }

  /**
   * Get the last version published before the prompt was added.
   *
   * An update compares it with the project's version, so a feature the project
   * could not have chosen yet gets its default.
   *
   * @return string|array<string, string>
   *   The SemVer version, such as '1.42.0'. For a prompt with a list of
   *   options, the version of each option, keyed by option.
   */
  abstract public function addedAfter(): string|array;

  /**
   * {@inheritdoc}
   */
  public static function envName(): string {
    return Converter::constant('VORTEX_INSTALLER_PROMPT_' . static::id());
  }

  /**
   * {@inheritdoc}
   */
  public function type(): PromptType {
    $options = $this->options([]);

    if (is_array($options)) {
      if (array_is_list($options)) {
        return PromptType::Suggest;
      }

      $default = $this->default([]);

      if (is_array($default)) {
        return PromptType::MultiSelect;
      }

      return PromptType::Select;
    }

    $default = $this->default([]);

    if (is_bool($default)) {
      return PromptType::Confirm;
    }

    return PromptType::Text;
  }

  /**
   * {@inheritdoc}
   */
  public function dependsOn(): ?array {
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public static function description(array $responses): ?string {
    return NULL;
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
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function isRequired(): bool {
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function options(array $responses): ?array {
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function shouldRun(array $responses): bool {
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function default(array $responses): null|string|bool|array {
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function validate(): ?callable {
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function transform(): ?callable {
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function resolvedValue(array $responses): null|string|bool|array {
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function origin(array $responses): string {
    $discovered = $this->discover();

    if (is_string($this->resolvedValue($responses))) {
      return $discovered === NULL ? self::ORIGIN_DEFAULT : self::ORIGIN_DISCOVERED;
    }

    $env = Env::get(static::envName());

    // A blank variable selects nothing in a list, and leaves the other
    // prompts unanswered.
    if (is_string($env) && (trim($env) !== '' || $this->type() === PromptType::MultiSelect)) {
      return self::ORIGIN_ENVIRONMENT;
    }

    if ($this->override !== NULL) {
      return self::ORIGIN_GIVEN;
    }

    if ($discovered === NULL) {
      return self::ORIGIN_DEFAULT;
    }

    // A feature newer than the project is discovered as switched off and gets
    // its default.
    $is_off = $discovered === FALSE || $discovered === [];

    return $is_off && $this->initialValue($responses) !== $discovered ? self::ORIGIN_DEFAULT : self::ORIGIN_DISCOVERED;
  }

  /**
   * {@inheritdoc}
   */
  public function resolvedMessage(array $responses, mixed $resolved): ?string {
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function setOverride(null|string|bool|array $override): static {
    $this->override = $override;

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function key(): string {
    return static::id();
  }

  /**
   * {@inheritdoc}
   */
  public function widget(): string {
    return $this->type()->value;
  }

  /**
   * {@inheritdoc}
   */
  public function condition(array $results): bool {
    return $this->shouldRun($results);
  }

  /**
   * {@inheritdoc}
   */
  public function arguments(array $results): array {
    $type = $this->type();
    $options = $this->options($results);

    $arguments = [
      'label' => $this->label(),
      'help' => $this->hint($results),
      'placeholder' => $this->placeholder($results),
      'transform' => $this->transform(),
      'validate' => $this->validate(),
      'description' => static::description($results),
      'required' => $this->isRequired() ?: NULL,
      'options' => $options,
      'scroll' => is_array($options) ? 10 : NULL,
      // A discovered list keeps the order the project already has it in.
      'order' => $type === PromptType::MultiSelect ? 'default' : NULL,
    ];

    // A value read from the destination answers the step without asking, and
    // may name a profile or theme outside the options.
    $resolved = $this->resolvedValue($results);

    if (is_string($resolved)) {
      $message = $this->resolvedMessage($results, $resolved);

      if ($message) {
        Tui::success($message);
      }

      if (is_array($options) && !array_key_exists($resolved, $options)) {
        $arguments['options'] = $options + [$resolved => $resolved];
      }

      $arguments['discovered'] = $resolved;

      return array_filter($arguments, fn(mixed $value): bool => $value !== NULL);
    }

    $default = $this->override ?? $this->initialValue($results);

    if ($default !== NULL && $default !== '') {
      $arguments['default'] = $default;
    }

    return array_filter($arguments, fn(mixed $value): bool => $value !== NULL);
  }

  /**
   * {@inheritdoc}
   */
  public function assertAddedAfter(): void {
    $versions = $this->addedAfter();
    $options = $this->options([]);

    if (is_array($options) && !array_is_list($options)) {
      $missing = is_array($versions) ? array_diff_key($options, $versions) : $options;

      if ($missing !== []) {
        throw new \LogicException(sprintf('%s::addedAfter() has no version for: %s.', static::class, implode(', ', array_keys($missing))));
      }
    }
    elseif (is_array($versions)) {
      throw new \LogicException(sprintf('%s::addedAfter() must return a single version.', static::class));
    }

    foreach ((array) $versions as $version) {
      if (Version::minor($version) === NULL) {
        throw new \LogicException(sprintf('%s::addedAfter() returns "%s", which is not a release version.', static::class, $version));
      }
    }
  }

  /**
   * Get the value that pre-fills the prompt when no answer was supplied.
   *
   * Discovery reads a feature that is switched off and a feature that did not
   * exist yet the same way, so a feature newer than the project gets its
   * default instead.
   *
   * @param array $responses
   *   Array of collected responses.
   *
   * @return string|bool|array|null
   *   The value, or NULL when there is none.
   */
  protected function initialValue(array $responses): null|string|bool|array {
    $discovered = $this->discover();

    if ($discovered === NULL) {
      return $this->default($responses);
    }

    if ($discovered === FALSE) {
      return $this->isNew($this->addedAfter()) ? $this->default($responses) : FALSE;
    }

    if (!is_array($discovered)) {
      return $discovered;
    }

    $versions = (array) $this->addedAfter();
    $defaults = array_filter((array) $this->default($responses), fn(string $option): bool => $this->isNew($versions[$option]));
    $added = array_diff($defaults, $discovered);

    if ($added === []) {
      return $discovered;
    }

    $value = [...$discovered, ...$added];
    sort($value);

    return $value;
  }

  /**
   * Check whether a feature is newer than the version the project runs.
   *
   * @param string|array $added_after
   *   The last version published before the feature was added.
   *
   * @return bool
   *   TRUE when the feature is newer. FALSE for a fresh install and for a
   *   project whose version is unknown.
   */
  protected function isNew(string|array $added_after): bool {
    return is_string($added_after) && $this->isInstalled() && Version::isNewFeature($added_after, Version::detectProjectRef($this->destinationDir));
  }

  /**
   * {@inheritdoc}
   */
  public function setResponses(array $responses): static {
    $this->responses = $responses;
    $this->setWebroot($responses[Webroot::id()] ?? Webroot::WEB);

    // Shorthand for the current handler's response. Some handlers process
    // empty responses, so checking for the presence of the value is up to the
    // handler's processor.
    $this->response = $this->responses[static::id()] ?? NULL;

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function setWebroot(string $webroot): static {
    $this->webroot = $webroot;

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function postInstall(): ?string {
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function postBuild(string $result): ?string {
    return NULL;
  }

  /**
   * Check that Vortex is installed for this project.
   *
   * @todo Move to another place.
   */
  protected function isInstalled(): bool {
    return $this->config->isVortexProject();
  }

  /**
   * Get response as string, validating it's scalar first.
   *
   * @return string
   *   The response cast to string.
   *
   * @throws \RuntimeException
   *   When response is not scalar.
   */
  protected function getResponseAsString(): string {
    if (!is_scalar($this->response)) {
      throw new \RuntimeException('Invalid response type: expected scalar value.');
    }

    return (string) $this->response;
  }

  /**
   * Get response as array, validating type first.
   *
   * @return array
   *   The response as array.
   *
   * @throws \RuntimeException
   *   When response is not an array.
   */
  protected function getResponseAsArray(): array {
    if (!is_array($this->response)) {
      throw new \RuntimeException('Invalid response type: expected array.');
    }

    return $this->response;
  }

  /**
   * Get response as boolean, validating type first.
   *
   * @return bool
   *   The response as boolean.
   *
   * @throws \RuntimeException
   *   When response is not boolean.
   */
  protected function getResponseAsBool(): bool {
    if (!is_bool($this->response)) {
      throw new \RuntimeException('Invalid response type: expected boolean.');
    }

    return $this->response;
  }

  /**
   * Remove the patch entries of removed packages from a composer.json file.
   *
   * Removing a nested 'extra' entry through the manipulator re-encodes the
   * whole 'extra' node and collapses its arrays, so the file is decoded and
   * encoded instead. The encoder output matches a normalized composer.json.
   *
   * @param string $composer_file
   *   Path to the composer.json file.
   * @param string[] $packages
   *   Package names whose patch entries are removed.
   */
  protected function removePatches(string $composer_file, array $packages): void {
    $data = json_decode(File::read($composer_file), FALSE);

    if (!is_object($data) || !isset($data->extra->patches) || !is_object($data->extra->patches)) {
      return;
    }

    $patches = $data->extra->patches;
    $found = FALSE;

    foreach ($packages as $package) {
      if (isset($patches->{$package})) {
        unset($patches->{$package});
        $found = TRUE;
      }
    }

    if ($found) {
      File::dump($composer_file, JsonFile::encode($data) . "\n");
    }
  }

}
