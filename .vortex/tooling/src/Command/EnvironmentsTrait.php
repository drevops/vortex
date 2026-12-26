<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use AlexSkrypnyk\Prompty\Prompty;
use DrevOps\VortexTooling\Decision\Hosting;
use DrevOps\VortexTooling\Decision\Reach;
use DrevOps\VortexTooling\EnvironmentName;
use DrevOps\VortexTooling\Environments;
use DrevOps\VortexTooling\EnvironmentTypeDetector;
use DrevOps\VortexTooling\HostingEnvironment;
use DrevOps\VortexTooling\Questions;
use DrevOps\VortexTooling\Redactor;
use DrevOps\VortexTooling\Setting;

/**
 * Finds the project's environments on Lagoon or Acquia for a command.
 */
trait EnvironmentsTrait {

  use AcquiaCliTrait;
  use LagoonCliTrait;

  #[Setting('VORTEX_HOSTING', "The project's hosting: lagoon or acquia. Empty for none")]
  protected string $hosting = '';

  /**
   * The project's environments.
   */
  protected Environments $environments;

  /**
   * The word that names the environment.
   */
  protected EnvironmentName $environmentName;

  /**
   * The environment that was found, or NULL if there is not exactly 1.
   */
  protected ?HostingEnvironment $environment = NULL;

  /**
   * Gets the project's hosting.
   *
   * @return \DrevOps\VortexTooling\Decision\Hosting
   *   The hosting.
   */
  protected function getHosting(): Hosting {
    return match ($this->hosting) {
      '' => Hosting::None,
      'lagoon' => Hosting::Lagoon,
      'acquia' => Hosting::Acquia,
      default => throw new \RuntimeException(sprintf('VORTEX_HOSTING must be lagoon or acquia, but it is "%s".', Redactor::redactUrls($this->hosting))),
    };
  }

  /**
   * Lists the project's environments and detects their types.
   *
   * @return \DrevOps\VortexTooling\Environments
   *   The environments.
   */
  protected function loadEnvironments(): Environments {
    $environments = match ($this->getHosting()) {
      Hosting::Lagoon => $this->createLagoonCli()->listEnvironments(),
      Hosting::Acquia => $this->listAcquiaEnvironments(),
      Hosting::None => throw new \RuntimeException('VORTEX_HOSTING is required to find an environment, but it has no value. Set it to lagoon or acquia.'),
    };

    $detector = new EnvironmentTypeDetector($this->variables, (string) getcwd());

    return new Environments(array_map(static fn(HostingEnvironment $environment): HostingEnvironment => $environment->withType($detector->detect($environment)), $environments), $this->variables);
  }

  /**
   * Finds the environment that a word names.
   *
   * @param \DrevOps\VortexTooling\EnvironmentName $name
   *   The word.
   *
   * @return \DrevOps\VortexTooling\Decision\Reach
   *   Whether 1, several or no environments match.
   */
  protected function findEnvironment(EnvironmentName $name): Reach {
    $this->environments = $this->loadEnvironments();
    $this->environmentName = $name;

    $matches = $this->environments->find($name);
    $this->environment = count($matches) === 1 ? $matches[0] : NULL;

    return match (count($matches)) {
      0 => Reach::Missing,
      1 => Reach::Available,
      default => Reach::Ambiguous,
    };
  }

  /**
   * Asks a person which of the matching environments to use.
   *
   * @return bool
   *   TRUE if the person chose one.
   */
  protected function chooseEnvironment(): bool {
    $matches = $this->environments->find($this->environmentName);
    Questions::drawOn($this->output);
    $answer = Prompty::select(sprintf('Several environments match "%s". Which one?', $this->environmentName->name), array_map(static fn(HostingEnvironment $environment): string => $environment->describe(), $matches));
    $this->environment = $answer === NULL ? NULL : $matches[(int) $answer];

    return $this->environment instanceof HostingEnvironment;
  }

  /**
   * Explains why the word does not name exactly 1 environment.
   *
   * @param string $option
   *   Name of the option that takes the word, such as 'from'.
   *
   * @return string
   *   The explanation, with the commands to choose from or the environments
   *   that the hosting has.
   */
  protected function explainEnvironment(string $option): string {
    $matches = $this->environments->find($this->environmentName);
    $lines = [];

    foreach ($matches === [] ? $this->environments->all() : $matches as $environment) {
      if ($matches !== []) {
        $lines[] = '  ' . $this->formatChoice($environment, $option);
      }

      $lines[] = '  ' . ($matches === [] ? '' : '  ') . $environment->describe();
    }

    if ($matches !== []) {
      return sprintf("Several environments match \"%s\". Run 1 of these commands instead:\n\n%s\n", $this->environmentName->name, implode(PHP_EOL, $lines));
    }

    $message = sprintf('No environment matches "%s".', $this->environmentName->name);

    if ($this->environmentName->isRole()) {
      $message .= sprintf(' To name one, set %s.', EnvironmentName::getVariable($this->environmentName->name));
    }

    return $lines === [] ? $message . ' The hosting has no environments.' : sprintf("%s The hosting has:\n\n%s\n", $message, implode(PHP_EOL, $lines));
  }

  /**
   * Formats the typed command line for 1 of the matching environments.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   * @param string $option
   *   Name of the option that takes the word.
   *
   * @return string
   *   The command line.
   */
  protected function formatChoice(HostingEnvironment $environment, string $option): string {
    // A quoted value with an apostrophe has several parts, such as 'a'\''b'.
    $pattern = sprintf('/ --%s[= ](?:\'[^\']*\'|"[^"]*"|\\\\.|[^\s\'"\\\\])+/', preg_quote($option, '/'));
    $command = (string) preg_replace($pattern, '', $this->formatCommandLine());
    [$prefix, $word] = $this->findChoice($environment);

    return sprintf('%s%s --%s=%s', $prefix, $command, $option, $this->quoteArgument($word));
  }

  /**
   * Finds how a command line can name 1 of the matching environments.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   *
   * @return array{string, string}
   *   The variable to put before the command, or an empty string, and the word.
   */
  protected function findChoice(HostingEnvironment $environment): array {
    $word = $this->environments->findWord($environment);

    if ($word !== NULL) {
      return ['', $word];
    }

    // The project's own names can tell apart what no word does. A preview has
    // no variable, so it takes the role that no hosting gives by itself.
    $word = $environment->getRole() === '' ? 'uat' : $environment->getRole();

    return [sprintf('%s=%s ', EnvironmentName::getVariable($word), $this->quoteArgument($environment->name)), $word];
  }

  /**
   * Lists the environments of the project's Acquia application.
   *
   * @return list<\DrevOps\VortexTooling\HostingEnvironment>
   *   The environments, without their types.
   */
  protected function listAcquiaEnvironments(): array {
    if ($this->acquiaAppName === '') {
      throw new \RuntimeException('VORTEX_HOSTING_ACQUIA_APP_NAME is required to find an environment, but it has no value.');
    }

    $cli = $this->createAcquiaCli();

    return $cli->listEnvironments($cli->findApplication($this->acquiaAppName));
  }

}
