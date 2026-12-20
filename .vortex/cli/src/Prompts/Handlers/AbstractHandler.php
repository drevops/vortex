<?php

declare(strict_types=1);

namespace DrevOps\VortexCli\Prompts\Handlers;

use Composer\Json\JsonFile;
use DrevOps\VortexCli\Prompts\PromptType;
use DrevOps\VortexCli\Utils\Config;
use DrevOps\VortexCli\Utils\Converter;
use DrevOps\VortexCli\Utils\File;

abstract class AbstractHandler implements HandlerInterface {

  /**
   * The destination directory.
   */
  protected string $dstDir;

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
   * Constructor.
   */
  public function __construct(
    protected Config $config,
  ) {
    $this->dstDir = $this->config->getDst();
    $this->tmpDir = $this->config->get(Config::TMP);
  }

  /**
   * {@inheritdoc}
   */
  public static function id(): string {
    $reflector = new \ReflectionClass(static::class);

    $filename = $reflector->getFileName();

    if ($filename === FALSE) {
      throw new \RuntimeException(sprintf('Could not determine the filename of the handler class %s.', static::class));
    }

    return Converter::machine(Converter::pascal2snake(str_replace('Handler', '', basename($filename, '.php'))));
  }

  /**
   * {@inheritdoc}
   */
  public static function envName(): string {
    return Converter::constant('VORTEX_CLI_INSTALL_PROMPT_' . static::id());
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
  public function resolvedMessage(array $responses, mixed $resolved): ?string {
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function setResponses(array $responses): static {
    $this->responses = $responses;
    $this->setWebroot($responses[Webroot::id()] ?? Webroot::WEB);

    // Set the response for the current handler as a shorthand.
    // Some handlers may want to perform an action on the empty responses, so
    // it is up to the handler's processor to check for the presence of the
    // value in a set response.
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
