<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Unit\Handlers;

use DrevOps\VortexCustomizer\Prompts\Handlers\AbstractHandler;
use DrevOps\VortexCustomizer\Prompts\Handlers\AiCodeInstructions;
use DrevOps\VortexCustomizer\Prompts\Handlers\AiCodeReview;
use DrevOps\VortexCustomizer\Prompts\Handlers\AssignAuthorPr;
use DrevOps\VortexCustomizer\Prompts\Handlers\CiProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\CodeCoverageProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\CodeProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\Codeql;
use DrevOps\VortexCustomizer\Prompts\Handlers\DatabaseFetchSource;
use DrevOps\VortexCustomizer\Prompts\Handlers\DatabaseFetchStore;
use DrevOps\VortexCustomizer\Prompts\Handlers\DatabaseImage;
use DrevOps\VortexCustomizer\Prompts\Handlers\MigrationImage;
use DrevOps\VortexCustomizer\Prompts\Handlers\DependencyUpdatesAutomerge;
use DrevOps\VortexCustomizer\Prompts\Handlers\DependencyUpdatesProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\DeployTypes;
use DrevOps\VortexCustomizer\Prompts\Handlers\Domain;
use DrevOps\VortexCustomizer\Prompts\Handlers\FrontendBuild;
use DrevOps\VortexCustomizer\Prompts\Handlers\Gitleaks;
use DrevOps\VortexCustomizer\Prompts\Handlers\HostingProjectName;
use DrevOps\VortexCustomizer\Prompts\Handlers\HostingProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\LabelMergeConflictsPr;
use DrevOps\VortexCustomizer\Prompts\Handlers\Lighthouse;
use DrevOps\VortexCustomizer\Prompts\Handlers\MachineName;
use DrevOps\VortexCustomizer\Prompts\Handlers\Migration;
use DrevOps\VortexCustomizer\Prompts\Handlers\MigrationFetchSource;
use DrevOps\VortexCustomizer\Prompts\Handlers\MigrationFetchStore;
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
use DrevOps\VortexCustomizer\Form\VortexForm;
use DrevOps\VortexCustomizer\Prompts\PromptType;
use DrevOps\VortexCustomizer\Tests\Unit\UnitTestCase;
use DrevOps\VortexCustomizer\Utils\Config;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests that all handler type() methods return expected PromptType values.
 */
#[CoversClass(AbstractHandler::class)]
class AbstractHandlerTypeTest extends UnitTestCase {

  #[DataProvider('dataProviderTypeInference')]
  public function testTypeInference(string $handler_id, PromptType $expected_type): void {
    $config = Config::fromString('{}');
    $handlers = VortexForm::handlers($config);

    $this->assertArrayHasKey($handler_id, $handlers, sprintf('Handler "%s" not found.', $handler_id));

    $handler = $handlers[$handler_id];
    $this->assertSame($expected_type, $handler->type(), sprintf('Handler "%s" returned wrong type.', $handler_id));
  }

  /**
   * Data provider for testTypeInference.
   */
  public static function dataProviderTypeInference(): \Iterator {
    // Text handlers.
    yield 'name' => [Name::id(), PromptType::Text];
    yield 'machine_name' => [MachineName::id(), PromptType::Text];
    yield 'org' => [Org::id(), PromptType::Text];
    yield 'org_machine_name' => [OrgMachineName::id(), PromptType::Text];
    yield 'domain' => [Domain::id(), PromptType::Text];
    yield 'profile_custom' => [ProfileCustom::id(), PromptType::Text];
    yield 'module_prefix' => [ModulePrefix::id(), PromptType::Text];
    yield 'theme_custom' => [ThemeCustom::id(), PromptType::Text];
    yield 'hosting_project_name' => [HostingProjectName::id(), PromptType::Text];
    yield 'webroot' => [Webroot::id(), PromptType::Text];
    yield 'database_image' => [DatabaseImage::id(), PromptType::Text];
    yield 'migration_image' => [MigrationImage::id(), PromptType::Text];
    // Select handlers.
    yield 'starter' => [Starter::id(), PromptType::Select];
    yield 'profile' => [Profile::id(), PromptType::Select];
    yield 'theme' => [Theme::id(), PromptType::Select];
    yield 'code_provider' => [CodeProvider::id(), PromptType::Select];
    yield 'version_scheme' => [VersionScheme::id(), PromptType::Select];
    yield 'hosting_provider' => [HostingProvider::id(), PromptType::Select];
    yield 'provision_type' => [ProvisionType::id(), PromptType::Select];
    yield 'database_fetch_source' => [DatabaseFetchSource::id(), PromptType::Select];
    yield 'database_fetch_store' => [DatabaseFetchStore::id(), PromptType::Select];
    yield 'migration_fetch_source' => [MigrationFetchSource::id(), PromptType::Select];
    yield 'migration_fetch_store' => [MigrationFetchStore::id(), PromptType::Select];
    yield 'ci_provider' => [CiProvider::id(), PromptType::Select];
    yield 'dependency_updates_provider' => [DependencyUpdatesProvider::id(), PromptType::Select];
    yield 'code_coverage_provider' => [CodeCoverageProvider::id(), PromptType::Select];
    // MultiSelect handlers.
    yield 'modules' => [Modules::id(), PromptType::MultiSelect];
    yield 'services' => [Services::id(), PromptType::MultiSelect];
    yield 'tools' => [Tools::id(), PromptType::MultiSelect];
    yield 'deploy_types' => [DeployTypes::id(), PromptType::MultiSelect];
    yield 'notification_channels' => [NotificationChannels::id(), PromptType::MultiSelect];
    yield 'dependency_updates_automerge' => [DependencyUpdatesAutomerge::id(), PromptType::MultiSelect];
    // Confirm handlers.
    yield 'migration' => [Migration::id(), PromptType::Confirm];
    yield 'assign_author_pr' => [AssignAuthorPr::id(), PromptType::Confirm];
    yield 'label_merge_conflicts_pr' => [LabelMergeConflictsPr::id(), PromptType::Confirm];
    yield 'preserve_docs_project' => [PreserveDocsProject::id(), PromptType::Confirm];
    yield 'ai_code_instructions' => [AiCodeInstructions::id(), PromptType::Confirm];
    yield 'ai_code_review' => [AiCodeReview::id(), PromptType::Confirm];
    yield 'visual_regression' => [VisualRegression::id(), PromptType::Confirm];
    yield 'lighthouse' => [Lighthouse::id(), PromptType::Confirm];
    yield 'gitleaks' => [Gitleaks::id(), PromptType::Confirm];
    yield 'codeql' => [Codeql::id(), PromptType::Confirm];
    yield 'frontend_build' => [FrontendBuild::id(), PromptType::Confirm];
    yield 'storybook' => [Storybook::id(), PromptType::Confirm];
    // Suggest handlers.
    yield 'timezone' => [Timezone::id(), PromptType::Suggest];
  }

}
