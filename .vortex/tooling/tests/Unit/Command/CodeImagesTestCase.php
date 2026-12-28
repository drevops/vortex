<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

/**
 * Base class for tests of the commands for code images.
 */
abstract class CodeImagesTestCase extends CommandTestCase {

  const REPOSITORY = 'ghcr.io/myorg/mysite';

  const BRANCH_TAG = 'cli-feature-My_branch-84d78ae54d49';

  const CLI = 'docker.io/library/mysite:latest';

  const DATABASE = 'docker.io/library/mysite-database:latest';

  const DIGESTS = [
    'cli' => 'sha256:aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',
    'database' => 'sha256:bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb',
  ];

  const COMPOSE = [
    'name' => 'mysite',
    'services' => [
      'cli' => [
        'build' => ['context' => '/app', 'dockerfile' => 'cli.dockerfile', 'args' => ['WEBROOT' => 'web'], 'labels' => [], 'cache_from' => ['type=local,src=cache'], 'secrets' => [['source' => 'token']]],
        'image' => 'mysite',
        'environment' => ['PASSWORD' => 'SECRET'],
        'platform' => 'linux/amd64',
      ],
      'database' => ['build' => ['context' => '/app', 'dockerfile' => 'database.dockerfile']],
      'cache' => ['image' => 'valkey'],
    ],
    'secrets' => ['token' => ['name' => 'mysite_token', 'environment' => 'TOKEN']],
  ];

  protected function setUp(): void {
    parent::setUp();

    self::envSetMultiple(['COLUMNS' => '1000', 'HOME' => self::$tmp . '/home', 'DOCKER_CONFIG' => '', 'VORTEX_CI_IMAGE_REPOSITORY' => self::REPOSITORY]);
    file_put_contents('compose.json', json_encode(self::COMPOSE, JSON_THROW_ON_ERROR));
  }

  /**
   * Cases of a wrong repository or login, which every command refuses.
   */
  public static function dataProviderRepositoryProblems(): array {
    $depot = static fn(string $variable): array => [$variable => 'registry', $variable . '_REGISTRY_HOST' => 'ghcr.io', $variable . '_REGISTRY_REPOSITORY' => 'myorg/mysite'];

    return [
      'no repository' => [['VORTEX_CI_IMAGE_REPOSITORY' => ''], 'VORTEX_CI_IMAGE_REPOSITORY is required'],
      'tag in the repository' => [['VORTEX_CI_IMAGE_REPOSITORY' => self::REPOSITORY . ':latest'], 'has to name a repository without a tag, such as ghcr.io/myorg/mysite, but it is "ghcr.io/myorg/mysite:latest".'],
      'digest in the repository' => [['VORTEX_CI_IMAGE_REPOSITORY' => self::REPOSITORY . '@' . self::DIGESTS['cli']], 'has to name a repository without a tag'],
      'option as a repository' => [['VORTEX_CI_IMAGE_REPOSITORY' => '--help'], 'has to name a repository without a tag'],
      'user without a password' => [['VORTEX_CI_IMAGE_REGISTRY_USER' => 'user'], 'VORTEX_CI_IMAGE_REGISTRY_USER and VORTEX_CI_IMAGE_REGISTRY_PASS have to be set together.'],
      'password without a user' => [['VORTEX_CI_IMAGE_REGISTRY_PASS' => 'SECRET'], 'have to be set together.'],
      'repository of a depot' => [$depot('VORTEX_DB_DEPOT2'), 'VORTEX_CI_IMAGE_REPOSITORY is the repository of VORTEX_DB_DEPOT2, which holds database images. Name another one.'],
      'repository of a depot of the second database' => [$depot('VORTEX_DB2_DEPOT'), 'is the repository of VORTEX_DB2_DEPOT'],
      'depot without a repository' => [['VORTEX_DB_DEPOT' => 'registry', 'VORTEX_DB_DEPOT_REGISTRY_HOST' => 'ghcr.io'], 'VORTEX_DB_DEPOT_REGISTRY_REPOSITORY'],
    ];
  }

}
