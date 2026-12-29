<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\HostingCli\LagoonCli;
use DrevOps\VortexTooling\Setting;
use DrevOps\VortexTooling\SshKey;

/**
 * Creates the Lagoon CLI for a command, with the login of the hosting.
 */
trait LagoonCliTrait {

  use ToolDownloaderTrait;

  #[Setting('VORTEX_LAGOONCLI_VERSION', 'Version of the Lagoon CLI to download when it is not installed')]
  protected string $lagoonCliVersion = 'v0.33.0';

  #[Setting('VORTEX_LAGOONCLI_PATH', 'Writable directory to download the Lagoon CLI to, and for its temporary configuration')]
  protected string $lagoonCliPath = '.artifacts/tmp';

  #[Setting('VORTEX_HOSTING_LAGOON_PROJECT', 'The Lagoon project. Needed only to reach Lagoon')]
  protected string $lagoonProject = '';

  #[Setting('VORTEX_HOSTING_LAGOON_INSTANCE', 'Name of the Lagoon instance')]
  protected string $lagoonInstance = 'amazeeio';

  #[Setting('VORTEX_HOSTING_LAGOON_INSTANCE_GRAPHQL', "URL of the Lagoon instance's GraphQL endpoint")]
  protected string $lagoonInstanceGraphql = 'https://api.amazeeio.cloud/graphql';

  #[Setting('VORTEX_HOSTING_LAGOON_INSTANCE_HOSTNAME', 'SSH host that the Lagoon CLI logs in through')]
  protected string $lagoonInstanceHostname = 'token.amazeeio.cloud';

  #[Setting('VORTEX_HOSTING_LAGOON_INSTANCE_PORT', 'SSH port that the Lagoon CLI logs in through')]
  protected string $lagoonInstancePort = '22';

  #[Setting('VORTEX_HOSTING_LAGOON_SSH_HOST', 'SSH host of the environments on Lagoon')]
  protected string $lagoonSshHost = 'ssh.lagoon.amazeeio.cloud';

  #[Setting('VORTEX_HOSTING_LAGOON_SSH_PORT', 'SSH port of the environments on Lagoon')]
  protected string $lagoonSshPort = '32222';

  #[Setting('VORTEX_HOSTING_LAGOON_SSH_FILE', 'SSH key file for Lagoon. Unset, the first of ~/.ssh/id_ed25519, id_ecdsa and id_rsa that exists. Empty, the keys in the SSH agent')]
  protected ?string $lagoonSshFile = NULL;

  #[Setting('VORTEX_HOSTING_LAGOON_SSH_FINGERPRINT', 'Fingerprint of an SSH key for Lagoon that the CI provider installed')]
  protected string $lagoonSshFingerprint = '';

  /**
   * Creates the Lagoon CLI.
   *
   * @return \DrevOps\VortexTooling\HostingCli\LagoonCli
   *   The CLI. It finds its executable and logs in on its first run.
   */
  protected function createLagoonCli(): LagoonCli {
    if ($this->lagoonProject === '') {
      throw new \RuntimeException('VORTEX_HOSTING_LAGOON_PROJECT is required to reach Lagoon, but it has no value.');
    }

    return new LagoonCli(
      $this->output,
      $this->createToolDownloader(),
      LagoonCli::createTool($this->lagoonCliVersion, $this->lagoonCliPath),
      $this->lagoonProject,
      $this->lagoonInstance,
      $this->lagoonInstanceGraphql,
      $this->lagoonInstanceHostname,
      $this->lagoonInstancePort,
      $this->lagoonSshHost,
      SshKey::find($this->lagoonSshFile, $this->lagoonSshFingerprint, (string) getenv('HOME')),
    );
  }

}
