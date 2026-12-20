<?php

declare(strict_types=1);

namespace Drupal\ys_base\Plugin\DeployStep;

use DrevOps\EnvironmentDetector\Environment;
use Drupal\Core\DrupalKernelInterface;
// phpcs:ignore #;< STORYBOOK
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
// phpcs:ignore #;> STORYBOOK
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\ModuleInstallerInterface;
// phpcs:ignore #;< MODULE_HTTP_RESPONSE_HEADERS
use Drupal\Core\Recipe\Recipe;
use Drupal\Core\Recipe\RecipeRunner;
// phpcs:ignore #;> MODULE_HTTP_RESPONSE_HEADERS
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\deploy_steps\Attribute\DeployStep;
use Drupal\deploy_steps\DeployStepBase;
use Drupal\deploy_steps\DeployStepInterface;
use Drupal\deploy_steps\EnvironmentTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Sets up the development and demo environment on non-production deploys.
 *
 * Runs in the PRE phase so the modules it enables are picked up by the
 * `deploy:hook` body that follows: their run-once `hook_deploy_NAME()` fire in
 * the same deploy, with no second `deploy:hook` run. Idempotent - module
 * installs skip already-enabled modules - so it is safe on every deploy.
 *
 * @codeCoverageIgnore
 */
#[DeployStep(
  id: 'ys_base_development_setup',
  label: new TranslatableMarkup('Development and demo environment setup'),
  weight: 0,
  phase: DeployStepInterface::PHASE_PRE,
)]
final class EnableDevelopmentModulesDeployStep extends DeployStepBase {

  use EnvironmentTrait;

  /**
   * The module installer.
   */
  protected ModuleInstallerInterface $moduleInstaller;

  /**
   * The module handler.
   */
  protected ModuleHandlerInterface $moduleHandler;

  /**
   * The Drupal kernel.
   */
  protected DrupalKernelInterface $kernel;
  // phpcs:ignore #;< MODULE_HTTP_RESPONSE_HEADERS

  /**
   * The Drupal application root.
   */
  protected string $appRoot;
  // phpcs:ignore #;> MODULE_HTTP_RESPONSE_HEADERS
  // phpcs:ignore #;< STORYBOOK

  /**
   * The key value store factory.
   */
  protected KeyValueFactoryInterface $keyValueFactory;
  // phpcs:ignore #;> STORYBOOK

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->moduleInstaller = $container->get('module_installer');
    $instance->moduleHandler = $container->get('module_handler');
    $instance->kernel = $container->get('kernel');
    // phpcs:ignore #;< MODULE_HTTP_RESPONSE_HEADERS
    $app_root = $container->getParameter('app.root');
    $instance->appRoot = is_string($app_root) ? $app_root : '';
    // phpcs:ignore #;> MODULE_HTTP_RESPONSE_HEADERS
    // phpcs:ignore #;< STORYBOOK
    $instance->keyValueFactory = $container->get('keyvalue');
    // phpcs:ignore #;> STORYBOOK

    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function skip(): ?string {
    return $this->environment() === Environment::PRODUCTION ? 'production environment' : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function run(): void {
    $this->configFactory->getEditable('system.site')->set('name', 'YOURSITE')->save();

    // Use the core Navigation module as the administration interface and remove
    // the classic Toolbar so the two admin systems never run at once. Uninstall
    // only when Toolbar is actually enabled - it is absent on a re-provision or
    // a navigation-based database - while a genuine uninstall failure still
    // aborts.
    $this->moduleInstaller->install([
      'navigation',
      // phpcs:ignore #;< STORYBOOK
      'storybook',
      // phpcs:ignore #;> STORYBOOK
    ]);
    if ($this->moduleHandler->moduleExists('toolbar')) {
      $this->moduleInstaller->uninstall(['toolbar']);
    }
    // phpcs:ignore #;< CUSTOM_MODULE_SEARCH

    // The 'ys_search' install hook uninstalls core Search while 'ys_search' is
    // still installing, and the installer then invokes 'hook_modules_installed'
    // with a module list that still has Search. Removing Search up front
    // leaves that hook nothing stale to call.
    if ($this->moduleHandler->moduleExists('search')) {
      $this->moduleInstaller->uninstall(['search']);
    }
    // phpcs:ignore #;> CUSTOM_MODULE_SEARCH

    // phpcs:ignore #;< STORYBOOK
    // Storybook renders every story through Drupal, so recompiling templates on
    // each request shows component edits without a cache rebuild. Only the
    // development settings change: 'drush theme:dev' also writes aggregation
    // settings that would appear in exported configuration.
    if ($this->environment() === Environment::LOCAL) {
      $this->keyValueFactory->get('development_settings')->setMultiple([
        'twig_debug' => TRUE,
        'twig_cache_disable' => TRUE,
        'disable_rendered_output_cache_bins' => TRUE,
      ]);

      // The development settings are applied when the container is compiled,
      // so the next request compiles a new container.
      $this->kernel->invalidateContainer();
    }
    // phpcs:ignore #;> STORYBOOK

    // phpcs:ignore #;< MODULES
    $this->moduleInstaller->install([
      'coffee',
      'config_split',
      'config_update',
      'media',
      'diff',
      'entity_usage',
      'environment_indicator',
      'field_group',
      'linkit',
      'menu_trail_by_path',
      'metatag',
      'navigation_extra_tools',
      'pathauto',
      'redirect',
      'rename_admin_paths',
      'reroute_email',
      'robotstxt',
      'scheduled_transitions',
      'schema_metatag',
      'shield',
      'stage_file_proxy',
      'views_bulk_operations',
      'xmlsitemap',
    ]);
    // phpcs:ignore #;> MODULES

    // phpcs:ignore #;< MODULE_HTTP_RESPONSE_HEADERS
    // The recipe imports only the safe sample headers of the module. A re-run
    // creates only missing headers, so edited headers keep their values.
    RecipeRunner::processRecipe(Recipe::createFromDirectory(dirname($this->appRoot) . '/recipes/http_response_headers'));
    // phpcs:ignore #;> MODULE_HTTP_RESPONSE_HEADERS

    // phpcs:ignore #;< MODULE_GIN
    // The module installs above rebuild the container. The theme installer
    // writes 'core.extension' through its own config factory, so one from the
    // original container would drop the modules installed since.
    $container = $this->kernel->getContainer();
    $container->get('theme_installer')->install(['gin']);
    $container->get('config.factory')->getEditable('system.theme')->set('admin', 'gin')->save();
    // phpcs:ignore #;> MODULE_GIN

    // phpcs:ignore #;< SERVICE_CACHE
    $this->moduleInstaller->install(['redis']);
    // phpcs:ignore #;> SERVICE_CACHE

    // phpcs:ignore #;< SERVICE_ANTIVIRUS
    $this->moduleInstaller->install(['clamav']);
    $this->configFactory->getEditable('clamav.settings')->set('mode_daemon_tcpip.hostname', 'clamav')->save();
    // phpcs:ignore #;> SERVICE_ANTIVIRUS

    // phpcs:ignore #;< SERVICE_SEARCH
    $this->moduleInstaller->install(['search_api', 'search_api_solr']);
    // phpcs:ignore #;> SERVICE_SEARCH

    // phpcs:ignore #;< MODULE_SDC_DEVEL
    $this->moduleInstaller->install(['sdc_devel']);
    // phpcs:ignore #;> MODULE_SDC_DEVEL

    // phpcs:ignore #;< MODULE_DEVEL
    $this->moduleInstaller->install(['devel']);
    // phpcs:ignore #;> MODULE_DEVEL

    // phpcs:ignore #;< CUSTOM_MODULE_SEARCH
    $this->moduleInstaller->install(['ys_search']);
    // phpcs:ignore #;> CUSTOM_MODULE_SEARCH

    // phpcs:ignore #;< CUSTOM_MODULE_DEMO
    $this->moduleInstaller->install(['ys_demo']);
    // phpcs:ignore #;> CUSTOM_MODULE_DEMO

    // phpcs:ignore #;< MODULE_GENERATED_CONTENT
    // The module creates its content while it installs, and only when
    // GENERATED_CONTENT_CREATE is set, so it installs after the modules that
    // supply the generated content plugins.
    if (getenv('DRUPAL_GENERATED_CONTENT_SKIP') !== '1') {
      putenv('GENERATED_CONTENT_CREATE=1');
    }

    $this->moduleInstaller->install(['generated_content']);
    putenv('GENERATED_CONTENT_CREATE');
    // phpcs:ignore #;> MODULE_GENERATED_CONTENT
  }

}
