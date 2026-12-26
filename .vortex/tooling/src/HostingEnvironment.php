<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

use DrevOps\EnvironmentDetector\Environment;

/**
 * An environment that the project has on its hosting.
 */
readonly class HostingEnvironment {

  /**
   * Roles, keyed by the type that the environment detector returns.
   */
  const ROLES = [
    Environment::PRODUCTION => 'prod',
    Environment::STAGE => 'stage',
    'uat' => 'uat',
    Environment::DEVELOPMENT => 'dev',
  ];

  /**
   * Names of the roles for people.
   */
  const LABELS = ['prod' => 'Production', 'stage' => 'Stage', 'uat' => 'UAT', 'dev' => 'Development'];

  /**
   * Constructs an environment.
   *
   * @param string $id
   *   What the hosting's CLI takes to name the environment.
   * @param string $name
   *   The name. On Lagoon it is the branch or the pull request.
   * @param string $branch
   *   The branch or tag that it runs, or an empty string if the hosting gives
   *   none.
   * @param array<string, string> $variables
   *   The variables that the hosting sets there and the detector reads, keyed
   *   by name.
   * @param string $type
   *   The type that the environment detector returns, or an empty string
   *   before the detection.
   * @param string $address
   *   The SSH user and host, such as 'user@example.com', or an empty string if
   *   the hosting gives none.
   */
  public function __construct(
    public string $id,
    public string $name,
    public string $branch,
    public array $variables,
    public string $type = '',
    public string $address = '',
  ) {
    // A terminal runs control characters, so a name could hide other output.
    if (preg_match('/[[:cntrl:]]/', $name . $branch) === 1) {
      throw new \UnexpectedValueException('The hosting gave an environment with control characters in its name or branch.');
    }
  }

  /**
   * Creates a copy with the detected type.
   *
   * @param string $type
   *   The type, such as 'production'.
   *
   * @return self
   *   The copy.
   */
  public function withType(string $type): self {
    return new self($this->id, $this->name, $this->branch, $this->variables, $type, $this->address);
  }

  /**
   * Gets the role.
   *
   * @return string
   *   The role, such as 'prod', or an empty string for an environment without
   *   one, such as a preview.
   */
  public function getRole(): string {
    return self::ROLES[$this->type] ?? '';
  }

  /**
   * Identifies the environment in an approval.
   *
   * @return string
   *   The name and the type, such as 'main (production)'.
   */
  public function identify(): string {
    return sprintf('%s (%s)', $this->name, $this->type);
  }

  /**
   * Describes the environment for a person.
   *
   * @return string
   *   The description, such as 'main: the Production environment (prod), branch
   *   main'.
   */
  public function describe(): string {
    $role = $this->getRole();
    $kind = $role === '' ? sprintf('a %s environment', $this->type) : sprintf('the %s environment (%s)', self::LABELS[$role], $role);

    return sprintf('%s: %s%s', $this->name, $kind, $this->branch === '' ? '' : ', branch ' . $this->branch);
  }

}
