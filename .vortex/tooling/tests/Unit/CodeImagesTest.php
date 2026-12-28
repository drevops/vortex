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
    $image = (string) CodeImages::create('ghcr.io/myorg/mysite')->getBranchImage($service, $tag);

    $this->assertSame('ghcr.io/myorg/mysite:' . $expected, $image);
    $this->assertInstanceOf(ImageReference::class, ImageReference::parse($image));
    // No branch name can make an image look old.
    $this->assertFalse(CodeImages::isRemovable([$expected], self::NOW));
  }

  public static function dataProviderBranchImage(): array {
    return [
      'branch' => ['cli', '2.x', 'cli-2.x'],
      'branch with a slash' => ['cli', 'feature/new-thing', 'cli-feature-new-thing'],
      'other characters' => ['cli', "fix/it's  #1", 'cli-fix-it-s-1'],
      'letters of another alphabet' => ['cli', 'é', 'cli--'],
      'name of a run tag' => ['cli', 'run.20201225-020000.aaaaaaaaaaaa.cli', 'cli-run.20201225-020000.aaaaaaaaaaaa.cli'],
      'long branch' => ['cli', str_repeat('a', 200), 'cli-' . str_repeat('a', 124)],
    ];
  }

  public function testRunImage(): void {
    $images = CodeImages::create('mysite');
    $image = $images->getRunImage('cli', 'sha256:' . str_repeat('ab', 32), self::NOW);

    $this->assertSame('docker.io/library/mysite:run.20261227-120000.abababababab.cli', (string) $image);
    $this->assertSame(128, strlen((string) $images->getRunImage(str_repeat('a', 200), 'sha256:' . str_repeat('ab', 32), self::NOW)->tag));
  }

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

  public function testComposeProject(): void {
    $project = ComposeProject::parse('{"name": "mysite", "services": {"cli": {"build": {"context": "."}, "image": "MY SITE"}}}');

    $this->assertSame(['cli'], $project->getServices());
    $this->assertSame('{"name":"mysite","services":{"cli":{"build":{"context":"."},"image":"MY SITE"}}}', $project->createBuildFile([]));

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('The service "cli" has a wrong image name: "MY SITE".');
    $project->getImage('cli');
  }

}
