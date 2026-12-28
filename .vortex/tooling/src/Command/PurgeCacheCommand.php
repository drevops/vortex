<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Hosting;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Decision\Reach;
use DrevOps\VortexTooling\Decision\Reason;
use DrevOps\VortexTooling\EnvironmentName;
use DrevOps\VortexTooling\HostingEnvironment;
use DrevOps\VortexTooling\Setting;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Clears the caches of every domain of an Acquia environment.
 */
#[AsCommand('purge cache', 'Clear the caches of an Acquia environment')]
class PurgeCacheCommand extends VortexCommand {

  use EnvironmentsTrait;

  #[Setting('VORTEX_PURGE_CACHE_ENVIRONMENT', 'The environment: prod, stage, uat, dev, a branch or a name. Empty for the Acquia environment that the command runs in', option: 'environment')]
  protected string $target = '';

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    if ($this->getHosting() !== Hosting::Acquia) {
      return $this->createFacts(Reach::NotConfigured);
    }

    if ($this->target !== '') {
      return $this->createFacts($this->findEnvironment(new EnvironmentName($this->target)));
    }

    $this->environment = $this->findCurrentEnvironment();

    return $this->createFacts(Reach::Available);
  }

  /**
   * Creates the facts.
   *
   * @param \DrevOps\VortexTooling\Decision\Reach $reach
   *   How the environment is reached.
   *
   * @return \DrevOps\VortexTooling\Decision\Facts
   *   The facts.
   */
  protected function createFacts(Reach $reach): Facts {
    return new Facts(Operation::Purge, Location::detect($this->variables->all()), hosting: $this->getHosting(), placeReach: $reach);
  }

  /**
   * Finds the Acquia environment that the command runs in.
   *
   * @return \DrevOps\VortexTooling\HostingEnvironment
   *   The environment.
   */
  protected function findCurrentEnvironment(): HostingEnvironment {
    $name = $this->variables->get('AH_SITE_ENVIRONMENT')->value ?? '';

    if ($name === '') {
      throw new \RuntimeException('Name the environment with --environment or VORTEX_PURGE_CACHE_ENVIRONMENT.');
    }

    // Acquia's own names, such as 'dev', are also roles, and several
    // environments can have the same role.
    foreach ($this->loadEnvironments()->all() as $environment) {
      if ($environment->name === $name) {
        return $environment;
      }
    }

    throw new \RuntimeException(sprintf('The Acquia application "%s" has no environment "%s".', $this->acquiaAppName, $name));
  }

  /**
   * {@inheritdoc}
   */
  protected function ask(Decision $decision, Facts $facts): ?Facts {
    return $this->chooseEnvironment() ? $this->createFacts(Reach::Available) : NULL;
  }

  /**
   * {@inheritdoc}
   */
  protected function explain(Decision $decision): string {
    return $decision->reason === Reason::HostingNotSupported ? 'Only the caches of an Acquia environment can be cleared. Set VORTEX_HOSTING to acquia.' : $this->explainEnvironment('environment');
  }

  /**
   * {@inheritdoc}
   */
  protected function describe(Decision $decision, Facts $facts): array {
    return parent::describe($decision, $facts) + ['Clears' => (string) $this->environment?->describe()];
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $this->step('clear-caches', 'Clear the caches of every domain', $this->clearCaches(...), changes: 'the caches');
  }

  /**
   * Clears the caches of the domains, 1 after another.
   *
   * Acquia stops a task for several domains when 1 of them fails.
   */
  protected function clearCaches(): void {
    $environment_id = (string) $this->environment?->id;
    $cli = $this->createAcquiaCli();
    $domains = $cli->listDomains($environment_id);
    $failed = [];

    if ($domains === []) {
      $this->printNote('The environment has no domains with caches to clear.');
    }

    foreach ($domains as $domain) {
      $this->printNote('Clearing the caches of ' . $domain);

      try {
        $cli->clearCaches($environment_id, $domain);
      }
      catch (\RuntimeException $exception) {
        $this->printError($exception->getMessage());
        $failed[] = $domain;
      }
    }

    if ($failed !== []) {
      throw new \RuntimeException(sprintf('The caches were not cleared for: %s.', implode(', ', $failed)));
    }
  }

}
