<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\ConfigurationCheck;
use DrevOps\VortexTooling\Container;
use DrevOps\VortexTooling\Contract;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\CopyNote;
use DrevOps\VortexTooling\DatabaseImage;
use DrevOps\VortexTooling\DataFlow;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Form;
use DrevOps\VortexTooling\Decision\Hosting;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Mark;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Decision\Override;
use DrevOps\VortexTooling\Decision\PlaceType;
use DrevOps\VortexTooling\Decision\Reach;
use DrevOps\VortexTooling\Decision\Reason;
use DrevOps\VortexTooling\EnvironmentName;
use DrevOps\VortexTooling\HttpClient;
use DrevOps\VortexTooling\ImageDetails;
use DrevOps\VortexTooling\LoadedCopy;
use DrevOps\VortexTooling\LogFile;
use DrevOps\VortexTooling\LoggedOutput;
use DrevOps\VortexTooling\Setting;
use DrevOps\VortexTooling\Step;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Loads the database, or installs the site, and applies the code to it.
 */
#[AsCommand('provision', 'Load the database, then apply the code to it')]
class ProvisionCommand extends VortexCommand {

  use AcquiaCopyTrait;
  use DatabaseImageTrait;
  use DatabaseSanitizerTrait {
    runStep as protected runLoadOrSanitizeStep;
  }

  /**
   * Steps that pass 'VORTEX_PROVISION_<step>_OPTIONS' to their tool.
   */
  const STEPS_WITH_OPTIONS = [
    'load-db',
    'install-profile',
    'enable-maintenance',
    'set-site-uuid',
    'update-db',
    'clear-cache-after-update',
    'import-config',
    'clear-cache-after-config',
    'enable-modules',
    'run-deploy-hooks',
    'disable-maintenance',
  ];

  /**
   * PHP code that prints what the site's files say, as JSON.
   *
   * It runs in Drush, because the host may not have the files of the container.
   * It also works without a database.
   */
  const SITE_CODE = <<<'PHP'
$root = \Drush\Drush::bootstrapManager()->getRoot();
$setting = (string) \Drupal\Core\Site\Settings::get('config_sync_directory');
$config = $setting === '' ? FALSE : realpath($setting);
$file = $config . '/system.site.yml';
$uuid = is_file($file) ? (string) (\Drupal\Component\Serialization\Yaml::decode((string) file_get_contents($file))['uuid'] ?? '') : NULL;
$modules = array_merge(glob($root . '/modules/custom/*_base', GLOB_ONLYDIR) ?: [], glob($root . '/modules/custom/*_migrate', GLOB_ONLYDIR) ?: []);
print json_encode([
  'environment' => (string) \Drupal\Core\Site\Settings::get('environment'),
  'config_setting' => $setting,
  'config_dir' => is_string($config) && is_dir($config) ? $config : '',
  'has_config' => is_string($config) && (glob($config . '/*.yml') ?: []) !== [],
  'uuid' => $uuid,
  'modules' => array_map('basename', $modules),
  'has_shield' => is_dir($root . '/modules/contrib/shield'),
]);
PHP;

  /**
   * PHP code that prints a hash of each configuration item, as JSON.
   */
  const CONFIG_CODE = <<<'PHP'
$storage = \Drupal::service('config.storage.export');
$hashes = [];
foreach (['', ...$storage->getAllCollectionNames()] as $name) {
  $collection = $storage->createCollection($name);
  foreach ($collection->listAll() as $item) {
    $hashes[ltrim($name . ':' . $item, ':')] = md5(serialize($collection->read($item)));
  }
}
print json_encode($hashes);
PHP;

  #[Setting('VORTEX_PROVISION_FROM', "Get the data first, as 'vortex pull db --from' does, and replace the database with it. Never set in .env", option: 'from')]
  protected string $from = '';

  #[Setting('VORTEX_PROVISION_COPIED_FROM', 'Environment that Acquia has just copied the database from. Only the post-db-copy hook sets it')]
  protected string $copiedFrom = '';

  #[Setting('VORTEX_PROVISION_TYPE', 'Start from a copy (database) or from the install profile (profile)')]
  protected string $type = 'database';

  #[Setting('VORTEX_PROVISION_OVERRIDE_DB', 'Replace the database of an existing site', flags: ['keep-db' => '0'])]
  protected bool $overrideDb = FALSE;

  #[Setting('VORTEX_PROVISION_SANITIZE', 'Sanitize a raw copy after it is loaded. Never on Production', flags: [
    'sanitized' => '1',
    'raw' => '0',
  ])]
  protected bool $sanitize = TRUE;

  #[Setting('VORTEX_PROVISION_FALLBACK_TO_PROFILE', 'Install from the profile when there is no copy')]
  protected bool $hasFallback = FALSE;

  #[Setting('VORTEX_PROVISION_USE_MAINTENANCE_MODE', 'Put the site into maintenance mode while the code is applied')]
  protected bool $usesMaintenance = TRUE;

  #[Setting('VORTEX_PROVISION_POST_OPERATIONS_SKIP', 'Only load the database or install the site')]
  protected bool $isLoadOnly = FALSE;

  #[Setting('VORTEX_PROVISION_CACHE_REBUILD_AFTER_DB_UPDATE_SKIP', 'Do not clear the cache after the database updates')]
  protected bool $skipsCacheClear = FALSE;

  #[Setting('VORTEX_PROVISION_CONFIG_IMPORT_REPEAT', 'Import the configuration again, for updates that change what is imported')]
  protected bool $repeatsImport = FALSE;

  #[Setting('VORTEX_PROVISION_VERIFY_CONFIG_UNCHANGED_AFTER_UPDATE', 'Stop when the database updates change configuration')]
  protected bool $checksUpdates = FALSE;

  #[Setting('VORTEX_PROVISION_VERIFY_CONFIG_UNCHANGED_AFTER_PROVISION', 'Fail when the configuration differs from the exported one at the end')]
  protected bool $checksConfig = FALSE;

  #[Setting('VORTEX_PROVISION_VERIFY_STATUS_REPORT', "Fail when Drupal's status report has errors at the end")]
  protected bool $checksStatus = FALSE;

  #[Setting('VORTEX_PROVISION_VERIFY_STATUS_REPORT_EXCLUDE', 'Keys of the status report to ignore, separated by commas')]
  protected string $ignoredStatus = '';

  #[Setting('VORTEX_PROVISION_SKIP', 'Do nothing')]
  protected bool $isSkipped = FALSE;

  #[Setting('VORTEX_PROVISION_LOG', 'Write the output to provision.log in VORTEX_NOTIFY_LOG_DIR')]
  protected bool $isLogged = FALSE;

  #[Setting('VORTEX_NOTIFY_LOG_DIR', 'Directory with the logs of a deployment')]
  protected string $logDir = './.logs';

  #[Setting('VORTEX_DB_IMAGE', 'Database image that the database container starts from')]
  protected string $image = '';

  #[Setting('DRUPAL_PROFILE', 'Install profile')]
  protected string $profile = 'standard';

  #[Setting('DRUPAL_SITE_NAME', 'Name of an installed site', fallbacks: ['VORTEX_PROJECT'])]
  protected string $siteName = 'Example site';

  #[Setting('DRUPAL_SITE_EMAIL', 'Email address of an installed site')]
  protected string $siteEmail = 'webmaster@example.com';

  /**
   * The command that gets the data for '--from'.
   */
  protected PullDbCommand $pull;

  /**
   * The log, or NULL without one.
   */
  protected ?LogFile $log = NULL;

  /**
   * The copy that Acquia has just made here, or NULL without one.
   */
  protected ?Copy $acquiaCopy = NULL;

  /**
   * Whether the command was started, and not only asked for its steps.
   */
  protected bool $isStarted = FALSE;

  /**
   * What Drush says about the site, keyed by field.
   *
   * @var array<mixed>
   */
  protected array $status = [];

  /**
   * What the site's files say, as SITE_CODE prints it.
   *
   * @var array<mixed>
   */
  protected array $site = [];

  /**
   * Hashes of the configuration before the updates, or NULL without a check.
   *
   * @var array<string>|null
   */
  protected ?array $configBefore = NULL;

  /**
   * What Docker says about the database image. NULL if it is not here.
   */
  protected ?ImageDetails $imageDetails = NULL;

  /**
   * Whether the database container is replaced with a new one from the image.
   */
  protected bool $isRecreating = FALSE;

  /**
   * Whether the site is installed from the profile.
   */
  protected bool $isInstalling = FALSE;

  /**
   * Whether the database is loaded or installed, and not kept.
   */
  protected bool $isFresh = FALSE;

  /**
   * Constructs the command.
   *
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   */
  public function __construct(HttpClient $http = new HttpClient()) {
    // The parent reads the settings of this command.
    $this->pull = new PullDbCommand($http);

    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  public function getAllSettings(): array {
    return [$this->settings, ...array_slice($this->pull->getAllSettings(), 1)];
  }

  /**
   * {@inheritdoc}
   */
  public function run(InputInterface $input, OutputInterface $output): int {
    $this->isStarted = TRUE;

    try {
      return parent::run($input, $output);
    }
    catch (\Throwable $throwable) {
      $this->log?->write('[FAIL] ' . $throwable->getMessage() . PHP_EOL);

      throw $throwable;
    }
    finally {
      $this->log?->finish();
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    parent::configure();

    // The options '--sanitized' and '--raw' are also the pull's.
    $this->getDefinition()->addOptions($this->settings->createOptions());
    $this->setHelp($this->getHelp() . PHP_EOL . '  <info>VORTEX_PROVISION_<step>_OPTIONS</info>' . PHP_EOL . '    More options for the tool of a step, such as VORTEX_PROVISION_IMPORT_CONFIG_OPTIONS. Default: empty');
  }

  /**
   * {@inheritdoc}
   */
  protected function startup(): array {
    $problems = parent::startup();

    if ($this->isLogged && $this->isStarted && !$this->isReporting() && $this->input->getOption('dry-run') !== TRUE) {
      $this->startLog();
    }

    if ($this->isSkipped) {
      return $problems;
    }

    if (!in_array($this->type, ['database', 'profile'], TRUE)) {
      $problems[] = sprintf('VORTEX_PROVISION_TYPE must be database or profile, but it is "%s".', $this->type);
    }

    if ($this->copiedFrom !== '') {
      if (($this->variables->get('AH_SITE_ENVIRONMENT')->value ?? '') === '') {
        $problems[] = 'VORTEX_PROVISION_COPIED_FROM works only on Acquia.';
      }

      if ($this->from !== '') {
        $problems[] = 'VORTEX_PROVISION_COPIED_FROM cannot be used with --from: the database is here already.';
      }
    }

    $allowed = array_map($this->getOptionsVariable(...), self::STEPS_WITH_OPTIONS);

    foreach (preg_grep('/^VORTEX_PROVISION_\w+_OPTIONS$/D', array_keys($this->variables->all())) ?: [] as $name) {
      if (!in_array($name, $allowed, TRUE)) {
        $problems[] = sprintf('%s is not used: no step takes it. Use 1 of %s.', $name, implode(', ', $allowed));
      }
    }

    if ($this->from === '') {
      if ($this->input->getOption('max-age-hours') !== NULL) {
        $problems[] = '--max-age-hours needs --from.';
      }

      if ($this->input->getOption('new') === TRUE) {
        $problems[] = '--new needs --from.';
      }

      if ($this->usesImage() && $this->type === 'database') {
        try {
          DatabaseImage::get($this->variables);
        }
        catch (\UnexpectedValueException $exception) {
          $problems[] = $exception->getMessage();
        }
      }

      return $problems;
    }

    $pull_problems = $this->prepareCommand($this->pull, $this->variables->with(['VORTEX_DB_PULL_FROM' => $this->from]));
    array_push($problems, ...($pull_problems === [] ? $this->pull->choosePlace(new DataFlow($this->variables)) : $pull_problems));

    return array_values(array_unique($problems));
  }

  /**
   * Checks whether the database container starts from a database image.
   *
   * @return bool
   *   TRUE if it does. Production and Acquia never use one.
   */
  protected function usesImage(): bool {
    $variables = $this->variables->all();

    return $this->image !== '' && Location::detect($variables) !== Location::Production && ($variables['AH_SITE_ENVIRONMENT'] ?? '') === '';
  }

  /**
   * Starts to write the output to the log.
   *
   * A problem with the log does not stop the command.
   */
  protected function startLog(): void {
    try {
      $this->log = new LogFile(rtrim($this->logDir, '/') . '/provision.log');
      $this->output = new LoggedOutput($this->output, $this->log);
    }
    catch (\RuntimeException $exception) {
      $this->output->writeln(OutputFormatter::escape('The provision log is not written: ' . $exception->getMessage()));
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function printError(string $text): void {
    $output = $this->output;

    if (!$output instanceof LoggedOutput) {
      parent::printError($text);

      return;
    }

    // Only the first output has a separate output for errors.
    $this->output = $output->output;
    parent::printError($text);
    $this->output = $output;
    $this->log?->write($text . PHP_EOL);
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    if ($this->isSkipped) {
      return parent::collectFacts();
    }

    if ($this->isCopiedByAcquia()) {
      $this->checkIsRequested();
    }

    return $this->createFacts($this->from === '' ? NULL : $this->pull->collectFacts());
  }

  /**
   * {@inheritdoc}
   */
  protected function isCopiedByAcquia(): bool {
    return !$this->isSkipped && $this->from !== '' && $this->pull->isBetweenAcquiaEnvironments();
  }

  /**
   * {@inheritdoc}
   */
  protected function ask(Decision $decision, Facts $facts): ?Facts {
    $pull = $this->from === '' ? NULL : $this->pull->ask($decision, $facts);

    return $pull instanceof Facts ? $this->createFacts($pull) : NULL;
  }

  /**
   * Creates the facts about the site and the data to load.
   *
   * @param \DrevOps\VortexTooling\Decision\Facts|null $pull
   *   The facts about the pull, or NULL without one.
   *
   * @return \DrevOps\VortexTooling\Decision\Facts
   *   The facts.
   */
  protected function createFacts(?Facts $pull): Facts {
    $variables = $this->variables->all();
    $location = Location::detect($variables);
    $is_production = $location === Location::Production;
    $is_acquia = ($variables['AH_SITE_ENVIRONMENT'] ?? '') !== '';
    $is_image = $this->usesImage();

    $this->status = $this->readStatus();
    $this->site = $this->readSite();

    if ($this->copiedFrom !== '') {
      $this->findAcquiaCopy($variables);
    }

    $copy = $pull instanceof Facts || $this->acquiaCopy instanceof Copy ? NULL : $this->findCopy($is_image, $location);
    $this->path = $copy instanceof Copy ? Copy::getDir($this->variables) . '/' . $copy : '';

    // An earlier run can stop between loading a raw copy and sanitizing it.
    $this->isUnsanitized = $this->isInstalled() && !$is_production && $this->createLoadedCopy()->isPending();

    return new Facts(
      Operation::Provision,
      $location,
      hosting: match (TRUE) {
        !$location->isHosting() => Hosting::None,
        $is_acquia => Hosting::Acquia,
        default => Hosting::Lagoon,
      },
      place: $pull?->place,
      placeReach: $pull->placeReach ?? Reach::Available,
      mark: $this->sanitize ? Mark::Sanitized : Mark::Raw,
      isMarkNamed: isset($this->settings->findGiven($this->input)['VORTEX_PROVISION_SANITIZE']),
      pullMark: $pull->mark ?? Mark::Sanitized,
      copy: match (TRUE) {
        $pull instanceof Facts => $pull->copy,
        $this->acquiaCopy instanceof Copy => Mark::Raw,
        $copy instanceof Copy => $copy->sanitized ? Mark::Sanitized : Mark::Raw,
        // The label describes the image, and the data in a container that
        // already runs can differ from it.
        $is_image && $location !== Location::Local => Mark::Raw,
        $this->imageDetails instanceof ImageDetails => $this->imageDetails->getMark(),
        default => NULL,
      },
      isCopyTooOld: (bool) $pull?->isCopyTooOld,
      form: $is_image ? Form::Image : Form::Dump,
      hasDocker: $this->container->hasDocker(),
      // A site that does not start still has Production's data.
      hasData: $this->isInstalled() || $this->acquiaCopy instanceof Copy || ($is_production && $this->hasTables()),
      override: match (TRUE) {
        $this->acquiaCopy instanceof Copy, $this->input->getOption('keep-db') === TRUE => Override::Keep,
        $this->overrideDb => Override::On,
        default => Override::Off,
      },
      isProfile: $this->type === 'profile',
      hasFallback: $this->hasFallback,
      environment: $is_production ? ImportDbCommand::PRODUCTION : '',
    );
  }

  /**
   * Describes the copy that Acquia has just made, and reads the note about it.
   *
   * The note alone decides whether the copy is sanitized, because the copy can
   * also be one that a person started in Acquia's own screens.
   *
   * @param array<string, string> $variables
   *   The variables, keyed by name.
   */
  protected function findAcquiaCopy(array $variables): void {
    // A site that does not start can still have the copied data.
    if (!$this->isInstalled() && !$this->hasTables()) {
      throw new \RuntimeException(sprintf('Acquia copied the database from "%s", but it has no tables. Nothing was changed.', $this->copiedFrom));
    }

    $source = EnvironmentName::detect(['AH_SITE_ENVIRONMENT' => $this->copiedFrom] + $variables)->name;
    $this->acquiaCopy = new Copy(Dataset::Db, $source, FALSE, new \DateTimeImmutable(), 'sql');
    $this->sanitize = (new CopyNote(Dataset::Db, $this->variables))->read(EnvironmentName::findHostingName($variables)) !== Mark::Raw;
  }

  /**
   * Finds the dump to load, and reads what Docker says about the image.
   *
   * @param bool $is_image
   *   Whether the database container starts from an image.
   * @param \DrevOps\VortexTooling\Decision\Location $location
   *   Where the command runs.
   *
   * @return \DrevOps\VortexTooling\Copy|null
   *   The dump that was pulled last. NULL if there is none, or if the image is
   *   used instead.
   */
  protected function findCopy(bool $is_image, Location $location): ?Copy {
    if ($is_image && $location !== Location::Local) {
      return NULL;
    }

    $this->imageDetails = $is_image && $this->type === 'database' && $this->container->hasDocker() ? $this->createImages()->find(DatabaseImage::get($this->variables)) : NULL;

    $dir = Copy::getDir($this->variables);
    $copy = Copy::findPulledLast($dir, Dataset::Db);

    if (!$copy instanceof Copy || !$this->imageDetails instanceof ImageDetails) {
      return $copy;
    }

    // An image that Vortex did not tag has no time, so any dump is newer.
    return (int) filemtime($dir . '/' . $copy) > (int) $this->imageDetails->time?->getTimestamp() ? $copy : NULL;
  }

  /**
   * {@inheritdoc}
   */
  protected function checkConfiguration(Facts $facts): array {
    if ($this->isSkipped) {
      return [];
    }

    $findings = array_merge(parent::checkConfiguration($facts), (new ConfigurationCheck($this->variables))->findProductionImage());

    // The place after '--from' gives the mark of the pull.
    if ($facts->place instanceof PlaceType) {
      array_push($findings, ...$this->pull->checkConfiguration($facts->withMark($facts->pullMark)));
    }

    return $findings;
  }

  /**
   * {@inheritdoc}
   */
  protected function explain(Decision $decision): string {
    $pull_reasons = [
      Reason::NoCopy,
      Reason::WrongMark,
      Reason::CopyTooOld,
      Reason::ChooseEnvironment,
      Reason::NoSuchPlace,
    ];

    if ($this->from !== '' && in_array($decision->reason, $pull_reasons, TRUE)) {
      return $this->pull->explain($decision);
    }

    if ($this->usesImage() && $decision->reason === Reason::NoCopy) {
      return sprintf('There is no image %s here, and no pulled copy in %s. Run "vortex pull db" first, or add --from.', $this->image, Copy::getDir($this->variables));
    }

    return match ($decision->reason) {
      Reason::NoCopy => sprintf('There is no pulled copy in %s. Run "vortex pull db" first, add --from, or set VORTEX_PROVISION_FALLBACK_TO_PROFILE=1 to install from the profile.', Copy::getDir($this->variables)),
      Reason::WrongMark => sprintf('%s is sanitized, and --raw needs real data. Run "vortex pull db --raw" first, or add --from.', $this->path === '' ? 'The image ' . $this->image : $this->path),
      default => parent::explain($decision),
    };
  }

  /**
   * {@inheritdoc}
   */
  protected function describe(Decision $decision, Facts $facts): array {
    $details = parent::describe($decision, $facts);

    if ($this->isSkipped) {
      return $details;
    }

    $details['Database'] = $this->describeDatabase();

    if ($this->isCopiedByAcquia()) {
      $details['Data'] = $this->describeAcquiaData();
    }

    if ($facts->place instanceof PlaceType) {
      $details += $this->pull->describePlace();
    }
    elseif ($this->isRecreating && $this->imageDetails?->copy instanceof Copy) {
      $details['Copy'] = (string) $this->imageDetails->copy;
    }

    return $details + [
      'Site' => $this->isInstalled() ? 'found' : 'not found',
      'Configuration' => $this->getSiteText('config_dir') . ($this->hasConfig() ? '' : ', which has none'),
      'Environment' => $this->getSiteText('environment'),
      'Drupal' => $this->getStatusText('drupal-version'),
      'Drush' => $this->getStatusText('drush-version'),
    ];
  }

  /**
   * Describes what happens to the site's database.
   *
   * @return string
   *   The description, with the path of the copy if one is loaded.
   */
  protected function describeDatabase(): string {
    return match (TRUE) {
      $this->isCopiedByAcquia() => "replaced by Acquia's copy",
      $this->acquiaCopy instanceof Copy => sprintf('kept, and counts as loaded: Acquia copied it from %s', $this->copiedFrom),
      $this->isInstalling => 'installed from the profile ' . $this->profile,
      $this->path !== '' => 'loaded from ' . $this->path,
      $this->isRecreating => 'replaced with the one in the image ' . $this->image,
      $this->isFresh => 'kept, and counts as loaded: it came with the image ' . $this->image,
      $this->isUnsanitized => 'kept, and sanitized, because an earlier run stopped before that',
      default => 'kept',
    };
  }

  /**
   * {@inheritdoc}
   */
  protected function getLoadedName(): string {
    if ($this->acquiaCopy instanceof Copy) {
      return (string) $this->acquiaCopy;
    }

    return $this->path === '' ? (string) ($this->createImages()->find(DatabaseImage::get($this->variables))->copy ?? $this->image) : basename($this->path);
  }

  /**
   * {@inheritdoc}
   */
  protected function getCopy(): string {
    if ($this->isSkipped) {
      return '';
    }

    if ($this->isCopiedByAcquia()) {
      return $this->pull->getCopy() . ', ' . $this->describeAcquiaData();
    }

    // The approval of a database that is kept does not count for replacing it.
    return $this->from === '' ? $this->describeDatabase() : 'loaded from ' . $this->pull->getCopy();
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    if ($this->isSkipped) {
      $this->output->writeln('Skipped, because VORTEX_PROVISION_SKIP is 1.');

      return;
    }

    if ($this->isCopiedByAcquia()) {
      $this->listNoteStep(Dataset::Db);

      return;
    }

    $facts = $this->decidedFacts;
    $has_copy = $facts->copy instanceof Mark;
    $is_replacing = !$facts->hasData || $facts->override === Override::On;
    $is_fallback = FALSE;

    if ($facts->place instanceof PlaceType) {
      $this->path = $this->pull->getPath();
      $this->isInstalling = FALSE;
      // A sanitized copy of an image from an origin is a dump, with a path.
      $this->isRecreating = $this->path === '' && ($facts->place === PlaceType::ImageDepot || $facts->place === PlaceType::ImageOrigin);
    }
    else {
      $is_image = $facts->form === Form::Image && !$facts->isProfile;

      // A person's machine uses what was pulled last, unless '--keep-db' keeps
      // the database that is there.
      if ($is_image && $facts->location === Location::Local) {
        $is_replacing = !$facts->hasData || $facts->override !== Override::Keep;
        $this->isRecreating = $is_replacing && $this->path === '';
      }

      $is_missing = $is_image && $facts->location !== Location::Local ? !$facts->hasData : $is_replacing && !$has_copy;
      $is_fallback = !$facts->isProfile && $is_missing;
      $this->isInstalling = $is_fallback || ($facts->isProfile && $is_replacing);

      if ($is_fallback && !$facts->hasFallback) {
        throw new \RuntimeException(sprintf('The database that came with the image %s has no working site. Nothing was changed.', $this->image));
      }

      if ($facts->isProfile || !$is_replacing) {
        $this->path = '';
      }

      if ($this->path !== '') {
        $this->checkDump();
      }
    }

    $this->isFresh = $this->isInstalling || $this->acquiaCopy instanceof Copy || $this->decision->data instanceof Mark;

    if ($this->isFresh) {
      $this->isUnsanitized = $this->isInstalling || $facts->copy === Mark::Raw;
    }

    if (!$this->sanitize || $facts->location === Location::Production) {
      $this->isUnsanitized = FALSE;
    }

    if (!$this->isFresh && !$this->isInstalled()) {
      throw new \RuntimeException("Production's database has tables, but the site does not start. Nothing was changed. Fix the site, or set VORTEX_PROVISION_OVERRIDE_DB=1 to replace the database.");
    }

    $this->passFreshness();

    if ($this->acquiaCopy instanceof Copy) {
      $this->listCopiedSteps((string) $this->acquiaCopy);
    }

    $this->listLoadSteps($is_fallback);

    if ($is_fallback || $this->isLoadOnly) {
      if ($this->isUnsanitized && !$this->isInstalling) {
        $this->listSanitizeSteps();
      }

      if ($this->steps === []) {
        $this->output->writeln('The database is kept and VORTEX_PROVISION_POST_OPERATIONS_SKIP is 1, so there is nothing to do.');
      }

      return;
    }

    $this->listApplySteps();
  }

  /**
   * Tells the site and the project's scripts whether the database is fresh.
   *
   * A deploy step can use it to load more data only into a fresh database.
   */
  protected function passFreshness(): void {
    $this->overrideDb = $this->isFresh;
    $this->variables = $this->variables->with(['VORTEX_PROVISION_OVERRIDE_DB' => $this->isFresh ? '1' : '0']);
    $this->container = new Container($this->variables);
  }

  /**
   * Lists the steps that take over the database that Acquia copied.
   *
   * @param string $name
   *   The name of the copy.
   */
  protected function listCopiedSteps(string $name): void {
    $note = new CopyNote(Dataset::Db, $this->variables);
    $loaded = $this->createLoadedCopy();

    // This goes first, because a note that stays can decide about another copy.
    if ($note->exists()) {
      $this->step('remove-note', 'Remove the note about the copy', $note->remove(...), changes: 'the note', contract: new Contract($note->path . ' does not exist', static fn(): bool => !$note->exists()));
    }

    $this->step('remember-copy', "Write the copy's name into the database", static fn() => $loaded->remember($name), changes: 'the database', contract: new Contract(
      sprintf('the table %s has the name %s', LoadedCopy::TABLE, $name),
      static fn(): bool => $loaded->recall() === $name,
      ['VORTEX_STEP_COPY' => $name],
    ));
  }

  /**
   * Lists the steps that bring the database.
   *
   * @param bool $is_fallback
   *   Whether the profile is installed because there is no copy.
   */
  protected function listLoadSteps(bool $is_fallback): void {
    if ($this->decidedFacts->place instanceof PlaceType) {
      $this->takeSteps($this->pull);
    }

    if ($this->isRecreating) {
      $this->step('recreate-db', sprintf('Replace the database container and its volume, and start from the image %s', $this->image), $this->recreateDatabase(...), changes: 'the database', contract: new Contract(sprintf('the site starts with the database in the image %s', $this->image), $this->isStarting(...)));
    }

    if ($this->path !== '') {
      $name = basename($this->path);
      $loaded = $this->createLoadedCopy();

      $this->step('load-db', 'Drop the tables and load ' . $name, function () use ($loaded, $name): void {
        $this->load($this->getOptions('load-db'));
        $loaded->remember($name);
      }, changes: 'the database', contract: new Contract(
        sprintf('the database has tables, and the table %s has the name %s', LoadedCopy::TABLE, $name),
        fn(): bool => $this->hasTables() && $loaded->recall() === $name,
        ['VORTEX_STEP_FILE' => $this->path, 'VORTEX_STEP_COPY' => $name],
      ));
    }

    if ($this->isInstalling) {
      $this->step('install-profile', 'Drop the tables and install the site from the profile ' . $this->profile, fn() => $this->installProfile($is_fallback), changes: 'the database', contract: $this->createStartContract());
    }
  }

  /**
   * Lists the steps that apply the code to the database.
   */
  protected function listApplySteps(): void {
    if ($this->usesMaintenance) {
      $this->step('enable-maintenance', 'Put the site into maintenance mode', fn(): string => $this->drush('maint:set', '1', ...$this->getOptions('enable-maintenance')), changes: 'the database', contract: $this->createMaintenanceContract(TRUE));
    }

    $uuid = $this->findSiteUuid();

    if ($uuid !== NULL) {
      $this->step('set-site-uuid', "Set the site's UUID to the one of the exported configuration", fn(): string => $this->drush('config:set', 'system.site', 'uuid', $uuid, ...$this->getOptions('set-site-uuid')), changes: 'the database', contract: new Contract(
        'the UUID of the site is ' . $uuid,
        fn(): bool => trim($this->drushQuietly('config:get', 'system.site', 'uuid', '--format=string')) === $uuid,
        ['VORTEX_STEP_UUID' => $uuid],
      ));
    }

    $this->step('update-db', 'Run the database updates', fn(): string => $this->drush('updatedb', '--no-cache-clear', ...$this->getOptions('update-db')), changes: 'the database', contract: new Contract(
      $this->checksUpdates() ? 'no database update is left, and the updates did not change configuration' : 'no database update is left',
      $this->checkUpdates(...),
    ));

    if (!$this->skipsCacheClear) {
      $this->step('clear-cache-after-update', 'Clear the cache', fn(): string => $this->drush('cache:rebuild', ...$this->getOptions('clear-cache-after-update')), changes: 'the cache', contract: $this->createStartContract());
    }

    if ($this->hasConfig()) {
      $this->step('import-config', 'Import the configuration', $this->importConfig(...), changes: 'the database', contract: new Contract('the site has every configuration item of the code', $this->hasEveryConfig(...)));
    }

    $this->step('clear-cache-after-config', 'Clear the cache', fn(): string => $this->drush('cache:rebuild', ...$this->getOptions('clear-cache-after-config')), changes: 'the cache', contract: $this->createStartContract());

    $modules = $this->findModules();
    $this->step('enable-modules', 'Enable ' . implode(', ', $modules), function () use ($modules): void {
      foreach ($modules as $module) {
        $this->drush('pm:install', $module, ...$this->getOptions('enable-modules'));
      }
    }, changes: 'the database', contract: new Contract(
      implode(', ', $modules) . (count($modules) === 1 ? ' is enabled' : ' are enabled'),
      fn(): bool => array_diff($modules, $this->findEnabledModules()) === [],
      ['VORTEX_STEP_MODULES' => implode(' ', $modules)],
    ));

    $this->step('run-deploy-hooks', 'Run the deploy hooks and the deploy steps', fn(): string => $this->drush('deploy:hook', ...$this->getOptions('run-deploy-hooks')), changes: 'the database', contract: new Contract('no deploy hook is left', fn(): bool => $this->hasNoRows('deploy:hook-status')));

    if ($this->isUnsanitized || ($this->isFresh && $this->sanitize && $this->decidedFacts->location !== Location::Production)) {
      $this->listSanitizeSteps();
    }

    if ($this->usesMaintenance) {
      $this->step('disable-maintenance', 'Take the site out of maintenance mode', fn(): string => $this->drush('maint:set', '0', ...$this->getOptions('disable-maintenance')), changes: 'the database', contract: $this->createMaintenanceContract(FALSE));
    }

    // The contract does the check, so that a script cannot replace it.
    if ($this->checksConfig && $this->hasConfig()) {
      $this->step('check-config', 'Compare the configuration with the exported one', static fn(): null => NULL, contract: new Contract('no configuration item differs from the exported one', $this->checkConfig(...)));
    }

    if ($this->checksStatus) {
      $this->step('check-status', "Check Drupal's status report", static fn(): null => NULL, contract: new Contract("Drupal's status report has no errors", $this->checkStatus(...)));
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function runSteps(): void {
    // The project's scripts for the whole command do not run either.
    if ($this->isSkipped) {
      return;
    }

    $start = time();
    parent::runSteps();
    $seconds = time() - $start;

    $this->output->writeln(sprintf('Finished in %dm %ds.', intdiv($seconds, 60), $seconds % 60));
  }

  /**
   * {@inheritdoc}
   */
  protected function runStep(Step $step, ?string $script): void {
    if ($step->name === 'update-db' && $this->checksUpdates()) {
      $this->configBefore = $this->readConfig();
    }

    $this->runLoadOrSanitizeStep($step, $script);
  }

  /**
   * Installs the site from the profile.
   *
   * @param bool $is_fallback
   *   Whether the profile is installed because there is no copy. The site then
   *   has none of the exported configuration.
   */
  protected function installProfile(bool $is_fallback): void {
    try {
      $this->drush('sql:drop');
    }
    catch (\RuntimeException $exception) {
      // The installer creates a database that does not exist yet.
      $this->output->writeln(OutputFormatter::escape($exception->getMessage()));
    }

    $arguments = [
      $this->profile,
      '--site-name=' . $this->siteName,
      '--site-mail=' . $this->siteEmail,
      '--account-name=admin',
      // Drush prints a password that it generates itself.
      '--account-pass=' . bin2hex(random_bytes(16)),
      'install_configure_form.enable_update_status_module=NULL',
      'install_configure_form.enable_update_status_emails=NULL',
    ];

    if ($this->adminEmail !== '') {
      $arguments[] = '--account-mail=' . $this->adminEmail;
    }

    if (!$is_fallback && $this->hasConfig()) {
      $arguments[] = '--existing-config';
    }

    $this->drush('site:install', ...$arguments, ...$this->getOptions('install-profile'));

    if (!$is_fallback) {
      return;
    }

    if (($this->site['has_shield'] ?? FALSE) === TRUE) {
      $this->drush('pm:install', 'shield');
    }
    else {
      $this->output->writeln('Shield is not available, so the site is not protected.');
    }
  }

  /**
   * Imports the configuration.
   */
  protected function importConfig(): void {
    $options = $this->getOptions('import-config');
    $this->drush('config:import', ...$options);

    if ($this->repeatsImport) {
      $this->drush('config:import', ...$options);
    }

    // The first import only turns the splits on.
    // @see https://www.drupal.org/project/drupal/issues/3241439
    if (in_array('config_split', $this->findEnabledModules(), TRUE)) {
      $this->drush('config:import', ...$options);
    }
  }

  /**
   * Checks the database after the updates.
   *
   * @return bool
   *   TRUE if no update is left. A change of the configuration throws, when the
   *   project checks for it.
   */
  protected function checkUpdates(): bool {
    if (!$this->hasNoRows('updatedb:status')) {
      return FALSE;
    }

    if ($this->configBefore === NULL) {
      return TRUE;
    }

    $after = $this->readConfig();
    $changed = array_keys(array_diff_assoc($this->configBefore, $after) + array_diff_assoc($after, $this->configBefore));

    if ($changed !== []) {
      sort($changed);

      throw new \RuntimeException(sprintf("Configuration was changed by database updates: %s. Review the update hooks, and export the updated configuration.", implode(', ', $changed)));
    }

    return TRUE;
  }

  /**
   * Reads a hash of each configuration item.
   *
   * @return array<string>
   *   The hashes, keyed by the name of the item.
   */
  protected function readConfig(): array {
    return array_filter($this->readJson('php:eval', self::CONFIG_CODE), is_string(...));
  }

  /**
   * Checks whether the updates may not change configuration.
   *
   * @return bool
   *   TRUE if the project checks for it and has configuration.
   */
  protected function checksUpdates(): bool {
    return $this->checksUpdates && $this->hasConfig();
  }

  /**
   * Checks whether the site has every configuration item of the code.
   *
   * An item can still differ from the exported one, because a module can change
   * an item when it is saved.
   *
   * @return bool
   *   TRUE if no item is only in the code.
   */
  protected function hasEveryConfig(): bool {
    return trim($this->drushQuietly('config:status', '--state=Only in sync dir', '--format=list')) === '';
  }

  /**
   * Checks that the configuration is the exported one.
   *
   * Items that are only in the database or only in the code are allowed.
   *
   * @return bool
   *   TRUE if it is. A difference throws.
   */
  protected function checkConfig(): bool {
    $different = trim($this->drushQuietly('config:status', '--state=Different', '--format=list'));

    if ($different !== '') {
      throw new \RuntimeException(sprintf('Configuration was changed by post-provision operations: %s. Review the changes, and export the updated configuration.', $this->joinLines($different)));
    }

    return TRUE;
  }

  /**
   * Checks Drupal's status report.
   *
   * @return bool
   *   TRUE if it has no errors. An error throws.
   */
  protected function checkStatus(): bool {
    $ignored = $this->ignoredStatus === '' ? [] : ['--ignore=' . $this->ignoredStatus];
    $errors = trim($this->drushQuietly('core:requirements', '--severity=2', '--field=title', '--format=list', ...$ignored));

    if ($errors !== '') {
      throw new \RuntimeException(sprintf("The status report has errors: %s. Review them with 'drush core:requirements'. Ignore an accepted one with VORTEX_PROVISION_VERIFY_STATUS_REPORT_EXCLUDE.", $this->joinLines($errors)));
    }

    return TRUE;
  }

  /**
   * Joins the lines of a list with commas.
   *
   * @param string $lines
   *   The lines.
   *
   * @return string
   *   The list on 1 line.
   */
  protected function joinLines(string $lines): string {
    return implode(', ', array_map(trim(...), preg_split('/\R/', $lines) ?: []));
  }

  /**
   * Creates the contract of a step after which the site has to start.
   *
   * @return \DrevOps\VortexTooling\Contract
   *   The contract.
   */
  protected function createStartContract(): Contract {
    return new Contract('the site starts', $this->isStarting(...));
  }

  /**
   * Creates the contract of a step that changes the maintenance mode.
   *
   * @param bool $is_on
   *   Whether the mode has to be on.
   *
   * @return \DrevOps\VortexTooling\Contract
   *   The contract.
   */
  protected function createMaintenanceContract(bool $is_on): Contract {
    return new Contract('maintenance mode is ' . ($is_on ? 'on' : 'off'), fn(): bool => trim($this->drushQuietly('maint:get')) === ($is_on ? '1' : '0'));
  }

  /**
   * Checks whether a Drush command that prints a list prints none.
   *
   * @param string $command
   *   The Drush command.
   *
   * @return bool
   *   TRUE if the list is empty.
   */
  protected function hasNoRows(string $command): bool {
    return in_array(trim($this->drushQuietly($command, '--format=json')), ['', '[]', '{}'], TRUE);
  }

  /**
   * Finds the enabled modules.
   *
   * @return list<string>
   *   The machine names.
   */
  protected function findEnabledModules(): array {
    return array_map(strval(...), array_keys($this->readJson('pm:list', '--status=enabled', '--type=module', '--fields=name', '--format=json')));
  }

  /**
   * Finds the modules that have to be enabled before the deploy hooks run.
   *
   * @return list<string>
   *   The machine names.
   */
  protected function findModules(): array {
    $modules = $this->site['modules'] ?? [];

    // The names of the project's own modules start with its prefix.
    return ['deploy_steps', ...array_values(array_filter(is_array($modules) ? $modules : [], is_string(...)))];
  }

  /**
   * Finds the site's UUID in the exported configuration.
   *
   * @return string|null
   *   The UUID, or NULL if the configuration has no 'system.site'.
   */
  protected function findSiteUuid(): ?string {
    $uuid = $this->hasConfig() ? $this->site['uuid'] ?? NULL : NULL;

    if ($uuid === '') {
      throw new \RuntimeException(sprintf('Could not read site UUID from %s/system.site.yml. Nothing was changed.', $this->getSiteText('config_dir')));
    }

    return is_string($uuid) ? $uuid : NULL;
  }

  /**
   * Checks whether the project has exported configuration.
   *
   * @return bool
   *   TRUE if it does.
   */
  protected function hasConfig(): bool {
    return ($this->site['has_config'] ?? FALSE) === TRUE;
  }

  /**
   * Checks whether the site was installed before the command.
   *
   * @return bool
   *   TRUE if it started then.
   */
  protected function isInstalled(): bool {
    return $this->getStatusText('bootstrap') === 'Successful';
  }

  /**
   * Checks whether the site starts now.
   *
   * @return bool
   *   TRUE if it does.
   */
  protected function isStarting(): bool {
    return ($this->readStatus()['bootstrap'] ?? '') === 'Successful';
  }

  /**
   * Reads what Drush says about the site.
   *
   * @return array<mixed>
   *   Values keyed by field. Empty if Drush fails, as with a broken database.
   */
  protected function readStatus(): array {
    try {
      return $this->readJson('status', '--fields=bootstrap,drupal-version,drush-version', '--format=json');
    }
    catch (\RuntimeException) {
      return [];
    }
  }

  /**
   * Reads what the site's files say.
   *
   * @return array<mixed>
   *   Values keyed by name.
   */
  protected function readSite(): array {
    $site = $this->readJson('php:eval', self::SITE_CODE);

    if (($site['config_setting'] ?? '') === '') {
      throw new \RuntimeException('Config directory was not found in the Drupal settings. Nothing was changed.');
    }

    if (($site['config_dir'] ?? '') === '') {
      $setting = $site['config_setting'];

      throw new \RuntimeException(sprintf('Config directory "%s" does not exist. Nothing was changed.', is_string($setting) ? $setting : ''));
    }

    return $site;
  }

  /**
   * Runs a Drush command that prints JSON.
   *
   * @param string ...$arguments
   *   The Drush command and its arguments.
   *
   * @return array<mixed>
   *   The values.
   */
  protected function readJson(string ...$arguments): array {
    $values = json_decode($this->drushQuietly(...$arguments), TRUE);

    return is_array($values) ? $values : throw new \RuntimeException(sprintf('Drush command "%s" printed no JSON.', $arguments[0] ?? ''));
  }

  /**
   * Gets a value of the site's files as text.
   *
   * @param string $name
   *   The name in SITE_CODE.
   *
   * @return string
   *   The value, or an empty string without one.
   */
  protected function getSiteText(string $name): string {
    $value = $this->site[$name] ?? '';

    return is_string($value) ? $value : '';
  }

  /**
   * Gets a value of the site's status as text.
   *
   * @param string $field
   *   The field.
   *
   * @return string
   *   The value, or 'unknown' without one.
   */
  protected function getStatusText(string $field): string {
    $value = $this->status[$field] ?? '';

    return is_string($value) && $value !== '' ? $value : 'unknown';
  }

  /**
   * Gets the variable with more options for the tool of a step.
   *
   * @param string $step
   *   The name of the step.
   *
   * @return string
   *   The variable name.
   */
  protected function getOptionsVariable(string $step): string {
    return sprintf('VORTEX_PROVISION_%s_OPTIONS', strtoupper(str_replace('-', '_', $step)));
  }

  /**
   * Gets more options for the tool of a step.
   *
   * @param string $step
   *   The name of the step.
   *
   * @return list<string>
   *   The options. Spaces separate them, except inside quotes.
   */
  protected function getOptions(string $step): array {
    preg_match_all('/(?:[^\s"\']|"[^"]*"|\'[^\']*\')+/', $this->variables->get($this->getOptionsVariable($step))->value ?? '', $matches);

    return array_map(static fn(string $option): string => (string) preg_replace('/"([^"]*)"|\'([^\']*)\'/', '$1$2', $option), $matches[0]);
  }

}
