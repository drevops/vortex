<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Command\CodeImagesTrait;
use DrevOps\VortexTooling\Command\PullImagesCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Tests 'vortex pull images'.
 */
#[CoversClass(PullImagesCommand::class)]
#[CoversTrait(CodeImagesTrait::class)]
#[Group('cli')]
class PullImagesCommandTest extends CodeImagesTestCase {

  protected function setUp(): void {
    parent::setUp();

    self::envSet('VORTEX_CI_IMAGE_DIGESTS', sprintf('cli=%s,database=%s', self::DIGESTS['cli'], self::DIGESTS['database']));
  }

  public function testPull(): void {
    self::envSetMultiple(['VORTEX_CI_IMAGE_REGISTRY_USER' => 'user', 'VORTEX_CI_IMAGE_REGISTRY_PASS' => 'SECRET']);
    $this->createDockerWithImages(['remote' => self::createRemoteImages()]);

    $tester = $this->pull();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame(self::DIGESTS['cli'], $this->readLocalImage(self::CLI)['digest'] ?? NULL);
    $this->assertSame(self::DIGESTS['database'], $this->readLocalImage(self::DATABASE)['digest'] ?? NULL);

    // The branch tag can move, so it is never read.
    $pulls = array_values(array_filter($this->getImageCalls(), static fn(string $call): bool => str_contains($call, ' pull ')));
    $this->assertSame([
      sprintf('--config DIR pull %s@%s', self::REPOSITORY, self::DIGESTS['cli']),
      sprintf('--config DIR pull %s@%s', self::REPOSITORY, self::DIGESTS['database']),
    ], $pulls);
    $this->assertStringNotContainsString('SECRET', $tester->getDisplay() . $tester->getErrorOutput());
  }

  public function testPullOfSomeServices(): void {
    $this->createDockerWithImages(['remote' => self::createRemoteImages()]);

    $tester = $this->pull(['--ci-image-digests' => ['cli=' . self::DIGESTS['cli']]]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame(self::DIGESTS['cli'], $this->readLocalImage(self::CLI)['digest'] ?? NULL);
    $this->assertSame([], $this->readLocalImage(self::DATABASE));
  }

  #[DataProvider('dataProviderRepositoryProblems')]
  #[DataProvider('dataProviderProblems')]
  public function testProblems(array $shell, string $expected, bool $has_docker = TRUE): void {
    self::envSetMultiple($shell);

    if ($has_docker) {
      $this->createDockerWithImages();
    }

    $tester = $this->pull();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
    $this->assertStringNotContainsString(' pull ', ' ' . implode("\n ", $this->getImageCalls()));
  }

  public static function dataProviderProblems(): array {
    $digest = self::DIGESTS['cli'];

    return [
      'no digests' => [['VORTEX_CI_IMAGE_DIGESTS' => ''], 'VORTEX_CI_IMAGE_DIGESTS is required'],
      'only separators' => [['VORTEX_CI_IMAGE_DIGESTS' => ','], 'VORTEX_CI_IMAGE_DIGESTS has no digests.'],
      'tag instead of a digest' => [['VORTEX_CI_IMAGE_DIGESTS' => 'cli=latest'], 'such as cli=sha256:..., but it has "cli=latest".'],
      '2 digests for a service' => [['VORTEX_CI_IMAGE_DIGESTS' => sprintf('cli=%s,cli=%s', $digest, $digest)], 'VORTEX_CI_IMAGE_DIGESTS has 2 digests for "cli".'],
      'unknown service' => [['VORTEX_CI_IMAGE_DIGESTS' => 'other=' . $digest], 'names services that the Compose files do not build: other.'],
      'service without a build' => [['VORTEX_CI_IMAGE_DIGESTS' => 'cache=' . $digest], 'names services that the Compose files do not build: cache.'],
      'without Docker' => [[], 'Code images need Docker, which is not available here.', FALSE],
    ];
  }

  public function testMissingImage(): void {
    $this->createDockerWithImages();

    $tester = $this->pull();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString(sprintf('Docker cannot download the image %s@%s', self::REPOSITORY, self::DIGESTS['cli']), $tester->getErrorOutput());
  }

  public function testScriptThatPullsNothing(): void {
    mkdir('scripts/vortex/pull-images', 0755, TRUE);
    file_put_contents('scripts/vortex/pull-images/pull-images.sh', "#!/usr/bin/env bash\necho \"\$VORTEX_STEP_REPOSITORY \$VORTEX_STEP_DIGESTS\"\n");
    chmod('scripts/vortex/pull-images/pull-images.sh', 0755);
    $this->createDockerWithImages(['remote' => self::createRemoteImages()]);

    $tester = $this->pull();

    $this->assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertStringContainsString(self::REPOSITORY . ' cli=' . self::DIGESTS['cli'], $tester->getDisplay());
    $this->assertStringContainsString('Expected after the step: every service has the image with its digest.', $tester->getErrorOutput());
  }

  /**
   * Runs the command.
   */
  protected function pull(array $options = []): ApplicationTester {
    return $this->runCommand(['command' => 'pull images'] + $options);
  }

  /**
   * Creates the images that another job sent.
   */
  protected static function createRemoteImages(): array {
    return [
      self::REPOSITORY . ':run.20261225-020000.aaaaaaaaaaaa.cli' => ['digest' => self::DIGESTS['cli']],
      self::REPOSITORY . ':run.20261225-020000.bbbbbbbbbbbb.database' => ['digest' => self::DIGESTS['database']],
    ];
  }

}
