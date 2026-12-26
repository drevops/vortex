<?php

declare(strict_types=1);

namespace Drupal\sw_base\Plugin\DeployStep;

use DrevOps\EnvironmentDetector\Environment;
use Drupal\Core\Recipe\Recipe;
use Drupal\Core\Recipe\RecipeRunner;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\deploy_steps\Attribute\DeployStep;
use Drupal\deploy_steps\DeployStepBase;
use Drupal\deploy_steps\DeployStepInterface;
use Drupal\deploy_steps\EnvironmentTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Creates the off-site backup configuration on non-production deploys.
 *
 * Applies the project 'backup_migrate' recipe, so the configuration can be
 * exported. Production receives it through the configuration import. The step
 * skips once the database schedule exists, so it is safe on every deploy.
 *
 * @codeCoverageIgnore
 */
#[DeployStep(
  id: 'sw_base_offsite_backups',
  label: new TranslatableMarkup('Off-site backups setup'),
  weight: 10,
  phase: DeployStepInterface::PHASE_PRE,
)]
final class SetUpOffsiteBackupsDeployStep extends DeployStepBase {

  use EnvironmentTrait;

  /**
   * The Drupal application root.
   */
  protected string $appRoot;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $app_root = $container->getParameter('app.root');
    $instance->appRoot = is_string($app_root) ? $app_root : '';

    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function skip(): ?string {
    if ($this->environment() === Environment::PRODUCTION) {
      return 'production environment';
    }

    // The settings override of the 'enabled' property makes the configuration
    // object non-empty, so check a property that only storage provides.
    return $this->configFactory->get('backup_migrate.backup_migrate_schedule.offsite_database')->get('id') !== NULL ? 'off-site backups already exist' : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function run(): void {
    RecipeRunner::processRecipe(Recipe::createFromDirectory(dirname($this->appRoot) . '/recipes/backup_migrate'));
  }

}
