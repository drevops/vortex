<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Prompts\Handlers;

use DrevOps\VortexInstaller\Utils\Converter;
use DrevOps\VortexInstaller\Utils\Env;
use DrevOps\VortexInstaller\Utils\File;

class NotificationChannels extends AbstractHandler {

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
    return [
      self::EMAIL => 'Email',
      self::GITHUB => 'GitHub',
      self::JIRA => 'JIRA',
      self::NEWRELIC => 'New Relic',
      self::SLACK => 'Slack',
      self::WEBHOOK => 'Webhook',
    ];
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
    $channels = $this->getProjectChannels();

    if (empty($channels)) {
      return NULL;
    }

    // A project with only unoffered channels discovers an empty selection, so
    // the default channel is not added to it.
    $offered = array_values(array_intersect($channels, $this->getOfferedChannels()));
    sort($offered);

    return $offered;
  }

  /**
   * {@inheritdoc}
   */
  public function process(): void {
    $v = $this->getResponseAsArray();
    $t = $this->tmpDir;

    // The prompt cannot deselect a channel it does not offer, so such channels
    // are carried over from the project.
    $channels = array_unique(array_merge($v, array_diff($this->getProjectChannels(), $this->getOfferedChannels())));
    sort($channels);

    if (!empty($channels)) {
      Env::writeValueDotenv('VORTEX_NOTIFY_CHANNELS', Converter::toList($channels), $t . '/.env');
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

  /**
   * Get the channels the prompt offers.
   *
   * @return string[]
   *   Channel names.
   */
  protected function getOfferedChannels(): array {
    return array_keys($this->options([]) ?? []);
  }

  /**
   * Get the channels configured in the destination project.
   *
   * @return string[]
   *   Channel names, including the ones the prompt does not offer.
   */
  protected function getProjectChannels(): array {
    $channels = Env::getFromDotenv('VORTEX_NOTIFY_CHANNELS', $this->destinationDir);

    return empty($channels) ? [] : Converter::fromList($channels);
  }

}
