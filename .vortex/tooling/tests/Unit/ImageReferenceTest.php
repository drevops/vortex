<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\ImageReference;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests reading the names of images.
 */
#[CoversClass(ImageReference::class)]
#[Group('cli')]
class ImageReferenceTest extends UnitTestCase {

  const DIGEST = 'sha256:1111111111111111111111111111111111111111111111111111111111111111';

  #[DataProvider('dataProviderParse')]
  public function testParse(string $value, ?string $expected, ?string $expected_tag = NULL): void {
    $image = ImageReference::parse($value);

    $this->assertSame($expected, $image instanceof ImageReference ? (string) $image : NULL);
    $this->assertSame($expected_tag, $image?->tag);
  }

  public static function dataProviderParse(): array {
    return [
      'registry' => ['ghcr.io/myorg/mysite', 'ghcr.io/myorg/mysite:latest'],
      'registry and tag' => ['ghcr.io/myorg/mysite:1.0', 'ghcr.io/myorg/mysite:1.0', '1.0'],
      'digest' => ['ghcr.io/myorg/mysite@' . self::DIGEST, 'ghcr.io/myorg/mysite@' . self::DIGEST],
      'tag and digest' => ['ghcr.io/myorg/mysite:1.0@' . self::DIGEST, 'ghcr.io/myorg/mysite@' . self::DIGEST, '1.0'],
      'port' => ['localhost:5000/mysite:1.0', 'localhost:5000/mysite:1.0', '1.0'],
      'localhost' => ['localhost/mysite', 'localhost/mysite:latest'],
      'host in capitals' => ['GHCR.io/myorg/mysite', 'ghcr.io/myorg/mysite:latest'],
      'Docker Hub' => ['docker.io/myorg/mysite', 'docker.io/myorg/mysite:latest'],
      'Docker Hub without the host' => ['myorg/mysite', 'docker.io/myorg/mysite:latest'],
      'Docker Hub with another host' => ['index.docker.io/myorg/mysite', 'docker.io/myorg/mysite:latest'],
      'official image' => ['mariadb:11', 'docker.io/library/mariadb:11', '11'],
      'separators' => ['my_org/a.b-c/d__e/f--g', 'docker.io/my_org/a.b-c/d__e/f--g:latest'],
      'empty' => ['', NULL],
      'option' => ['--help', NULL],
      'capitals' => ['ghcr.io/MyOrg/mysite', NULL],
      'only a port' => ['mysite:5000/', NULL],
      'path' => ['./client.sql', NULL],
      'absolute path' => ['/client.sql', NULL],
      'parent directory' => ['ghcr.io/../mysite', NULL],
      'URL' => ['https://ghcr.io/myorg/mysite', NULL],
      'user and password' => ['user:pass@ghcr.io/myorg/mysite', NULL],
      'line break' => ["ghcr.io/myorg/mysite\n", NULL],
      'space' => ['ghcr.io/myorg/my site', NULL],
      'empty tag' => ['ghcr.io/myorg/mysite:', NULL],
      'tag that looks like an option' => ['ghcr.io/myorg/mysite:-x', NULL],
      'short digest' => ['ghcr.io/myorg/mysite@sha256:11', NULL],
    ];
  }

  public function testOtherNamesOfImage(): void {
    $image = ImageReference::parse('myorg/mysite:1.0@' . self::DIGEST);

    $this->assertInstanceOf(ImageReference::class, $image);
    $this->assertSame('docker.io/myorg/mysite', $image->getName());
    $this->assertSame('docker.io/myorg/mysite:2.0', (string) $image->withTag('2.0'));
    $this->assertSame('docker.io/myorg/mysite@' . self::DIGEST, (string) $image->withTag('2.0')->withDigest(self::DIGEST));
  }

}
