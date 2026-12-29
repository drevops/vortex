<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Prompts\Handlers;

use DrevOps\VortexCustomizer\Prompts\DataSettingsTrait;
use DrevOps\VortexCustomizer\Utils\Converter;
use DrevOps\VortexCustomizer\Utils\Env;
use DrevOps\VortexCustomizer\Utils\File;
use DrevOps\VortexCustomizer\Utils\Tui;

class DataFlow extends AbstractHandler {

  use DataSettingsTrait;

  const RAW_PULL = 'raw_pull';

  const SANITIZED_PULL = 'sanitized_pull';

  const SANITIZED_PUSH = 'sanitized_push';

  const SANITIZED_PUSH_IMAGE = 'sanitized_push_image';

  /**
   * Data flows in which Production pushes sanitized copies to a depot.
   */
  const array PUSH_FLOWS = [self::SANITIZED_PUSH, self::SANITIZED_PUSH_IMAGE];

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'Data flow';
  }

  /**
   * {@inheritdoc}
   */
  public static function description(array $responses): string {
    $label1 = Tui::bold('Raw pull');
    $label2 = Tui::bold('Sanitized pull');
    $label3 = Tui::bold('Sanitized push');
    $label4 = Tui::bold('Sanitized push with a database image');

    return <<<DOC
The data flow decides how production data reaches everyone else.

    ○ {$label1}
      Everyone pulls real data from production, and it
      is sanitized after it is loaded.

    ○ {$label2}
      Everyone pulls copies that were sanitized before
      they left production.

    ○ {$label3}
      Production pushes sanitized copies to a depot, and
      nobody else needs access to production.

    ○ {$label4}
      The same, and CI puts the database into a
      container image, so large databases start fast.
DOC;
  }

  /**
   * {@inheritdoc}
   */
  public function hint(array $responses): ?string {
    return 'Use ⬆ and ⬇ to select how production data reaches developers and CI.';
  }

  /**
   * {@inheritdoc}
   */
  public function options(array $responses): ?array {
    return [
      self::RAW_PULL => 'Raw pull',
      self::SANITIZED_PULL => 'Sanitized pull',
      self::SANITIZED_PUSH => 'Sanitized push',
      self::SANITIZED_PUSH_IMAGE => 'Sanitized push with a database image',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function dependsOn(): ?array {
    return [ProvisionType::id() => [ProvisionType::DATABASE]];
  }

  /**
   * {@inheritdoc}
   */
  public function default(array $responses): null|string|bool|array {
    return self::SANITIZED_PULL;
  }

  /**
   * {@inheritdoc}
   */
  public function discover(): null|string|bool|array {
    $from = (string) Env::getFromDotenv('VORTEX_DB_PULL_FROM', $this->dstDir);

    if ($from === 'depot2' || Env::getFromDotenv('VORTEX_DB_STORAGE', $this->dstDir) === 'image') {
      return self::SANITIZED_PUSH_IMAGE;
    }

    if ($from === '') {
      return NULL;
    }

    if ($from === 'depot') {
      return self::SANITIZED_PUSH;
    }

    return Env::getFromDotenv('VORTEX_DB_PULL_SANITIZE', $this->dstDir) === '0' ? self::RAW_PULL : self::SANITIZED_PULL;
  }

  /**
   * {@inheritdoc}
   *
   * Runs without an answer too: a site that is installed from a profile has no
   * database to pull, but it still has files.
   */
  public function process(): void {
    $flow = is_string($this->response) ? $this->response : NULL;
    $is_push = in_array($flow, self::PUSH_FLOWS, TRUE);
    $is_image = $flow === self::SANITIZED_PUSH_IMAGE;

    $from = '';
    if ($flow !== NULL) {
      $from = match (TRUE) {
        $is_image => 'depot2',
        $is_push => 'depot',
        default => $this->getPullPlace('DB'),
      };
      $this->processDatabase($from, $is_push, $is_image);
    }
    $origin = $from === 'origin' ? $this->getOriginProvider('DB') : '';
    $is_hosting = !in_array($from, ['', 'origin', 'depot', 'depot2'], TRUE);

    $files_from = $is_push ? 'depot' : $this->getPullPlace('FILES');
    $this->processFiles($files_from, $is_push);

    if ($flow === self::RAW_PULL) {
      $this->writeSetting('VORTEX_DB_PULL_SANITIZE', '0');
      $this->writeSetting('VORTEX_FILES_PULL_SANITIZE', '0');
    }
    else {
      $this->writeSettingIfPresent('VORTEX_DB_PULL_SANITIZE', '1');
      $this->writeSettingIfPresent('VORTEX_FILES_PULL_SANITIZE', '1');
      File::removeTokenAsync('DATA_FLOW_RAW');
    }

    if ($origin === '') {
      File::removeTokenAsync('DATABASE_ORIGIN');
    }
    $this->removeUnusedProviders('DB_ORIGIN', static::ORIGIN_PROVIDERS, $origin);

    File::removeTokenAsync($is_push ? '!DUMP_DEPOT' : 'DUMP_DEPOT');
    $this->removeUnusedProviders('DB_DEPOT', static::DEPOT_PROVIDERS, $is_push ? $this->getDepotProvider('DB') : '');
    $this->removeUnusedProviders('FILES_DEPOT', static::DEPOT_PROVIDERS, $is_push ? $this->getDepotProvider('FILES') : '');
    File::removeTokenAsync($is_image ? '!DB_DEPOT_REGISTRY' : 'DB_DEPOT_REGISTRY');

    // Gates the credentials of the place that the database is pulled from, so a
    // project with a depot has no key to the hosting or the origin.
    if (!$is_hosting) {
      File::removeTokenAsync('DB_PULL_PROD');
    }

    if ($origin === '') {
      File::removeTokenAsync('DB_PULL_ORIGIN');
    }

    // Production makes sanitized copies for a depot, and for those who pull
    // them from Production.
    if (!$is_push && ($flow !== self::SANITIZED_PULL || !in_array('prod', [$from, $files_from], TRUE))) {
      File::removeTokenAsync('PRODUCTION_NIGHTLY');
    }

    // Gates content required when either database is pulled over SSH.
    if (!$is_hosting && !in_array($origin, static::SSH_PROVIDERS, TRUE) && !in_array($this->getMigrationOrigin(), static::SSH_PROVIDERS, TRUE)) {
      File::removeTokenAsync('DB_PULL_SSH');
    }

    // Gates content shared by both databases, so either database stored in an
    // image keeps it.
    if (!$is_image && !$this->isMigrationInImage()) {
      File::removeTokenAsync('DB_IN_IMAGE');
    }
  }

  /**
   * Write the settings of the database.
   */
  protected function processDatabase(string $from, bool $is_push, bool $is_image): void {
    $this->writeSetting('VORTEX_DB_STORAGE', $is_image ? 'image' : 'dump');
    $this->writeSetting('VORTEX_DB_PULL_FROM', $from);

    if ($from === 'origin') {
      $this->writeSetting('VORTEX_DB_ORIGIN', $this->getOriginProvider('DB'));
    }
    else {
      $this->writeSettingIfPresent('VORTEX_DB_ORIGIN', '');
    }

    if ($is_push) {
      $this->writeDepot('DB', 'database');
    }
    else {
      $this->writeSettingIfPresent('VORTEX_DB_DEPOT', '');
    }

    if ($is_image) {
      $this->writeImage();
    }
    else {
      $this->writeSettingIfPresent('VORTEX_DB_DEPOT2', '');
    }
  }

  /**
   * Write the settings of the public files.
   */
  protected function processFiles(string $from, bool $is_push): void {
    $this->writeSetting('VORTEX_FILES_PULL_FROM', $from);

    if ($is_push) {
      $this->writeDepot('FILES', 'files');
    }
    else {
      $this->writeSettingIfPresent('VORTEX_FILES_DEPOT', '');
    }

    if ($from === 'origin') {
      $this->writeSetting('VORTEX_FILES_ORIGIN', $this->getOriginProvider('FILES'));
    }
    else {
      $this->writeSettingIfPresent('VORTEX_FILES_ORIGIN', '');
      File::removeTokenAsync('FILES_ORIGIN_URL');
    }
  }

  /**
   * Write the settings of a dump depot.
   */
  protected function writeDepot(string $dataset, string $bucket_suffix): void {
    $provider = $this->getDepotProvider($dataset);
    $this->writeSetting('VORTEX_' . $dataset . '_DEPOT', $provider);

    if ($provider === 's3') {
      $this->writeSettingIfEmpty('VORTEX_' . $dataset . '_DEPOT_S3_BUCKET', $this->getBucketName($bucket_suffix));
      $this->writeSettingIfEmpty('VORTEX_' . $dataset . '_DEPOT_S3_REGION', 'ap-southeast-2');
    }
  }

  /**
   * Write the settings of the database image and its depot.
   */
  protected function writeImage(): void {
    $is_ghcr = ($this->responses[CiProvider::id()] ?? NULL) === CiProvider::GITHUB_ACTIONS;

    $image = $this->getExisting('VORTEX_DB_IMAGE');
    if ($image === '') {
      $image = sprintf('%s%s/%s-database:latest', $is_ghcr ? 'ghcr.io/' : '', $this->responses[OrgMachineName::id()], $this->responses[MachineName::id()]);
    }

    [$host, $repository] = Converter::containerImageParts($image);

    $this->writeSetting('VORTEX_DB_IMAGE', $image);
    $this->writeSetting('VORTEX_DB_DEPOT2', 'registry');
    $this->writeSetting('VORTEX_DB_DEPOT2_REGISTRY_HOST', $host);
    $this->writeSetting('VORTEX_DB_DEPOT2_REGISTRY_REPOSITORY', $repository);

    // The base image is in both registries. A job on GitHub Actions pulls from
    // GitHub's without the pull limit of Docker Hub.
    $base = $this->getSettings()['VORTEX_DB_DEPOT2_REGISTRY_BASE'] ?? '';
    if ($is_ghcr && str_starts_with($base, 'drevops/')) {
      $this->writeSetting('VORTEX_DB_DEPOT2_REGISTRY_BASE', 'ghcr.io/' . $base);
    }
  }

  /**
   * Get the place that a dataset is pulled from when there is no depot.
   *
   * @param string $dataset
   *   The dataset as in variable names, such as 'DB'.
   *
   * @return string
   *   The origin or a hosting environment. An existing project keeps its own
   *   place while its hosting stays the same.
   */
  protected function getPullPlace(string $dataset): string {
    $hosting = $this->responses[HostingProvider::id()] ?? NULL;

    if (!in_array($hosting, [HostingProvider::ACQUIA, HostingProvider::LAGOON], TRUE)) {
      return 'origin';
    }

    $existing = $this->getExisting('VORTEX_' . $dataset . '_PULL_FROM');

    if ($existing !== '' && !str_starts_with($existing, 'depot') && $this->getExisting('VORTEX_HOSTING') === $hosting) {
      return $existing;
    }

    return 'prod';
  }

  /**
   * Get the provider of an origin.
   */
  protected function getOriginProvider(string $dataset): string {
    $existing = $this->getExisting('VORTEX_' . $dataset . '_ORIGIN');

    return in_array($existing, static::ORIGIN_PROVIDERS, TRUE) ? $existing : 'url';
  }

}
