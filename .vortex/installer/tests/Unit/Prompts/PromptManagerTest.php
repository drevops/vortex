<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Unit\Prompts;

use DrevOps\VortexInstaller\Prompts\Handlers\Dotenv;
use DrevOps\VortexInstaller\Prompts\Handlers\HandlerInterface;
use DrevOps\VortexInstaller\Prompts\Handlers\Internal;
use DrevOps\VortexInstaller\Prompts\Handlers\MachineName;
use DrevOps\VortexInstaller\Prompts\Handlers\Webroot;
use DrevOps\VortexInstaller\Prompts\PromptException;
use DrevOps\VortexInstaller\Prompts\PromptManager;
use DrevOps\VortexInstaller\Tests\Traits\TuiTrait;
use DrevOps\VortexInstaller\Tests\Unit\UnitTestCase;
use DrevOps\VortexInstaller\Utils\Config;
use DrevOps\VortexInstaller\Utils\File;
use DrevOps\VortexInstaller\Utils\Tui;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests that the processing order is derived from the registered handlers.
 */
#[CoversClass(PromptManager::class)]
#[CoversClass(PromptException::class)]
class PromptManagerTest extends UnitTestCase {

  use TuiTrait;

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    $this->tuiTeardown();

    parent::tearDown();
  }

  public function testEveryHandlerIsProcessedOnce(): void {
    $manager = $this->manager();

    $this->assertEqualsCanonicalizing(array_keys($manager->getHandlers()), array_keys($manager->getProcessHandlers()), 'Processing order does not cover every registered handler exactly once.');
  }

  public function testProcessWeightsAreUnique(): void {
    $handlers = $this->manager()->getHandlers();

    $weights = array_map(fn(HandlerInterface $handler): int => $handler::processWeight(), $handlers);

    $this->assertCount(count($handlers), array_unique($weights), 'Processing weights are not unique, so the processing order is not deterministic.');
  }

  public function testProcessingOrderAnchors(): void {
    $ids = array_keys($this->manager()->getProcessHandlers());

    // Dotenv carries the destination's own values into the staged copy before
    // anything rewrites them, and Webroot renames the web root directory that
    // the handlers after it write into.
    $this->assertSame(Dotenv::id(), $ids[0], 'Dotenv is not processed first.');
    $this->assertSame(Webroot::id(), $ids[1], 'Webroot is not processed second.');
    $this->assertSame(Internal::id(), end($ids), 'Internal is not processed last.');
  }

  public function testRunPromptsRejectedAnswerNonInteractive(): void {
    static::envUnsetProjectVars();
    static::tuiSetUp();
    static::envSet('VORTEX_INSTALLER_PROMPT_MACHINE_NAME', 'Not Valid');

    $config = new Config(static::$sut);
    $config->setNoInteraction();
    $original_verbosity = Tui::output()->getVerbosity();

    try {
      (new PromptManager($config))->runPrompts();
      $this->fail('A rejected answer did not throw.');
    }
    catch (PromptException $exception) {
      $this->assertSame(MachineName::id(), $exception->prompt);
      $this->assertStringContainsString('Please enter a valid machine name', $exception->getMessage());
      $this->assertInstanceOf(\InvalidArgumentException::class, $exception->getPrevious());
      $this->assertTrue(Tui::isDrawn($exception->getPrevious()));
      $this->assertFalse(Tui::isDrawn($exception), 'The rethrown exception is marked as drawn, so the caller would not print it.');
    }

    $this->assertSame($original_verbosity, Tui::output()->getVerbosity(), 'Verbosity is not restored after a rejected answer.');
  }

  public function testLabelsAreUnique(): void {
    $labels = array_map(fn(HandlerInterface $handler): string => $handler->label(), $this->manager()->getHandlers());

    $this->assertSame($labels, array_unique($labels), 'A label is used twice, so a rejected answer cannot be traced to its prompt.');
  }

  #[DataProvider('dataProviderRunPromptsDiscoveredValue')]
  public function testRunPromptsDiscoveredValue(array $dotenv, array $prompts, array|string $expected): void {
    static::envUnsetProjectVars();
    static::tuiSetUp();

    $lines = array_map(fn(string $name, string $value): string => sprintf('%s=%s', $name, $value), array_keys($dotenv), $dotenv);
    File::dump(static::$sut . '/.env', implode(PHP_EOL, $lines) . PHP_EOL);

    $config = new Config(static::$sut);
    $config->setNoInteraction();
    $config->set(Config::IS_VORTEX_PROJECT, TRUE);
    $config->set(Config::PROMPTS, $prompts, TRUE);

    $manager = new PromptManager($config);

    if (is_string($expected)) {
      $this->expectException(\RuntimeException::class);
      $this->expectExceptionMessage($expected);
      $manager->runPrompts();

      return;
    }

    $this->assertTrue($manager->runPrompts());

    $discovered = (new \ReflectionProperty($manager, 'discoveredResponses'))->getValue($manager);
    $this->assertIsArray($discovered);
    $this->assertEquals($expected, array_intersect_key($discovered, $expected));
  }

  public static function dataProviderRunPromptsDiscoveredValue(): \Iterator {
    yield 'valid discovered values' => [
      ['VORTEX_PROJECT' => 'discovered_project', 'TZ' => 'Europe/London', 'DRUPAL_THEME' => 'discovered_theme', 'VORTEX_DEPLOY_TYPES' => 'artifact,webhook'],
      ['machine_name' => 'answered_project', 'timezone' => 'UTC', 'theme_custom' => 'answered_theme', 'deploy_types' => ['webhook']],
      ['machine_name' => 'discovered_project', 'theme' => 'discovered_theme', 'timezone' => 'Europe/London', 'deploy_types' => ['artifact', 'webhook']],
    ];
    yield 'web root - trailing slash' => [
      ['WEBROOT' => 'docroot/'],
      [],
      ['webroot' => 'docroot'],
    ];
    yield 'machine name - path traversal' => [
      ['VORTEX_PROJECT' => '../../evil'],
      ['machine_name' => 'answered_project'],
      'Invalid value "../../evil" discovered for "Site machine name" in the destination project: Please enter a valid machine name',
    ];
    yield 'custom theme - path traversal' => [
      ['DRUPAL_THEME' => '../../evil'],
      ['theme_custom' => 'answered_theme'],
      'Invalid value "../../evil" discovered for "Custom theme machine name" in the destination project: Please enter a valid theme machine name',
    ];
    yield 'hosting project name - step not asked' => [
      ['LAGOON_PROJECT' => '../evil'],
      [],
      'Invalid value "../evil" discovered for "Hosting project name" in the destination project: Please enter a valid machine name',
    ];
    yield 'deployment types - unknown type' => [
      ['VORTEX_DEPLOY_TYPES' => 'webhook,unknown'],
      ['deploy_types' => ['webhook']],
      'Invalid value ["unknown","webhook"] discovered for "Deployment types" in the destination project: Invalid value \'unknown\' in multiselect.',
    ];
    yield 'timezone - not an identifier' => [
      ['TZ' => '../../evil'],
      ['timezone' => 'UTC'],
      'Invalid value "../../evil" discovered for "Timezone" in the destination project: Please enter a valid timezone identifier',
    ];
  }

  #[DataProvider('dataProviderGetAddedFeatures')]
  public function testGetAddedFeatures(?string $version, array $prompts, array $expected): void {
    static::envUnsetProjectVars();
    static::tuiSetUp();

    $config = new Config(static::$sut);
    $config->setNoInteraction();
    $config->set(Config::PROMPTS, $prompts, TRUE);

    if ($version !== NULL) {
      File::dump(static::$sut . '/README.md', sprintf('https://img.shields.io/badge/Vortex-%s-65ACBC.svg', $version));
      $config->set(Config::IS_VORTEX_PROJECT, TRUE);
    }

    File::dump(static::$sut . '/.github/workflows/build-test-deploy.yml', "jobs:\n  build: {}\n");
    File::dump(static::$sut . '/docker-compose.yml', "services:\n  solr: {}\n");

    $manager = new PromptManager($config);
    $this->assertTrue($manager->runPrompts());

    $this->assertSame($expected, $manager->getAddedFeatures());
  }

  public static function dataProviderGetAddedFeatures(): \Iterator {
    yield 'fresh install' => [NULL, [], []];
    yield 'new feature' => ['1.42.0', [], ['Scan code for vulnerabilities with CodeQL']];
    yield 'new feature declined with --prompts' => ['1.42.0', ['codeql' => FALSE], []];
    yield 'no new features' => ['1.999.0', [], []];
    yield 'features selected with --prompts' => ['1.999.0', ['services' => ['dbui', 'solr'], 'gitleaks' => TRUE], ['Scan for committed secrets with Gitleaks', 'Services: DB web UI (phpMyAdmin)']];
    yield 'feature removed with --prompts' => ['1.999.0', ['services' => []], []];
  }

  protected function manager(): PromptManager {
    return new PromptManager(Config::fromString('{}'));
  }

}
