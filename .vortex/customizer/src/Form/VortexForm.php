<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Form;

use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\Condition\Condition;
use DrevOps\PhpTui\Handler\HandlerRegistry;
use DrevOps\PhpTui\Tui;
use DrevOps\VortexCustomizer\Prompts\Handlers\AiCodeInstructions;
use DrevOps\VortexCustomizer\Prompts\Handlers\AiCodeReview;
use DrevOps\VortexCustomizer\Prompts\Handlers\AssignAuthorPr;
use DrevOps\VortexCustomizer\Prompts\Handlers\CiProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\CodeCoverageProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\CodeProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\Codeql;
use DrevOps\VortexCustomizer\Prompts\Handlers\CustomModules;
use DrevOps\VortexCustomizer\Prompts\Handlers\DatabaseFetchSource;
use DrevOps\VortexCustomizer\Prompts\Handlers\DatabaseFetchStore;
use DrevOps\VortexCustomizer\Prompts\Handlers\DatabaseImage;
use DrevOps\VortexCustomizer\Prompts\Handlers\DependencyUpdatesAutomerge;
use DrevOps\VortexCustomizer\Prompts\Handlers\DependencyUpdatesProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\DeployTypes;
use DrevOps\VortexCustomizer\Prompts\Handlers\Domain;
use DrevOps\VortexCustomizer\Prompts\Handlers\FrontendBuild;
use DrevOps\VortexCustomizer\Prompts\Handlers\Gitleaks;
use DrevOps\VortexCustomizer\Prompts\Handlers\HandlerInterface;
use DrevOps\VortexCustomizer\Prompts\Handlers\HostingProjectName;
use DrevOps\VortexCustomizer\Prompts\Handlers\HostingProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\LabelMergeConflictsPr;
use DrevOps\VortexCustomizer\Prompts\Handlers\Lighthouse;
use DrevOps\VortexCustomizer\Prompts\Handlers\MachineName;
use DrevOps\VortexCustomizer\Prompts\Handlers\Migration;
use DrevOps\VortexCustomizer\Prompts\Handlers\MigrationFetchSource;
use DrevOps\VortexCustomizer\Prompts\Handlers\MigrationFetchStore;
use DrevOps\VortexCustomizer\Prompts\Handlers\MigrationImage;
use DrevOps\VortexCustomizer\Prompts\Handlers\ModulePrefix;
use DrevOps\VortexCustomizer\Prompts\Handlers\Modules;
use DrevOps\VortexCustomizer\Prompts\Handlers\Name;
use DrevOps\VortexCustomizer\Prompts\Handlers\NotificationChannels;
use DrevOps\VortexCustomizer\Prompts\Handlers\Org;
use DrevOps\VortexCustomizer\Prompts\Handlers\OrgMachineName;
use DrevOps\VortexCustomizer\Prompts\Handlers\PreserveDocsProject;
use DrevOps\VortexCustomizer\Prompts\Handlers\Profile;
use DrevOps\VortexCustomizer\Prompts\Handlers\ProfileCustom;
use DrevOps\VortexCustomizer\Prompts\Handlers\ProvisionType;
use DrevOps\VortexCustomizer\Prompts\Handlers\Services;
use DrevOps\VortexCustomizer\Prompts\Handlers\Starter;
use DrevOps\VortexCustomizer\Prompts\Handlers\Storybook;
use DrevOps\VortexCustomizer\Prompts\Handlers\Theme;
use DrevOps\VortexCustomizer\Prompts\Handlers\ThemeCustom;
use DrevOps\VortexCustomizer\Prompts\Handlers\Timezone;
use DrevOps\VortexCustomizer\Prompts\Handlers\Tools;
use DrevOps\VortexCustomizer\Prompts\Handlers\VersionScheme;
use DrevOps\VortexCustomizer\Prompts\Handlers\VisualRegression;
use DrevOps\VortexCustomizer\Prompts\Handlers\Webroot;
use DrevOps\VortexCustomizer\Utils\Config;

/**
 * The Vortex form, declared in PHP.
 *
 * The form owns the panel structure, question order, conditional gating,
 * derivation and processing weights; everything about a single question comes
 * from its handler through the TuiAdapter.
 *
 * @package DrevOps\VortexCustomizer\Form
 */
final class VortexForm {

  /**
   * The namespace the engine searches for handler classes.
   */
  public const string HANDLER_NAMESPACE = 'DrevOps\\VortexCustomizer\\Prompts\\Handlers';

  /**
   * The start banner shown before the interactive TUI.
   */
  private const string BANNER = <<<'BANNER'

  ██╗   ██╗ ██████╗ ██████╗ ████████╗███████╗██╗  ██╗
  ██║   ██║██╔═══██╗██╔══██╗╚══██╔══╝██╔════╝╚██╗██╔╝
  ██║   ██║██║   ██║██████╔╝   ██║   █████╗   ╚███╔╝
  ╚██╗ ██╔╝██║   ██║██╔══██╗   ██║   ██╔══╝   ██╔██╗
   ╚████╔╝ ╚██████╔╝██║  ██║   ██║   ███████╗██╔╝ ██╗
    ╚═══╝   ╚═════╝ ╚═╝  ╚═╝   ╚═╝   ╚══════╝╚═╝  ╚═╝

                Drupal project template

                                           by DrevOps
BANNER;

  /**
   * The field-less processors that bookend field processing.
   */
  public const array PROCESSORS = [
    ['id' => 'dotenv', 'weight' => -1000],
    ['id' => 'internal', 'weight' => 1000],
  ];

  /**
   * The processing weight of each question; lower processes earlier.
   *
   * Processing order is the customizer's concern, not the form's: specific
   * string replacements must run before the generic ones they overlap with.
   */
  public const array WEIGHTS = [
    'webroot' => 10,
    'ai_code_instructions' => 20,
    'ai_code_review' => 25,
    'preserve_docs_project' => 30,
    'label_merge_conflicts_pr' => 40,
    'assign_author_pr' => 50,
    'code_coverage_provider' => 60,
    'dependency_updates_automerge' => 65,
    'dependency_updates_provider' => 70,
    'gitleaks' => 75,
    'visual_regression' => 80,
    'codeql' => 85,
    'ci_provider' => 90,
    'lighthouse' => 95,
    'migration_image' => 100,
    'migration_fetch_store' => 105,
    'migration_fetch_source' => 110,
    'migration' => 120,
    'database_image' => 130,
    'database_fetch_store' => 135,
    'database_fetch_source' => 140,
    'provision_type' => 150,
    'notification_channels' => 160,
    'deploy_types' => 170,
    'hosting_provider' => 180,
    'storybook' => 185,
    'tools' => 190,
    'services' => 200,
    'timezone' => 210,
    'version_scheme' => 220,
    'code_provider' => 230,
    'modules' => 240,
    'starter' => 250,
    'profile_custom' => 260,
    'profile' => 270,
    'domain' => 280,
    'hosting_project_name' => 290,
    'custom_modules' => 300,
    'module_prefix' => 310,
    'frontend_build' => 320,
    'theme_custom' => 330,
    'theme' => 340,
    'org_machine_name' => 350,
    'machine_name' => 360,
    'org' => 370,
    'name' => 380,
  ];

  /**
   * The handler behind every question, keyed by question id.
   *
   * The form is the list of questions, so the handlers come from it rather
   * than from a second list that could drift out of step with it.
   *
   * @param \DrevOps\VortexCustomizer\Utils\Config $config
   *   The configuration the handlers operate on.
   *
   * @return array<string,\DrevOps\VortexCustomizer\Prompts\Handlers\HandlerInterface>
   *   The handlers, in processing order.
   *
   * @throws \RuntimeException
   *   When a question id has no handler behind it.
   */
  public static function handlers(Config $config): array {
    $registry = (new Tui(self::create($config), [self::HANDLER_NAMESPACE]))->registry();
    $handlers = [];

    foreach (array_keys(self::WEIGHTS) as $id) {
      $handlers[$id] = self::handler($registry, $config, $id);
    }

    return $handlers;
  }

  /**
   * The handler behind one question.
   *
   * The single owner of the resolution rule: everything that turns a question
   * id into a handler comes through here, so the namespace and the contract
   * check are stated once.
   *
   * @param \DrevOps\PhpTui\Handler\HandlerRegistry $registry
   *   The registry resolving a question id to its handler class.
   * @param \DrevOps\VortexCustomizer\Utils\Config $config
   *   The configuration the handler operates on.
   * @param string $id
   *   The question id.
   *
   * @return \DrevOps\VortexCustomizer\Prompts\Handlers\HandlerInterface
   *   The handler.
   *
   * @throws \RuntimeException
   *   When the id has no handler behind it.
   */
  public static function handler(HandlerRegistry $registry, Config $config, string $id): HandlerInterface {
    $class = $registry->resolve($id);

    if ($class === NULL || !is_a($class, HandlerInterface::class, TRUE)) {
      throw new \RuntimeException(sprintf('Handler for "%s" not found.', $id));
    }

    return new $class($config);
  }

  /**
   * Build the Vortex form definition.
   *
   * @param \DrevOps\VortexCustomizer\Utils\Config $config
   *   The customizer configuration the handlers operate on.
   *
   * @return \DrevOps\PhpTui\Builder\Form
   *   The form definition.
   */
  public static function create(Config $config): Form {
    return Form::create('Vortex')
      ->banner(self::BANNER)
      ->envPrefix('VORTEX_CUSTOMIZER_INSTALL_PROMPT_')
      ->panel('General information', 'general', function (PanelBuilder $p) use ($config): void {
        $p->description('Project name, organization and public domain.');
        TuiAdapter::field($p, new Name($config));
        TuiAdapter::field($p, new MachineName($config));
        TuiAdapter::field($p, new Org($config));
        TuiAdapter::field($p, new OrgMachineName($config));
        TuiAdapter::field($p, new Domain($config));
      })
      ->panel('Drupal', 'drupal', function (PanelBuilder $p) use ($config): void {
        $p->description('Install profile, modules, theme and front-end build.');
        TuiAdapter::field($p, new Starter($config));
        TuiAdapter::field($p, new Profile($config));
        TuiAdapter::field($p, new ProfileCustom($config), when: new Condition('profile', eq: Profile::CUSTOM));
        TuiAdapter::field($p, new Modules($config));
        TuiAdapter::field($p, new ModulePrefix($config));
        TuiAdapter::field($p, new CustomModules($config));
        TuiAdapter::field($p, new Theme($config));
        TuiAdapter::field($p, new ThemeCustom($config), when: new Condition('theme', eq: Theme::CUSTOM));
        TuiAdapter::field($p, new FrontendBuild($config), when: new Condition('theme', eq: Theme::CUSTOM));
        TuiAdapter::field($p, new Storybook($config), when: new Condition('theme', eq: Theme::CUSTOM));
      })
      ->panel('Code repository', 'code_repository', function (PanelBuilder $p) use ($config): void {
        $p->description('Where the code lives and how releases are versioned.');
        TuiAdapter::field($p, new CodeProvider($config));
        TuiAdapter::field($p, new VersionScheme($config));
      })
      ->panel('Environment', 'environment', function (PanelBuilder $p) use ($config): void {
        $p->description('Timezone, Docker services and developer tooling.');
        TuiAdapter::field($p, new Timezone($config));
        TuiAdapter::field($p, new Services($config));
        TuiAdapter::field($p, new Tools($config));
      })
      ->panel('Hosting', 'hosting', function (PanelBuilder $p) use ($config): void {
        $p->description('Target hosting provider and project name.');
        TuiAdapter::field($p, new HostingProvider($config));
        TuiAdapter::field($p, new HostingProjectName($config), when: new Condition('hosting_provider', in: [
          HostingProvider::LAGOON,
          HostingProvider::ACQUIA,
        ]));
        TuiAdapter::field($p, new Webroot($config));
      })
      ->panel('Deployment', 'deployment', function (PanelBuilder $p) use ($config): void {
        $p->description('How code is shipped to the hosting environment.');
        TuiAdapter::field($p, new DeployTypes($config));
      })
      ->panel('Workflow', 'workflow', function (PanelBuilder $p) use ($config): void {
        $p->description('Provisioning method and database source.');
        TuiAdapter::field($p, new ProvisionType($config));
        TuiAdapter::field($p, new DatabaseFetchSource($config), when: new Condition('provision_type', eq: ProvisionType::DATABASE));
        TuiAdapter::field($p, new DatabaseImage($config), when: new Condition('database_fetch_source', eq: DatabaseFetchSource::CONTAINER_REGISTRY));
        TuiAdapter::field($p, new DatabaseFetchStore($config), when: new Condition('database_fetch_source', in: DatabaseFetchStore::SOURCES));
        TuiAdapter::field($p, new Migration($config));
        TuiAdapter::field($p, new MigrationFetchSource($config), when: new Condition('migration', eq: TRUE));
        TuiAdapter::field($p, new MigrationImage($config), when: new Condition('migration_fetch_source', eq: MigrationFetchSource::CONTAINER_REGISTRY));
        TuiAdapter::field($p, new MigrationFetchStore($config), when: new Condition('migration_fetch_source', in: MigrationFetchStore::SOURCES));
      })
      ->panel('Notifications', 'notifications', function (PanelBuilder $p) use ($config): void {
        $p->description('Where build and deployment notifications are sent.');
        TuiAdapter::field($p, new NotificationChannels($config));
      })
      ->panel('Continuous Integration', 'continuous_integration', function (PanelBuilder $p) use ($config): void {
        $p->description('CI provider, code scanning, visual regression, Lighthouse audits and secret scanning.');
        TuiAdapter::field($p, new CiProvider($config));
        TuiAdapter::field($p, new Codeql($config), when: new Condition('ci_provider', eq: CiProvider::GITHUB_ACTIONS));
        TuiAdapter::field($p, new VisualRegression($config));
        TuiAdapter::field($p, new Lighthouse($config));
        TuiAdapter::field($p, new Gitleaks($config));
      })
      ->panel('Automations', 'automations', function (PanelBuilder $p) use ($config): void {
        $p->description('Dependency updates, coverage and PR automation.');
        TuiAdapter::field($p, new DependencyUpdatesProvider($config));
        TuiAdapter::field($p, new DependencyUpdatesAutomerge($config), when: new Condition('dependency_updates_provider', in: DependencyUpdatesAutomerge::PROVIDERS));
        TuiAdapter::field($p, new CodeCoverageProvider($config));
        TuiAdapter::field($p, new AssignAuthorPr($config));
        TuiAdapter::field($p, new LabelMergeConflictsPr($config));
      })
      ->panel('Documentation', 'documentation', function (PanelBuilder $p) use ($config): void {
        $p->description('Whether project documentation is kept.');
        TuiAdapter::field($p, new PreserveDocsProject($config));
      })
      ->panel('AI', 'ai', function (PanelBuilder $p) use ($config): void {
        $p->description('AI agent instructions and automated code review.');
        TuiAdapter::field($p, new AiCodeInstructions($config));
        TuiAdapter::field($p, new AiCodeReview($config));
      });
  }

}
