<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Functional\Prompts\Handlers;

use DrevOps\VortexInstaller\Prompts\Handlers\AiCodeInstructions;
use DrevOps\VortexInstaller\Command\InstallCommand;
use DrevOps\VortexInstaller\Prompts\Handlers\HostingProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

#[CoversClass(HostingProvider::class)]
class HostingProviderHandlerProcessTest extends AbstractHandlerProcessTestCase {

  public static function dataProviderHandlerProcess(): \Iterator {
    yield 'hosting_acquia' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[HostingProvider::id()] = HostingProvider::ACQUIA;
          $test->prompts[AiCodeInstructions::id()] = TRUE;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          // Cannot assert for the full absence of 'lagoon' since we use Lagoon
          // images for local and CI even with Acquia.
          $test->assertSutNotContains('lagoon_');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_FETCH_FILES_SOURCE=acquia');
          $test->assertFileNotContainsString(static::$sut . '/.env', 'VORTEX_FETCH_FILES_URL');
      }),
    ];
    yield 'hosting_lagoon' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[HostingProvider::id()] = HostingProvider::LAGOON;
          $test->prompts[AiCodeInstructions::id()] = TRUE;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertSutNotContains('acquia');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_FETCH_FILES_SOURCE=lagoon');
          $test->assertFileNotContainsString(static::$sut . '/.env', 'VORTEX_FETCH_FILES_URL');
      }),
    ];
    yield 'hosting_quant_hosting' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[HostingProvider::id()] = HostingProvider::QUANT_HOSTING;
          $test->prompts[AiCodeInstructions::id()] = TRUE;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertSutNotContains('acquia');
          // The stack comes from the overlay directory, which does not stay.
          $test->assertFileExists(static::$sut . '/.docker/app.dockerfile');
          $test->assertFileDoesNotExist(static::$sut . '/.docker/cli.dockerfile');
          $test->assertDirectoryDoesNotExist(static::$sut . '/.quant-hosting');
          // The application is in its own directory.
          $test->assertFileExists(static::$sut . '/src/composer.json');
          $test->assertFileExists(static::$sut . '/src/web/sites/default/includes/providers/settings.quant_hosting.php');
          $test->assertFileDoesNotExist(static::$sut . '/composer.json');
          $test->assertDirectoryDoesNotExist(static::$sut . '/web');
      }),
    ];
  }

  #[RunInSeparateProcess]
  public function testQuantHostingUpdate(): void {
    $options = $this->installOptions;
    $options[InstallCommand::OPTION_PROMPTS] = json_encode([HostingProvider::id() => HostingProvider::QUANT_HOSTING]);
    $this->runNonInteractiveInstall(options: $options);
    $this->assertFileExists(static::$sut . '/src/composer.json');
    $installed = $this->hashFiles(static::$sut);

    // The second run has no answers: it discovers them from the project,
    // whose application files are not in the root.
    $this->runNonInteractiveInstall(options: $this->installOptions);

    $this->assertApplicationOutputContains('It looks like Vortex is already installed into this project');
    $updated = $this->hashFiles(static::$sut);
    // The demo database URL is written to '.env' when demo content is
    // prepared for an installed project, on any hosting provider.
    unset($installed['.env'], $updated['.env']);
    $this->assertSame($installed, $updated, 'An update from the same version of the template does not change the project.');
    $this->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DOCTOR_CONTAINER_SERVICES="cli database"');
  }

  /**
   * Hash the files of a directory.
   *
   * @return array<string, string>
   *   Hashes of the files keyed by their paths within the directory.
   */
  protected function hashFiles(string $dir): array {
    $hashes = [];

    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
      // Paths are compared with forward slashes on every platform.
      $path = str_replace('\\', '/', substr((string) $file->getPathname(), strlen($dir) + 1));
      // The report of an installation is written on every run.
      if ($file->isFile() && !str_starts_with($path, '.logs/') && !str_starts_with($path, '.git/')) {
        $hashes[$path] = (string) hash_file('sha256', $file->getPathname());
      }
    }

    ksort($hashes);

    return $hashes;
  }

}
