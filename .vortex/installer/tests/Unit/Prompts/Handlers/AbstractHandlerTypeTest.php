<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Unit\Prompts\Handlers;

use DrevOps\VortexInstaller\Prompts\Handlers\AbstractHandler;
use DrevOps\VortexInstaller\Prompts\Handlers\AiCodeInstructions;
use DrevOps\VortexInstaller\Prompts\Handlers\AiCodeReview;
use DrevOps\VortexInstaller\Prompts\Handlers\AssignAuthorPr;
use DrevOps\VortexInstaller\Prompts\Handlers\CiProvider;
use DrevOps\VortexInstaller\Prompts\Handlers\CodeCoverageProvider;
use DrevOps\VortexInstaller\Prompts\Handlers\CodeProvider;
use DrevOps\VortexInstaller\Prompts\Handlers\Codeql;
use DrevOps\VortexInstaller\Prompts\Handlers\CustomModules;
use DrevOps\VortexInstaller\Prompts\Handlers\DatabaseFetchSource;
use DrevOps\VortexInstaller\Prompts\Handlers\DatabaseImage;
use DrevOps\VortexInstaller\Prompts\Handlers\DependencyUpdatesAutomerge;
use DrevOps\VortexInstaller\Prompts\Handlers\DependencyUpdatesProvider;
use DrevOps\VortexInstaller\Prompts\Handlers\DeployTypes;
use DrevOps\VortexInstaller\Prompts\Handlers\Domain;
use DrevOps\VortexInstaller\Prompts\Handlers\FrontendBuild;
use DrevOps\VortexInstaller\Prompts\Handlers\Gitleaks;
use DrevOps\VortexInstaller\Prompts\Handlers\HostingProjectName;
use DrevOps\VortexInstaller\Prompts\Handlers\HostingProvider;
use DrevOps\VortexInstaller\Prompts\Handlers\LabelMergeConflictsPr;
use DrevOps\VortexInstaller\Prompts\Handlers\Lighthouse;
use DrevOps\VortexInstaller\Prompts\Handlers\MachineName;
use DrevOps\VortexInstaller\Prompts\Handlers\Migration;
use DrevOps\VortexInstaller\Prompts\Handlers\MigrationFetchSource;
use DrevOps\VortexInstaller\Prompts\Handlers\MigrationImage;
use DrevOps\VortexInstaller\Prompts\Handlers\ModulePrefix;
use DrevOps\VortexInstaller\Prompts\Handlers\Modules;
use DrevOps\VortexInstaller\Prompts\Handlers\Name;
use DrevOps\VortexInstaller\Prompts\Handlers\NotificationChannels;
use DrevOps\VortexInstaller\Prompts\Handlers\Org;
use DrevOps\VortexInstaller\Prompts\Handlers\OrgMachineName;
use DrevOps\VortexInstaller\Prompts\Handlers\PreserveDocsProject;
use DrevOps\VortexInstaller\Prompts\Handlers\Profile;
use DrevOps\VortexInstaller\Prompts\Handlers\ProfileCustom;
use DrevOps\VortexInstaller\Prompts\Handlers\ProvisionType;
use DrevOps\VortexInstaller\Prompts\Handlers\ReleaseFlow;
use DrevOps\VortexInstaller\Prompts\Handlers\Services;
use DrevOps\VortexInstaller\Prompts\Handlers\Starter;
use DrevOps\VortexInstaller\Prompts\Handlers\Storybook;
use DrevOps\VortexInstaller\Prompts\Handlers\TestAfterLint;
use DrevOps\VortexInstaller\Prompts\Handlers\Theme;
use DrevOps\VortexInstaller\Prompts\Handlers\ThemeCustom;
use DrevOps\VortexInstaller\Prompts\Handlers\Timezone;
use DrevOps\VortexInstaller\Prompts\Handlers\Tools;
use DrevOps\VortexInstaller\Prompts\Handlers\VersionScheme;
use DrevOps\VortexInstaller\Prompts\Handlers\VisualRegression;
use DrevOps\VortexInstaller\Prompts\Handlers\Webroot;
use DrevOps\VortexInstaller\Prompts\PromptManager;
use DrevOps\VortexInstaller\Prompts\PromptType;
use DrevOps\VortexInstaller\Tests\Unit\UnitTestCase;
use DrevOps\VortexInstaller\Utils\Config;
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
    $prompt_manager = new PromptManager($config);
    $handlers = $prompt_manager->getHandlers();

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
    yield 'release_flow' => [ReleaseFlow::id(), PromptType::Select];
    yield 'theme' => [Theme::id(), PromptType::Select];
    yield 'code_provider' => [CodeProvider::id(), PromptType::Select];
    yield 'version_scheme' => [VersionScheme::id(), PromptType::Select];
    yield 'hosting_provider' => [HostingProvider::id(), PromptType::Select];
    yield 'provision_type' => [ProvisionType::id(), PromptType::Select];
    yield 'database_fetch_source' => [DatabaseFetchSource::id(), PromptType::Select];
    yield 'migration_fetch_source' => [MigrationFetchSource::id(), PromptType::Select];
    yield 'ci_provider' => [CiProvider::id(), PromptType::Select];
    yield 'dependency_updates_provider' => [DependencyUpdatesProvider::id(), PromptType::Select];
    yield 'code_coverage_provider' => [CodeCoverageProvider::id(), PromptType::Select];
    // MultiSelect handlers.
    yield 'modules' => [Modules::id(), PromptType::MultiSelect];
    yield 'custom_modules' => [CustomModules::id(), PromptType::MultiSelect];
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
    yield 'test_after_lint' => [TestAfterLint::id(), PromptType::Confirm];
    yield 'frontend_build' => [FrontendBuild::id(), PromptType::Confirm];
    yield 'storybook' => [Storybook::id(), PromptType::Confirm];
    // Suggest handlers.
    yield 'timezone' => [Timezone::id(), PromptType::Suggest];
  }

  public function testAddedAfterCoversEveryOption(): void {
    $manager = new PromptManager(Config::fromString('{}'));

    foreach ($manager->getHandlers() as $id => $handler) {
      $this->assertInstanceOf(AbstractHandler::class, $handler);
      $versions = $handler->addedAfter();

      if (!in_array($handler->type(), [PromptType::Select, PromptType::MultiSelect], TRUE)) {
        $this->assertIsString($versions, sprintf('Handler "%s" returns 1 version.', $id));
        continue;
      }

      $this->assertIsArray($versions, sprintf('Handler "%s" returns a version for each option.', $id));
      $this->assertEqualsCanonicalizing(array_keys($handler->options([]) ?? []), array_keys($versions), sprintf('Handler "%s" returns versions for its current options only.', $id));
    }
  }

  #[DataProvider('dataProviderAssertAddedAfterRejects')]
  public function testAssertAddedAfterRejects(?array $options, string|array $versions, string $expected): void {
    $handler = new class(Config::fromString('{}'), $options, $versions) extends AbstractHandler {

      public function __construct(Config $config, protected ?array $testOptions, protected string|array $testVersions) {
        parent::__construct($config);
      }

      public static function processWeight(): int {
        return 0;
      }

      public function label(): string {
        return 'Test';
      }

      public function options(array $responses): ?array {
        return $this->testOptions;
      }

      public function discover(): null|string|bool|array {
        return NULL;
      }

      public function addedAfter(): string|array {
        return $this->testVersions;
      }

      public function process(): void {}

    };

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage($expected);

    $handler->assertAddedAfter();
  }

  /**
   * Data provider for testAssertAddedAfterRejects.
   */
  public static function dataProviderAssertAddedAfterRejects(): \Iterator {
    yield 'option without a version' => [['a' => 'A', 'b' => 'B', 'c' => 'C'], ['a' => '1.42.0'], 'has no version for: b, c.'];
    yield 'single version for a list' => [['a' => 'A'], '1.42.0', 'has no version for: a.'];
    yield 'several versions without a list' => [NULL, ['a' => '1.42.0'], 'must return a single version.'];
    yield 'several versions for suggestions' => [['UTC'], ['UTC' => '1.42.0'], 'must return a single version.'];
    yield 'not a release' => [NULL, 'main', 'returns "main", which is not a release version.'];
    yield 'option version not a release' => [['a' => 'A'], ['a' => ''], 'returns "", which is not a release version.'];
  }

  #[DataProvider('dataProviderIsTemplateNewerThan')]
  public function testIsTemplateNewerThan(?string $version, bool $expected): void {
    $config = Config::fromString('{}');

    if ($version !== NULL) {
      $config->set(Config::VERSION, $version, TRUE);
    }

    $handler = new class($config) extends Name {

      public function isNewer(string $release): bool {
        return $this->isTemplateNewerThan($release);
      }

    };

    $this->assertSame($expected, $handler->isNewer('1.42.0'));
  }

  /**
   * Data provider for testIsTemplateNewerThan.
   */
  public static function dataProviderIsTemplateNewerThan(): \Iterator {
    yield 'older release' => ['1.41.0', FALSE];
    yield 'same release' => ['1.42.0', FALSE];
    yield 'older calendar release' => ['25.10.0', FALSE];
    yield 'newer release' => ['1.43.0', TRUE];
    yield 'branch' => ['main', TRUE];
    yield 'no version' => [NULL, TRUE];
  }

}
