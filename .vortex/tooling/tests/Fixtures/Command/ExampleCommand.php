<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Fixtures\Command;

use DrevOps\VortexTooling\Command\VortexCommand;
use DrevOps\VortexTooling\Setting;

/**
 * A command with a setting of each kind.
 *
 * Prints the settings as JSON, unless other steps are given.
 */
class ExampleCommand extends VortexCommand {

  #[Setting('VORTEX_EXAMPLE_PLACE', 'Where to go', option: 'place')]
  protected string $place;

  #[Setting('VORTEX_EXAMPLE_REGION', 'Region of the place', option: 'region')]
  protected string $region = 'default-region';

  #[Setting('VORTEX_EXAMPLE_OVERRIDE', 'Replace what is there', flags: ['keep' => '0', 'replace' => '1'])]
  protected bool $override = FALSE;

  #[Setting('VORTEX_EXAMPLE_RETRIES', 'How often to try', option: 'retries')]
  protected int $retries = 3;

  #[Setting('VORTEX_EXAMPLE_MAX_AGE', 'Oldest copy to accept, in hours')]
  protected ?int $maxAge = 24;

  #[Setting('VORTEX_EXAMPLE_TABLES', 'Tables to leave out')]
  protected array $tables = ['cache', 'sessions'];

  #[Setting('VORTEX_EXAMPLE_PIN', 'Number to unlock the place', secret: TRUE)]
  protected int $pin = 1234;

  /**
   * Constructs the command.
   *
   * @param string $name
   *   The command name.
   * @param \Closure|null $stepsCallback
   *   Lists the steps, bound to the command.
   */
  public function __construct(string $name = 'example', protected ?\Closure $stepsCallback = NULL) {
    parent::__construct($name);
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    if ($this->stepsCallback instanceof \Closure) {
      $this->stepsCallback->call($this);

      return;
    }

    $this->step('print-settings', 'Print the settings', function (): void {
      $this->output->writeln((string) json_encode([
        'place' => $this->place ?? NULL,
        'region' => $this->region,
        'override' => $this->override,
        'retries' => $this->retries,
        'maxAge' => $this->maxAge,
        'tables' => $this->tables,
      ]));
    });
  }

}
