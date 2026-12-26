<?php

declare(strict_types=1);

namespace Drupal\the_force_base\Plugin\DeployStep;

use DrevOps\EnvironmentDetector\Environment;
use Drupal\Core\DrupalKernelInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\ModuleInstallerInterface;
use Drupal\Core\Recipe\Recipe;
use Drupal\Core\Recipe\RecipeRunner;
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
  id: 'the_force_base_development_setup',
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

  /**
   * The Drupal application root.
   */
  protected string $appRoot;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->moduleInstaller = $container->get('module_installer');
    $instance->moduleHandler = $container->get('module_handler');
    $instance->kernel = $container->get('kernel');
    $app_root = $container->getParameter('app.root');
    $instance->appRoot = is_string($app_root) ? $app_root : '';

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
    $this->configFactory->getEditable('system.site')->set('name', 'New hope')->save();

    // Use the core Navigation module as the administration interface and remove
    // the classic Toolbar so the two admin systems never run at once. Uninstall
    // only when Toolbar is actually enabled - it is absent on a re-provision or
    // a navigation-based database - while a genuine uninstall failure still
    // aborts.
    $this->moduleInstaller->install([
      'navigation',
    ]);
    if ($this->moduleHandler->moduleExists('toolbar')) {
      $this->moduleInstaller->uninstall(['toolbar']);
    }

    // The 'the_force_search' install hook uninstalls core Search while 'the_force_search' is
    // still installing, and the installer then invokes 'hook_modules_installed'
    // with a module list that still has Search. Removing Search up front
    // leaves that hook nothing stale to call.
    if ($this->moduleHandler->moduleExists('search')) {
      $this->moduleInstaller->uninstall(['search']);
    }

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

    // The recipe imports only the safe sample headers of the module. A re-run
    // creates only missing headers, so edited headers keep their values.
    RecipeRunner::processRecipe(Recipe::createFromDirectory(dirname($this->appRoot) . '/recipes/http_response_headers'));

    // The module installs above rebuild the container. The theme installer
    // writes 'core.extension' through its own config factory, so one from the
    // original container would drop the modules installed since.
    $container = $this->kernel->getContainer();
    $container->get('theme_installer')->install(['gin']);
    $container->get('config.factory')->getEditable('system.theme')->set('admin', 'gin')->save();

    $this->moduleInstaller->install(['redis']);

    $this->moduleInstaller->install(['clamav']);
    $this->configFactory->getEditable('clamav.settings')->set('mode_daemon_tcpip.hostname', 'clamav')->save();

    $this->moduleInstaller->install(['search_api', 'search_api_solr']);

    $this->moduleInstaller->install(['sdc_devel']);

    $this->moduleInstaller->install(['devel']);

    $this->moduleInstaller->install(['the_force_search']);

    $this->moduleInstaller->install(['the_force_demo']);

    // The module creates its content while it installs, and only when
    // GENERATED_CONTENT_CREATE is set, so it installs after the modules that
    // supply the generated content plugins.
    if (getenv('DRUPAL_GENERATED_CONTENT_SKIP') !== '1') {
      putenv('GENERATED_CONTENT_CREATE=1');
    }

    $this->moduleInstaller->install(['generated_content']);
    putenv('GENERATED_CONTENT_CREATE');
  }

}
