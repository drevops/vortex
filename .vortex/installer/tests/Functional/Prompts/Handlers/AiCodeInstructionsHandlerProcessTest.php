<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Functional\Prompts\Handlers;

use DrevOps\VortexInstaller\Prompts\Handlers\AiCodeInstructions;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Yaml\Yaml;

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
          $test->assertAhoyAllowRulesAreExact();
          $test->assertFileExists(static::$sut . '/.claude/skills/review-code/SKILL.md');
          $test->assertFileExists(static::$sut . '/.claude/skills/review-code/checklist.md');
      }),
    ];
    yield 'ai_instructions_disabled' => [
      static::cw(fn(AbstractHandlerProcessTestCase $test): false => $test->prompts[AiCodeInstructions::id()] = FALSE),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileDoesNotExist(static::$sut . '/AGENTS.md');
          $test->assertFileDoesNotExist(static::$sut . '/CLAUDE.md');
          $test->assertDirectoryDoesNotExist(static::$sut . '/.claude');
      }),
    ];
  }

  /**
   * Assert that the Claude Code settings pre-approve only exact Ahoy commands.
   *
   * Most Ahoy commands pass their arguments to 'bash -c' in the CLI container,
   * so a prefix rule would approve arbitrary code in any argument.
   */
  public function assertAhoyAllowRulesAreExact(): void {
    $settings = json_decode((string) file_get_contents(static::$sut . '/.claude/settings.json'), TRUE, 512, JSON_THROW_ON_ERROR);
    $this->assertIsArray($settings);
    $this->assertIsArray($settings['permissions']['allow'] ?? NULL);
    $this->assertNotEmpty($settings['permissions']['allow']);

    $ahoy = Yaml::parseFile(static::$sut . '/.ahoy.yml');
    $this->assertIsArray($ahoy);
    $this->assertIsArray($ahoy['commands'] ?? NULL);

    foreach ($settings['permissions']['allow'] as $rule) {
      $this->assertIsString($rule);
      $this->assertMatchesRegularExpression('/^Bash\(ahoy [a-z0-9-]+\)$/', $rule, sprintf('Rule "%s" must approve 1 Ahoy command with no arguments.', $rule));

      $command = substr($rule, strlen('Bash(ahoy '), -1);
      $this->assertNotContains($command, ['cli', 'ssh', 'shell', 'drush', 'composer'], sprintf('Rule "%s" must not approve a command that runs arbitrary code.', $rule));
      $this->assertArrayHasKey($command, $ahoy['commands'], sprintf('Rule "%s" must approve a command defined in .ahoy.yml.', $rule));
    }
  }

}
