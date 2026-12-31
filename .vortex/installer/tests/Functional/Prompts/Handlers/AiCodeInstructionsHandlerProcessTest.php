<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Functional\Prompts\Handlers;

use DrevOps\VortexInstaller\Prompts\Handlers\AiCodeInstructions;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(AiCodeInstructions::class)]
class AiCodeInstructionsHandlerProcessTest extends AbstractHandlerProcessTestCase {

  public static function dataProviderHandlerProcess(): \Iterator {
    yield 'ai_instructions_enabled' => [
      static::cw(fn(AbstractHandlerProcessTestCase $test): true => $test->prompts[AiCodeInstructions::id()] = TRUE),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileExists(static::$sut . '/AGENTS.md');
          $test->assertFileExists(static::$sut . '/CLAUDE.md');
          $test->assertFileExists(static::$sut . '/.claude/settings.json');
          $test->assertFileNotContainsString(static::$sut . '/.claude/settings.json', 'extraKnownMarketplaces');
          $test->assertFileNotContainsString(static::$sut . '/.claude/settings.json', 'enabledPlugins');
          $test->assertFileExists(static::$sut . '/.claude/skills/review-code/SKILL.md');
          $test->assertFileExists(static::$sut . '/.claude/skills/review-code/checklist.md');

          $skill = '.vortex/skills/update-consumer-vortex/SKILL.md';
          $test->assertFileExists(static::$root . '/' . $skill);
          $test->assertFileContainsString(static::$sut . '/AGENTS.md', 'https://raw.githubusercontent.com/drevops/vortex/refs/tags/TAG/' . $skill);
          $test->assertFileContainsString(static::$sut . '/.gitignore', '.claude/skills/update-consumer-vortex/');
      }),
    ];
    yield 'ai_instructions_disabled' => [
      static::cw(fn(AbstractHandlerProcessTestCase $test): false => $test->prompts[AiCodeInstructions::id()] = FALSE),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileDoesNotExist(static::$sut . '/AGENTS.md');
          $test->assertFileDoesNotExist(static::$sut . '/CLAUDE.md');
          $test->assertDirectoryDoesNotExist(static::$sut . '/.claude');
          $test->assertFileNotContainsString(static::$sut . '/.gitignore', '.claude');
      }),
    ];
  }

}
