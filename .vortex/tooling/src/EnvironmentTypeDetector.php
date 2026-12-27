<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

use Composer\Autoload\ClassLoader;
use Symfony\Component\Process\Process;

/**
 * Finds the type of an environment the same way as the site in it does.
 *
 * The 'drevops/environment-detector' package reads the variables of its
 * process, so each detection runs in a separate one.
 */
class EnvironmentTypeDetector {

  /**
   * Constructs the detector.
   *
   * @param \DrevOps\VortexTooling\Variables $variables
   *   The project's variables.
   * @param string $dir
   *   The project's root directory.
   */
  public function __construct(protected Variables $variables, protected string $dir) {}

  /**
   * Finds out which environment this process runs in.
   *
   * @return \DrevOps\VortexTooling\HostingEnvironment
   *   The environment, with its type.
   */
  public static function detectHere(): HostingEnvironment {
    $dir = (string) getcwd();
    $variables = Variables::load($dir);
    $all = $variables->all();
    $name = EnvironmentName::findHostingName($all);

    if ($name === '') {
      throw new \RuntimeException('This is not an environment on Lagoon or Acquia.');
    }

    $environment = new HostingEnvironment($name, $name, '', $all);

    return $environment->withType((new self($variables, $dir))->detect($environment));
  }

  /**
   * Detects the type of an environment.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   *
   * @return string
   *   The type, such as 'production' or 'preview'.
   */
  public function detect(HostingEnvironment $environment): string {
    $autoloader = dirname((string) (new \ReflectionClass(ClassLoader::class))->getFileName(), 2) . '/autoload.php';
    $script = __DIR__ . '/detect-environment-type.php';
    $command_line = [PHP_BINARY, '-d', 'display_errors=stderr', $script, $autoloader, $this->getSettingsFile()];
    $process = new Process($command_line, $this->dir, $this->getProcessVariables($environment));
    $process->run();
    $type = trim($process->getOutput());

    if (!$process->isSuccessful() || $type === '') {
      throw new \RuntimeException(trim(sprintf('Cannot detect the type of the environment "%s". %s', $environment->name, $process->getErrorOutput())));
    }

    return $type;
  }

  /**
   * Gets the path of the file that applies the project's own names.
   *
   * @return string
   *   The path, or an empty string if the project has no such file.
   */
  protected function getSettingsFile(): string {
    $webroot = $this->variables->get('WEBROOT')->value ?? '';

    $file = sprintf('%s/%s/sites/default/includes/settings.environment.php', $this->dir, $webroot === '' ? 'web' : $webroot);

    return is_file($file) ? $file : '';
  }

  /**
   * Gets the variables of the process.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   *
   * @return array<string, string|false>
   *   Values keyed by variable name. FALSE removes a variable of this process,
   *   because a type or another hosting set here changes the result.
   */
  protected function getProcessVariables(HostingEnvironment $environment): array {
    $variables = $environment->variables;

    foreach (EnvironmentName::ROLES as $role) {
      $name = EnvironmentName::getVariable($role);
      $variable = $this->variables->get($name);

      if ($variable instanceof Variable) {
        $variables[$name] = $variable->value;
      }
    }

    return $variables + array_fill_keys(array_keys(getenv() + $_ENV), FALSE);
  }

}
