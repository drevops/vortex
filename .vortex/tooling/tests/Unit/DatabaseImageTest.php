<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\DatabaseImage;
use DrevOps\VortexTooling\ImageReference;
use DrevOps\VortexTooling\Variables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the image that the database container starts from.
 */
#[CoversClass(DatabaseImage::class)]
#[Group('cli')]
class DatabaseImageTest extends UnitTestCase {

  const DIGEST = 'sha256:1111111111111111111111111111111111111111111111111111111111111111';

  const DEPOTS = [
    'VORTEX_DB_DEPOT' => 's3',
    'VORTEX_DB_DEPOT2' => 'registry',
    'VORTEX_DB_DEPOT2_REGISTRY_HOST' => 'ghcr.io',
    'VORTEX_DB_DEPOT2_REGISTRY_REPOSITORY' => 'myorg/mysite',
    'VORTEX_DB_DEPOT3' => 'registry',
    'VORTEX_DB_DEPOT3_REGISTRY_HOST' => 'docker.io',
    'VORTEX_DB_DEPOT3_REGISTRY_REPOSITORY' => 'myorg/mysite',
  ];

  #[DataProvider('dataProviderGet')]
  public function testGet(array $env, string $expected): void {
    $this->assertSame($expected, (string) DatabaseImage::get(new Variables([], [], $env + self::DEPOTS)));
  }

  public static function dataProviderGet(): array {
    return [
      'without a tag' => [['VORTEX_DB_IMAGE' => 'ghcr.io/myorg/mysite'], 'ghcr.io/myorg/mysite:latest'],
      'latest' => [['VORTEX_DB_IMAGE' => 'ghcr.io/myorg/mysite:latest'], 'ghcr.io/myorg/mysite:latest'],
      'second registry' => [['VORTEX_DB_IMAGE' => 'docker.io/myorg/mysite'], 'docker.io/myorg/mysite:latest'],
      'Docker Hub without the host' => [['VORTEX_DB_IMAGE' => 'myorg/mysite'], 'docker.io/myorg/mysite:latest'],
      'digest in CI' => [['CI' => 'true', 'VORTEX_DB_IMAGE' => 'ghcr.io/myorg/mysite@' . self::DIGEST], 'ghcr.io/myorg/mysite@' . self::DIGEST],
    ];
  }

  #[DataProvider('dataProviderProblems')]
  public function testProblems(array $env, string $expected): void {
    $this->expectException(\UnexpectedValueException::class);
    $this->expectExceptionMessage($expected);

    DatabaseImage::get(new Variables([], [], $env + self::DEPOTS));
  }

  public static function dataProviderProblems(): array {
    $settings = 'VORTEX_DB_DEPOT2_REGISTRY_HOST and VORTEX_DB_DEPOT2_REGISTRY_REPOSITORY, or VORTEX_DB_DEPOT3_REGISTRY_HOST and VORTEX_DB_DEPOT3_REGISTRY_REPOSITORY name "ghcr.io/myorg/mysite" or "docker.io/myorg/mysite".';

    return [
      'no registry depot' => [['VORTEX_DB_DEPOT2' => '', 'VORTEX_DB_DEPOT3' => '', 'VORTEX_DB_IMAGE' => 'myorg/mysite'], 'VORTEX_DB_IMAGE needs a registry depot. Set VORTEX_DB_DEPOT, or a numbered one, to "registry".'],
      'image storage without a registry depot' => [
        ['VORTEX_DB_DEPOT2' => '', 'VORTEX_DB_DEPOT3' => '', 'VORTEX_DB_IMAGE' => 'myorg/mysite', 'VORTEX_DB_STORAGE' => 'image'],
        'VORTEX_DB_STORAGE is "image", so 1 depot has to be a registry. Set VORTEX_DB_DEPOT, or a numbered one, to "registry". [image-no-registry]',
      ],
      'empty' => [[], 'VORTEX_DB_IMAGE is empty. Set it to "ghcr.io/myorg/mysite".'],
      'another image' => [['VORTEX_DB_IMAGE' => 'ghcr.io/myorg/other'], 'VORTEX_DB_IMAGE is "ghcr.io/myorg/other", but ' . $settings],
      'another registry' => [['VORTEX_DB_IMAGE' => 'quay.io/myorg/mysite'], 'VORTEX_DB_IMAGE is "quay.io/myorg/mysite", but ' . $settings],
      'not a name' => [['VORTEX_DB_IMAGE' => 'My Site'], 'VORTEX_DB_IMAGE is "My Site", but ' . $settings],
      'tag' => [['VORTEX_DB_IMAGE' => 'ghcr.io/myorg/mysite:1.0'], 'To run an earlier image, use "vortex import db image ghcr.io/myorg/mysite:1.0".'],
      'digest outside of CI' => [['VORTEX_DB_IMAGE' => 'ghcr.io/myorg/mysite@' . self::DIGEST], 'but only CI can use a digest. Set it to "ghcr.io/myorg/mysite".'],
      'repository with a tag' => [['VORTEX_DB_DEPOT2_REGISTRY_REPOSITORY' => 'myorg/mysite:1.0', 'VORTEX_DB_IMAGE' => 'ghcr.io/myorg/mysite'], 'VORTEX_DB_DEPOT2_REGISTRY_HOST and VORTEX_DB_DEPOT2_REGISTRY_REPOSITORY have to name an image without a tag, but they are "ghcr.io/myorg/mysite:1.0".'],
    ];
  }

  #[DataProvider('dataProviderFindDepot')]
  public function testFindDepot(string $name, ?string $expected): void {
    $image = ImageReference::parse($name);

    $this->assertInstanceOf(ImageReference::class, $image);
    $this->assertSame($expected, DatabaseImage::findDepot(new Variables([], [], self::DEPOTS), $image)?->name);
  }

  public static function dataProviderFindDepot(): array {
    return [
      'any tag' => ['ghcr.io/myorg/mysite:1.0', 'depot2'],
      'Docker Hub' => ['myorg/mysite', 'depot3'],
      'none' => ['ghcr.io/myorg/other', NULL],
    ];
  }

}
