<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Command\CodeImagesTrait;
use DrevOps\VortexTooling\Command\PruneImagesCommand;
use DrevOps\VortexTooling\HttpResponse;
use DrevOps\VortexTooling\Registry\DockerHubRegistry;
use DrevOps\VortexTooling\Registry\GithubRegistry;
use DrevOps\VortexTooling\Registry\Registry;
use DrevOps\VortexTooling\Tests\Fixtures\RecordingHttpClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Tests 'vortex prune images'.
 */
#[CoversClass(PruneImagesCommand::class)]
#[CoversClass(Registry::class)]
#[CoversClass(GithubRegistry::class)]
#[CoversClass(DockerHubRegistry::class)]
#[CoversTrait(CodeImagesTrait::class)]
#[Group('cli')]
class PruneImagesCommandTest extends CodeImagesTestCase {

  const GITHUB = 'https://api.github.com';

  const HUB = 'https://hub.docker.com/v2';

  const OLD = 'run.20261220-020000.aaaaaaaaaaaa.cli';

  const OLD_DATABASE = 'run.20261220-020000.bbbbbbbbbbbb.database';

  /**
   * The HTTP client of the command.
   */
  protected RecordingHttpClient $http;

  protected function setUp(): void {
    parent::setUp();

    self::envSetMultiple(['VORTEX_CI_IMAGE_REGISTRY_USER' => 'user', 'VORTEX_CI_IMAGE_REGISTRY_PASS' => 'SECRET']);
    $this->http = new RecordingHttpClient();
  }

  #[DataProvider('dataProviderGithub')]
  public function testGithub(string $repository, string $type, string $package): void {
    self::envSet('VORTEX_CI_IMAGE_REPOSITORY', $repository);
    $recent = 'run.' . gmdate('Ymd-His', time() - 23 * 3600) . '.cccccccccccc.cli';
    $versions = [
      self::createVersion(1, [self::OLD]),
      self::createVersion(2, [self::OLD_DATABASE]),
      self::createVersion(3, ['cli-2.x']),
      self::createVersion(4, [self::OLD, 'cli-main']),
      self::createVersion(5, ['latest']),
      self::createVersion(6, [self::OLD, 'latest']),
      self::createVersion(7, ['prod.sanitized.20201225-020000']),
      self::createVersion(8, [$recent]),
      self::createVersion(9, [self::OLD, $recent]),
      self::createVersion(10, []),
      ['id' => 11],
      ['id' => 'wrong', 'metadata' => ['container' => ['tags' => [self::OLD]]]],
      'wrong',
    ];
    $this->http->responses = [
      self::respond(['type' => $type]),
      self::respond([...$versions, ...array_map(static fn(int $id): array => self::createVersion($id, ['cli-branch']), range(100, 186))]),
      self::respond([self::createVersion(12, [self::OLD, self::OLD_DATABASE]), self::createVersion(13, [self::OLD]), self::createVersion(14, [self::OLD])]),
      self::respond(self::createVersion(1, [self::OLD])),
      new HttpResponse(204),
      self::respond(self::createVersion(2, [self::OLD_DATABASE])),
      new HttpResponse(404),
      self::respond(self::createVersion(12, [self::OLD, self::OLD_DATABASE])),
      new HttpResponse(204),
      // A push added a tag, and another job removed the image.
      self::respond(self::createVersion(13, [self::OLD, $recent])),
      new HttpResponse(404),
    ];

    $tester = $this->prune();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame([
      'GET ' . self::GITHUB . '/users/myorg',
      'GET ' . self::GITHUB . $package . '/versions?per_page=100&page=1',
      'GET ' . self::GITHUB . $package . '/versions?per_page=100&page=2',
      'GET ' . self::GITHUB . $package . '/versions/1',
      'DELETE ' . self::GITHUB . $package . '/versions/1',
      'GET ' . self::GITHUB . $package . '/versions/2',
      'DELETE ' . self::GITHUB . $package . '/versions/2',
      'GET ' . self::GITHUB . $package . '/versions/12',
      'DELETE ' . self::GITHUB . $package . '/versions/12',
      'GET ' . self::GITHUB . $package . '/versions/13',
      'GET ' . self::GITHUB . $package . '/versions/14',
    ], $this->getRequests());
    $this->assertSame(['Authorization: Bearer SECRET', 'Accept: application/vnd.github+json', 'User-Agent: vortex'], $this->http->requests[5]['headers']);
    $this->assertStringContainsString('Removed ' . self::OLD . ', ' . self::OLD_DATABASE, $tester->getDisplay());
    $this->assertStringContainsString('Removed 3 of 101 images.', $tester->getDisplay());
    $this->assertStringNotContainsString('SECRET', $tester->getDisplay() . $tester->getErrorOutput());
  }

  public static function dataProviderGithub(): array {
    return [
      'organization' => ['ghcr.io/myorg/mysite', 'Organization', '/orgs/myorg/packages/container/mysite'],
      'person' => ['ghcr.io/myorg/mysite', 'User', '/users/myorg/packages/container/mysite'],
      'name with a slash' => ['ghcr.io/myorg/mysite/code', 'Organization', '/orgs/myorg/packages/container/mysite%2Fcode'],
    ];
  }

  public function testDockerHub(): void {
    self::envSet('VORTEX_CI_IMAGE_REPOSITORY', 'docker.io/myorg/mysite');
    $this->http->responses = [
      self::respond(['access_token' => 'TOKEN']),
      // The next page is counted, so another host never gets the token.
      self::respond(['next' => 'https://example.com/steal', 'results' => [['name' => self::OLD], ['name' => 'cli-2.x'], ['name' => 'latest']]]),
      self::respond(['next' => NULL, 'results' => [['name' => self::OLD_DATABASE], ['name' => 'prod.sanitized.20201225-020000'], ['name' => 5]]]),
      new HttpResponse(204),
      new HttpResponse(404),
    ];

    $tester = $this->prune();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame([
      'POST ' . self::HUB . '/auth/token',
      'GET ' . self::HUB . '/namespaces/myorg/repositories/mysite/tags?page_size=100&page=1',
      'GET ' . self::HUB . '/namespaces/myorg/repositories/mysite/tags?page_size=100&page=2',
      'DELETE ' . self::HUB . '/repositories/myorg/mysite/tags/' . self::OLD . '/',
      'DELETE ' . self::HUB . '/repositories/myorg/mysite/tags/' . self::OLD_DATABASE . '/',
    ], $this->getRequests());
    $this->assertSame('{"identifier":"user","secret":"SECRET"}', $this->http->requests[0]['body']);
    $this->assertSame(['Authorization: Bearer TOKEN'], $this->http->requests[4]['headers']);
    $this->assertStringContainsString('Removed 2 of 5 images.', $tester->getDisplay());
  }

  /**
   * Tests the errors of the registries.
   *
   * @param string $repository
   *   The repository.
   * @param list<\DrevOps\VortexTooling\HttpResponse> $responses
   *   The responses of the registry.
   * @param string $expected
   *   A part of the error.
   */
  #[DataProvider('dataProviderFailures')]
  public function testFailures(string $repository, array $responses, string $expected): void {
    self::envSet('VORTEX_CI_IMAGE_REPOSITORY', $repository);
    $this->http->responses = $responses;

    $tester = $this->prune();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
    $this->assertStringNotContainsString('SECRET', $tester->getErrorOutput());
    $this->assertSame([], $this->http->responses);
  }

  public static function dataProviderFailures(): array {
    $owner = self::respond(['type' => 'Organization']);
    $versions = self::GITHUB . '/orgs/myorg/packages/container/mysite/versions';

    return [
      'GitHub refuses the login' => [self::REPOSITORY, [new HttpResponse(401)], 'The registry answered 401 to GET ' . self::GITHUB . '/users/myorg.'],
      'GitHub does not list' => [self::REPOSITORY, [$owner, new HttpResponse(404)], 'The registry answered 404 to GET ' . $versions],
      'GitHub does not remove' => [self::REPOSITORY, [$owner, self::respond([self::createVersion(1, [self::OLD])]), self::respond(self::createVersion(1, [self::OLD])), new HttpResponse(403)], 'The registry answered 403 to DELETE ' . $versions . '/1.'],
      'GitHub names the permission' => [self::REPOSITORY, [$owner, new HttpResponse(403)], 'A classic personal access token needs the scopes "read:packages" and "delete:packages"'],
      'Docker Hub names the permission' => ['myorg/mysite', [self::respond(['access_token' => 'TOKEN']), new HttpResponse(403)], 'A personal access token needs the permission "Read, Write, Delete".'],
      'Docker Hub refuses the login' => ['myorg/mysite', [new HttpResponse(401)], 'Docker Hub refused the login of user: it answered 401.'],
      'Docker Hub gives no token' => ['myorg/mysite', [self::respond([])], 'Docker Hub refused the login of user'],
    ];
  }

  #[DataProvider('dataProviderRepositoryProblems')]
  #[DataProvider('dataProviderProblems')]
  public function testProblems(array $shell, string $expected): void {
    self::envSetMultiple($shell + ['VORTEX_CI_IMAGE_REGISTRY_USER' => '', 'VORTEX_CI_IMAGE_REGISTRY_PASS' => '']);

    $tester = $this->prune();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
    $this->assertSame([], $this->http->requests);
  }

  public static function dataProviderProblems(): array {
    $login = ['VORTEX_CI_IMAGE_REGISTRY_USER' => 'user', 'VORTEX_CI_IMAGE_REGISTRY_PASS' => 'SECRET'];

    return [
      'no login' => [[], 'VORTEX_CI_IMAGE_REGISTRY_USER and VORTEX_CI_IMAGE_REGISTRY_PASS are required to remove images.'],
      'other registry' => [$login + ['VORTEX_CI_IMAGE_REPOSITORY' => 'localhost:5000/mysite'], 'VORTEX_CI_IMAGE_REPOSITORY is on localhost:5000, but images can be removed only from ghcr.io and docker.io.'],
    ];
  }

  public function testDryRun(): void {
    $tester = $this->runCommand(['command' => 'prune images', '--dry-run' => TRUE], new PruneImagesCommand($this->http));

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('The approval level is "confirm".', $tester->getDisplay());
    $this->assertSame([], $this->http->requests);
  }

  /**
   * Runs the command with an approval.
   */
  protected function prune(): ApplicationTester {
    return $this->runCommand(['command' => 'prune images', '--yes' => TRUE], new PruneImagesCommand($this->http));
  }

  /**
   * Gets the method and the URL of each request.
   */
  protected function getRequests(): array {
    return array_map(static fn(array $request): string => $request['method'] . ' ' . $request['url'], $this->http->requests);
  }

  /**
   * Creates an image in GitHub's form.
   */
  protected static function createVersion(int $id, array $tags): array {
    return ['id' => $id, 'metadata' => ['package_type' => 'container', 'container' => ['tags' => $tags]]];
  }

  /**
   * Creates a successful response.
   */
  protected static function respond(array $data): HttpResponse {
    return new HttpResponse(200, json_encode($data, JSON_THROW_ON_ERROR));
  }

}
