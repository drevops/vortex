<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\EnvironmentDetector\Environment;
use DrevOps\VortexTooling\Command\FilesSanitizerTrait;
use DrevOps\VortexTooling\Command\SanitizeFilesCommand;
use DrevOps\VortexTooling\Tests\Traits\FilesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Tests 'vortex sanitize files'.
 */
#[CoversClass(SanitizeFilesCommand::class)]
#[CoversTrait(FilesSanitizerTrait::class)]
#[Group('cli')]
class SanitizeFilesCommandTest extends CommandTestCase {

  use FilesTrait;

  const FILES = 'web/sites/default/files';

  protected function setUp(): void {
    parent::setUp();

    Environment::reset();

    self::envUnsetPrefix('LAGOON_');
    self::envUnsetMultiple(['CIRCLECI', 'DRUPAL_PRIVATE_FILES', 'GITHUB_WORKFLOW', 'GITLAB_CI', 'WEBROOT']);
    self::envSet('COLUMNS', '1000');
    $this->createFilesSanitizer();
  }

  protected function tearDown(): void {
    Environment::reset();

    parent::tearDown();
  }

  #[DataProvider('dataProviderSanitize')]
  public function testSanitize(array $variables, array $paths, array $expected): void {
    self::envSetMultiple($variables);
    $this->createFiles('.', array_values(array_filter($paths, is_string(...))));

    $tester = $this->sanitize();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertStringContainsString('[ OK ] sanitize-files', $tester->getDisplay());
    $files = $this->readFiles('web') + $this->readFiles('secret');
    ksort($expected);
    ksort($files);
    $this->assertSame($expected, $files);
  }

  public static function dataProviderSanitize(): array {
    $dir = 'sites/default/files/';
    $hosting = ['LAGOON_KUBERNETES' => 'cluster', 'LAGOON_ENVIRONMENT_TYPE' => 'development', 'LAGOON_GIT_BRANCH' => 'dev'];

    return [
      'local' => [
        [],
        ['web/' . $dir . 'a.txt', 'web/' . $dir . '.htaccess', 'web/' . $dir . 'styles/large/a.jpg', 'web/' . $dir . 'private/b.txt'],
        [$dir . 'a.txt' => 'sanitized a.txt', $dir . '.htaccess' => 'real', $dir . 'styles/large/a.jpg' => 'sanitized styles/large/a.jpg', $dir . 'private/b.txt' => 'sanitized private/b.txt'],
      ],
      'hosting' => [
        $hosting,
        ['web/' . $dir . 'a.txt', 'web/' . $dir . 'private/b.txt', 'web/' . $dir . 'private/copies/db.sql', 'web/' . $dir . 'private/files2/c.txt'],
        [$dir . 'a.txt' => 'sanitized a.txt', $dir . 'private/b.txt' => 'sanitized private/b.txt', $dir . 'private/copies/db.sql' => 'real', $dir . 'private/files2/c.txt' => 'real'],
      ],
      'private files in another place' => [
        ['DRUPAL_PRIVATE_FILES' => '../secret'],
        ['web/' . $dir . 'a.txt', 'secret/b.txt'],
        [$dir . 'a.txt' => 'sanitized a.txt', 'b.txt' => 'sanitized private/b.txt'],
      ],
      'only private files in another place' => [
        ['DRUPAL_PRIVATE_FILES' => '../secret'],
        ['secret/b.txt'],
        ['b.txt' => 'sanitized private/b.txt'],
      ],
      'unused private directory next to copies' => [
        ['DRUPAL_PRIVATE_FILES' => '../secret'],
        ['web/' . $dir . 'private/a.txt', 'web/' . $dir . 'private/copies/db.sql', 'secret/b.txt'],
        [$dir . 'private/a.txt' => 'sanitized private/a.txt', $dir . 'private/copies/db.sql' => 'real', 'b.txt' => 'sanitized private/b.txt'],
      ],
    ];
  }

  #[DataProvider('dataProviderRefused')]
  public function testRefused(array $variables, string $expected): void {
    self::envSetMultiple($variables);
    $this->createFiles(self::FILES, ['a.txt']);

    foreach ([[], ['--yes' => TRUE], ['--dry-run' => TRUE]] as $options) {
      $tester = $this->sanitize($options);

      $this->assertSame(1, $tester->getStatusCode());
      $this->assertStringContainsString($expected, $tester->getErrorOutput());
    }

    $this->assertSame(['a.txt' => 'real'], $this->readFiles(self::FILES));
    $this->assertSame([], $this->getSanitizerCalls());
  }

  public static function dataProviderRefused(): array {
    $lagoon = ['LAGOON_KUBERNETES' => 'cluster', 'LAGOON_GIT_BRANCH' => 'main'];

    return [
      'Acquia Production' => [['AH_SITE_ENVIRONMENT' => 'prod'], "Production's data is never sanitized in place."],
      'Lagoon Production' => [$lagoon + ['LAGOON_ENVIRONMENT_TYPE' => 'production'], "Production's data is never sanitized in place."],
      'Production named by the project' => [$lagoon + ['LAGOON_ENVIRONMENT_TYPE' => 'development', 'VORTEX_ENVIRONMENT_PROD' => 'main'], "Production's data is never sanitized in place."],
      'no files' => [['VORTEX_FILES_DIR' => './missing'], 'The site has no files to sanitize.'],
    ];
  }

  public function testLinksAreReported(): void {
    $this->createFiles('.', [self::FILES . '/a.txt', 'other/b.txt']);
    symlink(getcwd() . '/other', self::FILES . '/linked');

    $tester = $this->sanitize();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('Links left as they are: 1. The files behind them can be real.', $tester->getDisplay());
    $this->assertSame(['b.txt' => 'real'], $this->readFiles('other'));
  }

  public function testFailure(): void {
    $this->createFiles(self::FILES, ['a.txt']);
    $this->createFilesSanitizer('bin/sanitizer', 1);

    $tester = $this->sanitize();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('sanitizer failed with exit code 1. Some files can still be real. Run the command again.', $tester->getErrorOutput());
  }

  public function testDryRun(): void {
    $this->createFiles(self::FILES, ['a.txt']);

    $tester = $this->sanitize(['--dry-run' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertMatchesRegularExpression('#Replace the sensitive files in \S+/' . self::FILES . ' with dummies#', $tester->getDisplay());
    $this->assertStringContainsString('The approval level is "confirm".', $tester->getDisplay());
    $this->assertSame(['a.txt' => 'real'], $this->readFiles(self::FILES));
  }

  public function testScriptReplacesStep(): void {
    $this->createFiles(self::FILES, ['a.txt']);
    $this->createDirectoryStructure('scripts/vortex/sanitize-files', ['sanitize-files.php' => '<?php file_put_contents(getenv("VORTEX_STEP_DIR") . "/a.txt", "script");']);

    $this->assertSame(0, $this->sanitize()->getStatusCode());
    $this->assertSame(['a.txt' => 'script'], $this->readFiles(self::FILES));
    $this->assertSame([], $this->getSanitizerCalls());
  }

  public function testHelp(): void {
    $help = $this->runCommand(['command' => 'help', 'command_name' => 'sanitize files'])->getDisplay();

    foreach (['Never on Production', 'VORTEX_FILES_DIR', 'VORTEX_SANITIZER_VERSION'] as $expected) {
      $this->assertStringContainsString($expected, $help);
    }
  }

  /**
   * Runs the command.
   *
   * @param array<string, mixed> $options
   *   The options.
   *
   * @return \Symfony\Component\Console\Tester\ApplicationTester
   *   The tester with the result.
   */
  protected function sanitize(array $options = []): ApplicationTester {
    return $this->runCommand(['command' => 'sanitize files'] + $options);
  }

}
