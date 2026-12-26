<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\DockerLogin;
use DrevOps\VortexTooling\ImageReference;
use DrevOps\VortexTooling\Setting;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Logs Docker in to a container registry.
 */
#[AsCommand('login registry', 'Log Docker in to a container registry')]
class LoginRegistryCommand extends VortexCommand {

  #[Setting('VORTEX_LOGIN_REGISTRY_HOST', 'Registry to log in to, such as ghcr.io', option: 'host')]
  protected string $host = ImageReference::DOCKER_HUB;

  #[Setting('VORTEX_LOGIN_REGISTRY_USER', 'User name', option: 'user')]
  protected string $user;

  #[Setting('VORTEX_LOGIN_REGISTRY_PASS', 'Password or access token')]
  protected string $pass;

  #[Setting('VORTEX_LOGIN_REGISTRY_DOCKER_CONFIG', 'Directory that Docker keeps the login in. Empty for the one that Docker uses', option: 'docker-config')]
  protected string $dockerConfig = '';

  /**
   * {@inheritdoc}
   */
  protected function startup(): array {
    $problems = parent::startup();

    if ($problems === [] && preg_match('/^[a-z0-9][a-z0-9.-]*(?::\d+)?$/Di', $this->host) !== 1) {
      // The value is not printed, because a URL can have a password in it.
      $problems[] = 'VORTEX_LOGIN_REGISTRY_HOST must be a host, such as ghcr.io, without a scheme, a user or a path.';
    }

    return $problems;
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $this->step('login-to-registry', 'Log in to ' . $this->host, $this->login(...), changes: "Docker's logins on this machine");
  }

  /**
   * Logs in to the registry.
   */
  protected function login(): void {
    $this->requireProgram('docker');

    $dir = $this->dockerConfig === '' ? DockerLogin::getOwnDir($this->variables) : $this->dockerConfig;
    // Other users can see a process's arguments, so the password is not there.
    $options = ['--username', $this->user, '--password-stdin'];
    $process = $this->capture(['docker', '--config', $dir, 'login', ...$options, $this->host], $this->pass);

    if (!$process->isSuccessful()) {
      throw new \RuntimeException(sprintf('Docker cannot log in to %s: %s', $this->host, str_replace($this->pass, '[redacted]', trim($process->getErrorOutput()))));
    }
  }

}
