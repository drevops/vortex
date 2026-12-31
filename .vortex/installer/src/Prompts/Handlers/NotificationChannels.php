<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Prompts\Handlers;

use DrevOps\VortexInstaller\Utils\Converter;
use DrevOps\VortexInstaller\Utils\Env;
use DrevOps\VortexInstaller\Utils\File;

class NotificationChannels extends AbstractHandler {

  const DIFFY = 'diffy';

  const EMAIL = 'email';

  const GITHUB = 'github';

  const JIRA = 'jira';

  const NEWRELIC = 'newrelic';

  const SLACK = 'slack';

  const WEBHOOK = 'webhook';

  /**
   * {@inheritdoc}
   */
  public static function processWeight(): int {
    return 180;
  }

  /**
   * {@inheritdoc}
   */
  public function addedAfter(): array {
    return [
      self::DIFFY => '1.42.0',
      self::EMAIL => '1.33.0',
      self::GITHUB => '1.33.0',
      self::JIRA => '1.33.0',
      self::NEWRELIC => '1.33.0',
      self::SLACK => '1.33.0',
      self::WEBHOOK => '1.33.0',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'Notification channels';
  }

  /**
   * {@inheritdoc}
   */
  public function hint(array $responses): ?string {
    return 'Use ⬆, ⬇ and Space bar to select one or more notification channels.';
  }

  /**
   * {@inheritdoc}
   */
  public function options(array $responses): ?array {
    $options = [
      self::DIFFY => 'Diffy',
      self::EMAIL => 'Email',
      self::GITHUB => 'GitHub',
      self::JIRA => 'JIRA',
      self::NEWRELIC => 'New Relic',
      self::SLACK => 'Slack',
      self::WEBHOOK => 'Webhook',
    ];

    // The channel starts the visual regression workflow, so it has nothing to
    // start in a project without that workflow.
    if (($responses[VisualRegression::id()] ?? NULL) === FALSE) {
      unset($options[self::DIFFY]);
    }

    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function arguments(array $results): array {
    $arguments = parent::arguments($results);
    $channels = $arguments['default'] ?? [];

    if (!is_array($channels)) {
      return $arguments;
    }

    $visual_regression = $results[VisualRegression::id()] ?? NULL;

    if ($visual_regression === FALSE) {
      $channels = array_diff($channels, [self::DIFFY]);
    }
    elseif ($visual_regression === TRUE && $this->override === NULL) {
      $channels = array_unique([...$channels, self::DIFFY]);
      sort($channels);
    }

    $arguments['default'] = array_values($channels);

    return $arguments;
  }

  /**
   * {@inheritdoc}
   */
  public function default(array $responses): null|string|bool|array {
    return [self::EMAIL];
  }

  /**
   * {@inheritdoc}
   */
  public function discover(): null|string|bool|array {
    $channels = Env::getFromDotenv('VORTEX_NOTIFY_CHANNELS', $this->destinationDir);

    if (!empty($channels)) {
      $channels = Converter::fromList($channels);

      // Without its workflow, visual regression is not installed and the
      // channel has nothing to start.
      if ((new VisualRegression($this->config))->discover() !== TRUE) {
        $channels = array_diff($channels, [self::DIFFY]);
      }

      sort($channels);

      return $channels;
    }

    // Without channels, the installer writes the variable commented out.
    return $this->isInstalled() && File::contains($this->destinationDir . '/.env', '/^# VORTEX_NOTIFY_CHANNELS=$/m') ? [] : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function process(): void {
    $v = $this->getResponseAsArray();
    $t = $this->tmpDir;

    if (!empty($v)) {
      Env::writeValueDotenv('VORTEX_NOTIFY_CHANNELS', Converter::toList($v), $t . '/.env');
    }
    else {
      Env::writeValueDotenv('VORTEX_NOTIFY_CHANNELS', '', $t . '/.env', FALSE);
    }

    $tokens = [];

    if (!in_array(self::EMAIL, $v)) {
      $tokens[] = 'NOTIFICATIONS_EMAIL';
    }

    if (!in_array(self::SLACK, $v)) {
      $tokens[] = 'NOTIFICATIONS_SLACK';
    }

    if (!in_array(self::WEBHOOK, $v)) {
      $tokens[] = 'NOTIFICATIONS_WEBHOOK';
    }

    if (!in_array(self::NEWRELIC, $v)) {
      $tokens[] = 'NOTIFICATIONS_NEWRELIC';
    }

    if (!in_array(self::JIRA, $v)) {
      $tokens[] = 'NOTIFICATIONS_JIRA';
    }

    if (!in_array(self::GITHUB, $v)) {
      $tokens[] = 'NOTIFICATIONS_GITHUB';
    }

    foreach ($tokens as $token) {
      File::removeTokenAsync($token);
    }
  }

}
