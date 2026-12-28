<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Command\CodeImagesTrait;
use DrevOps\VortexTooling\Command\PushImagesCommand;
use DrevOps\VortexTooling\DockerImages;
use DrevOps\VortexTooling\DockerLogin;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Tests 'vortex push images'.
 */
#[CoversClass(PushImagesCommand::class)]
#[CoversClass(DockerImages::class)]
#[CoversClass(DockerLogin::class)]
#[CoversTrait(CodeImagesTrait::class)]
#[Group('cli')]
class PushImagesCommandTest extends CodeImagesTestCase {

  protected function setUp(): void {
    parent::setUp();

    self::envSet('VORTEX_CI_IMAGE_TAG', 'feature/My_branch');
  }

  public function testPush(): void {
    $this->createDockerWithImages(['local' => self::createBuiltImages()]);

    $tester = $this->push(['--ci-image-digests-file' => 'digests.txt']);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());

    $tags = $this->readRemoteTags();
    $this->assertCount(3, $tags);
    $this->assertMatchesRegularExpression('/^run\.\d{8}-\d{6}\.a{12}\.cli$/D', $tags[0]);
    $this->assertSame('cli-feature-My_branch', $tags[1]);
    // The image of the database never gets the branch tag.
    $this->assertMatchesRegularExpression('/^run\.\d{8}-\d{6}\.b{12}\.database$/D', $tags[2]);

    $digests = sprintf('cli=%s,database=%s', self::DIGESTS['cli'], self::DIGESTS['database']);
    $this->assertStringEqualsFile('digests.txt', $digests . PHP_EOL);
    $this->assertStringContainsString('VORTEX_CI_IMAGE_DIGESTS=' . $digests, $tester->getDisplay());
    $this->assertStringContainsString(sprintf('cli: %s@%s', self::REPOSITORY, self::DIGESTS['cli']), $tester->getDisplay());
    // Only the names that Compose uses are left on this machine.
    $this->assertSame([self::CLI, self::DATABASE], array_keys((array) $this->readImages()['local']));
  }

  public function testBuildFile(): void {
    $this->createDockerWithImages(['local' => self::createBuiltImages()]);

    $tester = $this->push();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame('compose --project-directory . --file - build', $this->getImageCalls()[1]);
    $this->assertStringNotContainsString('SECRET', (string) file_get_contents('build.json'));
    $this->assertSame([
      'name' => 'mysite',
      'services' => [
        'cli' => [
          'build' => [
            'context' => '/app',
            'dockerfile' => 'cli.dockerfile',
            'args' => ['WEBROOT' => 'web'],
            'cache_from' => ['type=local,src=cache', 'type=registry,ref=ghcr.io/myorg/mysite:cli-feature-My_branch'],
            'secrets' => [['source' => 'token']],
            'cache_to' => ['type=inline'],
          ],
          'image' => 'mysite',
          'platform' => 'linux/amd64',
        ],
        'database' => ['build' => ['context' => '/app', 'dockerfile' => 'database.dockerfile']],
      ],
      'secrets' => ['token' => ['name' => 'mysite_token', 'environment' => 'TOKEN']],
    ], self::readJson('build.json'));
    $this->assertSame('1', self::readJson('build-env.json')['BUILDX_NO_DEFAULT_ATTESTATIONS'] ?? NULL);
  }

  public function testLogin(): void {
    mkdir('home/.docker/buildx', 0755, TRUE);
    file_put_contents('home/.docker/buildx/marker', 'kept');
    file_put_contents('home/.docker/config.json', json_encode(['auths' => ['other.io' => ['auth' => 'b3RoZXI=']]]));
    self::envSetMultiple(['VORTEX_CI_IMAGE_REGISTRY_USER' => 'user', 'VORTEX_CI_IMAGE_REGISTRY_PASS' => 'SECRET']);
    $this->createDockerWithImages(['local' => self::createBuiltImages()]);

    $tester = $this->push();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $login = ['ghcr.io' => ['auth' => base64_encode('user:SECRET')]];
    // A base image can be in another registry, but a push needs only this one.
    $this->assertSame(['auths' => $login + ['other.io' => ['auth' => 'b3RoZXI=']]], self::readJson('build-config.json'));
    $this->assertSame(['auths' => $login], self::readJson('docker-config.json'));
    $this->assertStringNotContainsString('SECRET', $tester->getDisplay() . $tester->getErrorOutput());
    $this->assertSame([], glob('.artifacts/tmp/*'));
    $this->assertStringEqualsFile('home/.docker/buildx/marker', 'kept');
  }

  #[DataProvider('dataProviderDatabase')]
  public function testDatabase(string $variable, ?string $copy, bool $is_sent): void {
    self::envSet('VORTEX_DB_IMAGE', $variable);
    $this->createDockerWithImages(['local' => self::createBuiltImages($copy)]);

    $tester = $this->push();

    $this->assertSame($is_sent ? 0 : 1, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertCount($is_sent ? 3 : 0, $this->readRemoteTags());

    if (!$is_sent) {
      $this->assertStringContainsString('The image of the service "database" counts as real data', $tester->getErrorOutput());
    }
  }

  public static function dataProviderDatabase(): array {
    return [
      'empty base image' => ['', NULL, TRUE],
      'sanitized data' => ['ghcr.io/myorg/mysite-database', 'db.prod.sanitized.20261225-020000', TRUE],
      'raw data' => ['ghcr.io/myorg/mysite-database', 'db.prod.raw.20261225-020000', FALSE],
      'data without a label' => ['ghcr.io/myorg/mysite-database', NULL, FALSE],
      'raw data that the variable does not name' => ['', 'db.prod.raw.20261225-020000', FALSE],
    ];
  }

  #[DataProvider('dataProviderRepositoryProblems')]
  #[DataProvider('dataProviderProblems')]
  public function testProblems(array $shell, string $expected, bool $has_docker = TRUE): void {
    self::envSetMultiple($shell);

    if ($has_docker) {
      $this->createDockerWithImages(['local' => self::createBuiltImages()]);
    }

    $tester = $this->push();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
    $this->assertStringNotContainsString('SECRET', $tester->getErrorOutput());
    $this->assertSame([], $this->getImageCalls());
  }

  public static function dataProviderProblems(): array {
    return [
      'no tag' => [['VORTEX_CI_IMAGE_TAG' => ''], 'VORTEX_CI_IMAGE_TAG is required'],
      'without Docker' => [[], 'Code images need Docker, which is not available here.', FALSE],
      'on hosting' => [['LAGOON_ENVIRONMENT_TYPE' => 'development'], 'Code images need Docker, which is not available here.'],
    ];
  }

  #[DataProvider('dataProviderFailures')]
  public function testFailures(array $images, ?string $compose, array $options, string $expected): void {
    $this->createDockerWithImages($images);

    if ($compose !== NULL) {
      file_put_contents('compose.json', $compose);
    }

    $tester = $this->push($options);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
  }

  public static function dataProviderFailures(): array {
    $local = ['local' => self::createBuiltImages()];

    return [
      'Compose fails' => [['fail' => ['compose config']], NULL, [], 'Docker Compose cannot read the project: denied: compose config'],
      'no project' => [[], '[]', [], 'Docker Compose did not describe the project.'],
      'nothing to build' => [[], '{"name": "mysite", "services": {"cache": {"image": "valkey"}}}', [], 'No service in the Compose files has a build'],
      'build fails' => [['fail' => ['compose --project-directory']], NULL, [], '"docker compose build" failed with exit code 7.'],
      'image is missing' => [['local' => [self::CLI => ['digest' => self::DIGESTS['cli']]]], NULL, [], 'The image docker.io/library/mysite-database:latest of the service "database" is not on this machine.'],
      'push fails' => [$local + ['fail' => ['push']], NULL, [], 'Docker cannot send the image ghcr.io/myorg/mysite:run.'],
      'digests cannot be written' => [$local, NULL, ['--ci-image-digests-file' => 'missing/digests.txt'], 'The file missing/digests.txt is not writable.'],
    ];
  }

  public function testDryRun(): void {
    $this->createDockerWithImages(['local' => self::createBuiltImages()]);

    $tester = $this->push(['--dry-run' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('The approval level is "confirm".', $tester->getDisplay());
    $this->assertSame(['compose config --format json'], $this->getImageCalls());
  }

  /**
   * Runs the command with an approval.
   */
  protected function push(array $options = []): ApplicationTester {
    return $this->runCommand(['command' => 'push images', '--yes' => TRUE] + $options);
  }

  /**
   * Creates the images that a build leaves on this machine.
   */
  protected static function createBuiltImages(?string $copy = NULL): array {
    return [
      self::CLI => ['digest' => self::DIGESTS['cli']],
      self::DATABASE => ['digest' => self::DIGESTS['database']] + ($copy === NULL ? [] : ['copy' => $copy]),
    ];
  }

  /**
   * Reads the tags in the repository, in the order that they were sent.
   */
  protected function readRemoteTags(): array {
    return array_map(static fn(string $name): string => substr($name, strlen(self::REPOSITORY) + 1), array_map(strval(...), array_keys((array) ($this->readImages()['remote'] ?? []))));
  }

  /**
   * Reads a JSON file.
   */
  protected static function readJson(string $path): array {
    return (array) json_decode((string) file_get_contents($path), TRUE, flags: JSON_THROW_ON_ERROR);
  }

}
