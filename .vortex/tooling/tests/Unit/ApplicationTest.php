<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\Application;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Process\Process;

/**
 * Tests the application and its entry point.
 */
#[CoversClass(Application::class)]
#[Group('cli')]
class ApplicationTest extends UnitTestCase {

  /**
   * The command line of the test process.
   */
  protected mixed $originalArgv;

  protected function setUp(): void {
    parent::setUp();

    self::envUnsetPrefix('VORTEX_');
    $this->originalArgv = $_SERVER['argv'] ?? NULL;
  }

  protected function tearDown(): void {
    $_SERVER['argv'] = $this->originalArgv;

    parent::tearDown();
  }

  #[DataProvider('dataProviderCommandLine')]
  public function testCommandLine(array $arguments, int $expected_code, string $expected_output): void {
    $_SERVER['argv'] = ['vortex', '--no-ansi', ...$arguments];
    // Symfony writes a rendered error to the given output, wrapped at the
    // terminal's width.
    self::envSet('COLUMNS', '300');

    $application = new Application();
    $application->setAutoExit(FALSE);
    $output = new BufferedOutput();

    $this->assertSame($expected_code, $application->run(output: $output));
    $this->assertStringContainsString($expected_output, $output->fetch());
  }

  public static function dataProviderCommandLine(): array {
    $list = 'Available commands:';

    return [
      'no command lists the commands' => [[], 0, $list],
      'only options' => [['-v'], 0, $list],
      'list' => [['list'], 0, 'show variables'],
      'command of several words' => [['show', 'variables'], 0, '[ OK ] print-variables'],
      'command of several words as an argument' => [['show', 'steps', 'show', 'variables'], 0, 'print-variables: Print the variables'],
      'command after an option' => [['-v', 'show', 'variables'], 0, '[ OK ] print-variables'],
      'command before an option' => [['show', 'variables', '--help'], 0, 'Print every value in use'],
      'help for a command of several words' => [['help', 'show', 'variables'], 0, 'Print every value in use'],
      'help for a deployment' => [['deploy', '--help'], 0, 'VORTEX_DEPLOY_LAGOON_WEBHOOK_TOKEN'],
      'help for the local check' => [['check', 'local', '--help'], 0, 'VORTEX_CHECK_LOCAL_PORT'],
      'command that begins like a built-in one' => [['help', 'list', 'environments'], 0, 'Print what prod, stage, uat and dev mean here'],
      'help for clearing caches' => [['purge', 'cache', '--help'], 0, 'VORTEX_PURGE_CACHE_ENVIRONMENT'],
      'help for removing an environment' => [['remove', 'environment', '--help'], 0, 'VORTEX_REMOVE_ENVIRONMENT_SKIP_BRANCHES'],
      'help alone' => [['help'], 0, 'Display help for a command'],
      'beginning of a name does not run it' => [['show'], 1, 'The command "show" does not exist. Did you mean "show info" or "show steps" or "show variables"? Run "vortex list" to see every command.'],
      'abbreviation of a built-in name does not run it' => [['lis'], 1, 'Did you mean "list" or "list environments"?'],
      'unknown command' => [['missing'], 1, 'The command "missing" does not exist. Run "vortex list" to see every command.'],
      'extra argument' => [['show', 'variables', 'extra'], 1, 'No arguments expected for "show variables" command, got "extra".'],
    ];
  }

  #[DataProvider('dataProviderEntryPoint')]
  public function testEntryPoint(array $layout, int $expected_code, string $expected_output): void {
    $package = dirname(__DIR__, 2);
    $script = $package . '/src/vortex';

    if ($layout !== []) {
      $dir = self::$tmp . '/' . $layout['script'];
      mkdir($dir, 0755, TRUE);
      $script = $dir . '/vortex';
      copy($package . '/src/vortex', $script);
    }

    if (isset($layout['autoloader'])) {
      file_put_contents(self::$tmp . '/' . $layout['autoloader'], sprintf('<?php return require %s;', var_export($package . '/vendor/autoload.php', TRUE)));
    }

    file_put_contents(self::$tmp . '/.env', 'VORTEX_TEST_PLAIN=from-project');

    $process = new Process([PHP_BINARY, $script, 'show', 'variables'], self::$tmp);
    $process->run();

    $this->assertSame($expected_code, $process->getExitCode(), $process->getErrorOutput());
    $this->assertStringContainsString($expected_output, $process->getOutput() . $process->getErrorOutput());
  }

  public static function dataProviderEntryPoint(): array {
    return [
      'own checkout' => [[], 0, 'from-project'],
      'installed in a project' => [['script' => 'vendor/drevops/vortex-tooling/src', 'autoloader' => 'vendor/autoload.php'], 0, 'from-project'],
      'no autoloader' => [['script' => 'vendor/drevops/vortex-tooling/src'], 1, "Run 'composer install' first."],
    ];
  }

}
