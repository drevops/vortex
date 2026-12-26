<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Functional\Handlers;

use DrevOps\VortexCustomizer\Prompts\Handlers\AssignAuthorPr;
use DrevOps\VortexCustomizer\Prompts\Handlers\CiProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\CodeProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\DatabaseFetchSource;
use DrevOps\VortexCustomizer\Prompts\Handlers\DatabaseFetchStore;
use DrevOps\VortexCustomizer\Prompts\Handlers\DatabaseImage;
use DrevOps\VortexCustomizer\Prompts\Handlers\DependencyUpdatesAutomerge;
use DrevOps\VortexCustomizer\Prompts\Handlers\DependencyUpdatesProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\DeployTypes;
use DrevOps\VortexCustomizer\Prompts\Handlers\Domain;
use DrevOps\VortexCustomizer\Prompts\Handlers\HostingProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\Internal;
use DrevOps\VortexCustomizer\Prompts\Handlers\LabelMergeConflictsPr;
use DrevOps\VortexCustomizer\Prompts\Handlers\MachineName;
use DrevOps\VortexCustomizer\Prompts\Handlers\ModulePrefix;
use DrevOps\VortexCustomizer\Prompts\Handlers\Name;
use DrevOps\VortexCustomizer\Prompts\Handlers\Org;
use DrevOps\VortexCustomizer\Prompts\Handlers\OrgMachineName;
use DrevOps\VortexCustomizer\Prompts\Handlers\PreserveDocsProject;
use DrevOps\VortexCustomizer\Prompts\Handlers\Profile;
use DrevOps\VortexCustomizer\Prompts\Handlers\ProvisionType;
use DrevOps\VortexCustomizer\Prompts\Handlers\Services;
use DrevOps\VortexCustomizer\Prompts\Handlers\Theme;
use DrevOps\VortexCustomizer\Prompts\Handlers\Timezone;
use DrevOps\VortexCustomizer\Prompts\Handlers\Webroot;
use DrevOps\VortexCustomizer\Form\TuiAdapter;
use DrevOps\VortexCustomizer\Form\VortexForm;
use DrevOps\VortexCustomizer\Process\Processor;
use DrevOps\VortexCustomizer\Utils\Config;
use DrevOps\VortexCustomizer\Downloader\RepositoryDownloader;
use DrevOps\VortexCustomizer\Utils\File;
use DrevOps\VortexCustomizer\Utils\Git;
use DrevOps\VortexCustomizer\Utils\Tui;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(AssignAuthorPr::class)]
#[CoversClass(CiProvider::class)]
#[CoversClass(CodeProvider::class)]
#[CoversClass(DatabaseFetchSource::class)]
#[CoversClass(DatabaseFetchStore::class)]
#[CoversClass(DatabaseImage::class)]
#[CoversClass(DependencyUpdatesAutomerge::class)]
#[CoversClass(DependencyUpdatesProvider::class)]
#[CoversClass(DeployTypes::class)]
#[CoversClass(Domain::class)]
#[CoversClass(HostingProvider::class)]
#[CoversClass(Internal::class)]
#[CoversClass(LabelMergeConflictsPr::class)]
#[CoversClass(MachineName::class)]
#[CoversClass(ModulePrefix::class)]
#[CoversClass(Name::class)]
#[CoversClass(Org::class)]
#[CoversClass(OrgMachineName::class)]
#[CoversClass(PreserveDocsProject::class)]
#[CoversClass(Profile::class)]
#[CoversClass(ProvisionType::class)]
#[CoversClass(Services::class)]
#[CoversClass(Theme::class)]
#[CoversClass(Timezone::class)]
#[CoversClass(Webroot::class)]
#[CoversClass(VortexForm::class)]
#[CoversClass(TuiAdapter::class)]
#[CoversClass(Processor::class)]
#[CoversClass(RepositoryDownloader::class)]
#[CoversClass(Config::class)]
#[CoversClass(Git::class)]
#[CoversClass(Tui::class)]
class BaselineHandlerProcessTest extends AbstractHandlerProcessTestCase {

  public static function dataProviderHandlerProcess(): \Iterator {
    yield static::BASELINE_DATASET => [
      NULL,
      NULL,
      ['Welcome to the Vortex customizer non-interactive install'],
    ];
    yield 'non_interactive' => [
      NULL,
      NULL,
      ['Welcome to the Vortex customizer non-interactive install'],
    ];
    yield 'non_interactive_config_file' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $prompts_file = static::$tmp . DIRECTORY_SEPARATOR . 'prompts.json';
          File::dump($prompts_file, (string) json_encode([
            // Test overriding scalar value.
            Org::id() => 'My custom org',
            // Test overriding array value.
            Services::id() => [Services::SOLR, Services::CLAMAV],
          ]));
          $test->installOptions['prompts'] = $prompts_file;
      }),
      NULL,
      ['Welcome to the Vortex customizer non-interactive install'],
    ];
    yield 'non_interactive_config_string' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $prompts_string = (string) json_encode([
            // Test overriding scalar value.
            Org::id() => 'My other custom org',
            // Test overriding array value.
            Services::id() => [Services::SOLR, Services::REDIS],
          ]);
          $test->installOptions['prompts'] = $prompts_string;
      }),
      NULL,
      ['Welcome to the Vortex customizer non-interactive install'],
    ];
  }

}
