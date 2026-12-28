<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\CodeImages;
use DrevOps\VortexTooling\ComposeProject;
use DrevOps\VortexTooling\ImageReference;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the names of code images.
 */
#[CoversClass(CodeImages::class)]
#[CoversClass(ComposeProject::class)]
#[Group('cli')]
class CodeImagesTest extends UnitTestCase {

  const NOW = 1798372800;

  #[DataProvider('dataProviderBranchImage')]
  public function testBranchImage(string $service, string $tag, string $expected): void {
    $image = CodeImages::create('ghcr.io/myorg/mysite')->getBranchImage($service, $tag);

    $this->assertMatchesRegularExpression('/^' . preg_quote($expected, '/') . '-[a-f0-9]{12}$/D', (string) $image->tag);
    $this->assertInstanceOf(ImageReference::class, ImageReference::parse((string) $image));
    $this->assertLessThanOrEqual(128, strlen((string) $image->tag));
    // No branch name can make an image look old.
    $this->assertFalse(CodeImages::isRemovable([(string) $image->tag], self::NOW));
  }

  #[DataProvider('dataProviderDifferentBranchImages')]
  public function testDifferentBranchImages(array $first, array $second): void {
    $images = CodeImages::create('ghcr.io/myorg/mysite');

    $this->assertNotSame((string) $images->getBranchImage(...$first), (string) $images->getBranchImage(...$second));
    $this->assertSame((string) $images->getBranchImage(...$first), (string) $images->getBranchImage(...$first));
  }

  public static function dataProviderDifferentBranchImages(): array {
    return [
      'slash and hyphen' => [['cli', 'release/1.0'], ['cli', 'release-1.0']],
      'long branches' => [['cli', str_repeat('a', 200)], ['cli', str_repeat('a', 201)]],
      'service and branch' => [['cli', 'web-main'], ['cli-web', 'main']],
      'name of the other tag' => [['cli', 'a/b'], ['cli', 'a-b-' . substr(hash('sha256', "cli\0a/b"), 0, 12)]],
    ];
  }

  public static function dataProviderBranchImage(): array {
    return [
      'branch' => ['cli', '2.x', 'cli-2.x'],
      'branch with a slash' => ['cli', 'feature/new-thing', 'cli-feature-new-thing'],
      'other characters' => ['cli', "fix/it's  #1", 'cli-fix-it-s-1'],
      'letters of another alphabet' => ['cli', 'é', 'cli--'],
      'name of a run tag' => ['cli', 'run.20201225-020000.aaaaaaaaaaaa.cli', 'cli-run.20201225-020000.aaaaaaaaaaaa.cli'],
      'long branch' => ['cli', str_repeat('a', 200), 'cli-' . str_repeat('a', 111)],
    ];
  }

  public function testRunImage(): void {
    $images = CodeImages::create('mysite');
    $image = $images->getRunImage('cli', 'sha256:' . str_repeat('ab', 32), self::NOW);

    $this->assertSame('docker.io/library/mysite:run.20261227-120000.abababababab.cli', (string) $image);
    $this->assertSame(128, strlen((string) $images->getRunImage(str_repeat('a', 200), 'sha256:' . str_repeat('ab', 32), self::NOW)->tag));
  }

  /**
   * Tests which images can be removed.
   *
   * @param list<string> $tags
   *   The tags of the image.
   * @param bool $expected
   *   Whether it can be removed.
   */
  #[DataProvider('dataProviderIsRemovable')]
  public function testIsRemovable(array $tags, bool $expected): void {
    $this->assertSame($expected, CodeImages::isRemovable($tags, self::NOW));
  }

  public static function dataProviderIsRemovable(): array {
    $old = 'run.20261226-115959.aaaaaaaaaaaa.cli';

    return [
      'no tags' => [[], FALSE],
      'older than 24 hours' => [[$old], TRUE],
      'exactly 24 hours' => [['run.20261226-120000.aaaaaaaaaaaa.cli'], FALSE],
      'database of a run' => [['run.20261220-120000.bbbbbbbbbbbb.database'], TRUE],
      '2 old pushes' => [[$old, 'run.20261220-120000.aaaaaaaaaaaa.cli'], TRUE],
      'old and new push' => [[$old, 'run.20261227-110000.aaaaaaaaaaaa.cli'], FALSE],
      'branch tag' => [[$old, 'cli-2.x'], FALSE],
      'latest' => [['latest'], FALSE],
      'latest of an old push' => [[$old, 'latest'], FALSE],
      'copy in an image depot' => [['prod.sanitized.20201225-020000'], FALSE],
      'similar name' => [['run.20201225-020000.cli'], FALSE],
      'line break after the name' => [[$old . "\n"], FALSE],
    ];
  }

  public function testDigests(): void {
    $digests = ['cli' => 'sha256:' . str_repeat('a', 64), 'web.server_1' => 'sha256:' . str_repeat('b', 64)];

    $this->assertSame($digests, CodeImages::parseDigests(explode(',', CodeImages::formatDigests($digests))));
  }

  public function testServiceWithNumber(): void {
    $project = ComposeProject::parse('{"name": "mysite", "services": {"0": {"build": {"context": ".", "cache_to": ["type=inline"]}}}}');
    $cache = CodeImages::create('mysite')->repository->withTag('0-main');

    $this->assertSame(['0'], $project->getServices());
    $this->assertSame('{"name":"mysite","services":{"0":{"build":{"context":".","cache_to":["type=inline"],"cache_from":["type=registry,ref=docker.io/library/mysite:0-main"]}}}}', $project->createBuildFile(['0' => $cache]));
  }

  public function testComposeProject(): void {
    $project = ComposeProject::parse('{"name": "mysite", "services": {"cli": {"build": {"context": "."}, "image": "MY SITE"}}}');

    $this->assertSame(['cli'], $project->getServices());
    $this->assertSame('{"name":"mysite","services":{"cli":{"build":{"context":"."},"image":"MY SITE"}}}', $project->createBuildFile([]));

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('The service "cli" has a wrong image name: "MY SITE".');
    $project->getImage('cli');
  }

}
