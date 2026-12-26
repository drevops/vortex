<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Setting;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Prints the addresses and the access details of the local site.
 *
 * 'ahoy info' runs it in the 'cli' container, whose variables have the
 * database credentials, and passes the ports of the host.
 */
#[AsCommand('show info', "Print the project's addresses and access details")]
class ShowInfoCommand extends VortexCommand {

  use LoginTrait;

  #[Setting('VORTEX_SHOW_LOGIN', 'Print a one-time login link')]
  protected bool $showLogin = FALSE;

  #[Setting('WEBROOT', 'Name of the web root directory')]
  protected string $webroot = 'web';

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $this->step('print-info', 'Print the project information', $this->printInfo(...));

    if ($this->showLogin) {
      $this->step('print-login-link', 'Print a login link', $this->printLogin(...), changes: $this->unblockAdmin ? 'user 1' : '');
    }
  }

  /**
   * Prints the information.
   */
  protected function printInfo(): void {
    $url = $this->getValue('LOCALDEV_URL');
    $has_xdebug = str_contains($this->capture($this->container->wrap(['php', '-v']))->getOutput(), 'Xdebug');

    $this->printRow('Project name', $this->getValue('VORTEX_PROJECT'));
    $this->printRow('Docker Compose project name', $this->getValue('COMPOSE_PROJECT_NAME'));
    $this->printRow('Site local URL', 'http://' . $url);
    $this->printRow('Path to web root', getcwd() . '/' . $this->webroot);
    $this->printRow('DB host', $this->getValue('DATABASE_HOST'));
    $this->printRow('DB username', $this->getValue('DATABASE_USERNAME'));
    $this->printRow('DB password', $this->getValue('DATABASE_PASSWORD'));
    $this->printRow('DB port', $this->getValue('DATABASE_PORT'));
    $this->printRow('DB port on host', trim($this->getValue('VORTEX_HOST_DB_PORT') . ($this->getValue('VORTEX_HOST_HAS_SEQUELACE') === '' ? '' : " ('ahoy db' to start SequelAce)")));

    $optional = [
      'VORTEX_DB_IMAGE' => ['DB-in-image' => '%s'],
      'VORTEX_HOST_SOLR_PORT' => ['Solr URL on host' => 'http://127.0.0.1:%s'],
      'VORTEX_HOST_DBUI_PORT' => ['phpMyAdmin URL on host' => 'http://127.0.0.1:%s'],
      'VORTEX_HOST_STORYBOOK_PORT' => [
        'Storybook library URL' => 'http://' . str_replace('%', '%%', $url) . '/storybook',
        'Storybook dev server URL' => "http://localhost:%s ('ahoy storybook' to start)",
      ],
      'VORTEX_HOST_SELENIUM_VNC_PORT' => ['Selenium VNC URL on host' => 'http://localhost:%s/?autoconnect=1&password=secret'],
    ];

    foreach ($optional as $variable => $rows) {
      $value = $this->getValue($variable);

      foreach ($value === '' ? [] : $rows as $label => $format) {
        $this->printRow($label, sprintf($format, $value));
      }
    }

    $this->printRow('Mailhog URL', 'http://mailhog.docker.amazee.io/');
    $this->printRow('Xdebug', $has_xdebug ? "Enabled ('ahoy up' to disable)" : "Disabled ('ahoy debug' to enable)");

    if (!$this->showLogin) {
      $this->output->writeln('');
      $this->printNote("Use 'ahoy login' to generate Drupal login link.");
    }
  }

  /**
   * Prints a login link next to its label.
   *
   * The information is useful without the link, so a site that cannot give
   * one does not fail the command.
   */
  protected function printLogin(): void {
    if ($this->unblockAdmin) {
      $this->unblockAdmin();
    }

    $this->output->write('       ' . str_pad('Site login link', 27) . ' : ');

    try {
      $this->printLoginLink();
    }
    catch (\RuntimeException $exception) {
      $this->output->writeln('');
      $this->printError($exception->getMessage());
    }
  }

  /**
   * Prints a value next to its label.
   *
   * @param string $label
   *   The label.
   * @param string $value
   *   The value.
   */
  protected function printRow(string $label, string $value): void {
    $this->printNote(str_pad($label, 27) . ' : ' . $value);
  }

  /**
   * Gets the value of a variable.
   *
   * @param string $name
   *   The variable name.
   *
   * @return string
   *   The value, or an empty string if the variable is unset.
   */
  protected function getValue(string $name): string {
    return $this->variables->get($name)->value ?? '';
  }

}
