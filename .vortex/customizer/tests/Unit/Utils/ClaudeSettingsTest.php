<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Unit\Utils;

use DrevOps\VortexCustomizer\Tests\Unit\UnitTestCase;
use DrevOps\VortexCustomizer\Utils\ClaudeSettings;
use DrevOps\VortexCustomizer\Utils\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(ClaudeSettings::class)]
class ClaudeSettingsTest extends UnitTestCase {

  public function testRemoveAhoyRulesWithoutFile(): void {
    $file = self::$tmp . '/' . uniqid('claude_') . '/settings.json';

    ClaudeSettings::removeAhoyRules($file, ['test']);

    $this->assertFileDoesNotExist($file);
  }

  #[DataProvider('dataProviderRemoveAhoyRules')]
  public function testRemoveAhoyRules(string $content, array $commands, string $expected): void {
    $file = File::mkdir(self::$tmp . '/' . uniqid('claude_')) . '/settings.json';
    File::dump($file, $content);

    ClaudeSettings::removeAhoyRules($file, $commands);

    $actual = File::read($file);
    $this->assertSame($expected, $actual);
    $this->assertIsArray(json_decode($actual, TRUE, 512, JSON_THROW_ON_ERROR));
  }

  public static function dataProviderRemoveAhoyRules(): \Iterator {
    $settings = <<<'JSON'
{
  "permissions": {
    "allow": [
      "Bash(ahoy lint)",
      "Bash(ahoy test)",
      "Bash(ahoy test-unit)",
      "Bash(ahoy test-bdd)"
    ],
    "deny": []
  }
}

JSON;

    yield 'no commands' => [$settings, [], $settings];

    yield 'unknown command' => [$settings, ['cli'], $settings];

    yield 'exact command only, not a command it prefixes' => [
      $settings,
      ['test'],
      <<<'JSON'
{
  "permissions": {
    "allow": [
      "Bash(ahoy lint)",
      "Bash(ahoy test-unit)",
      "Bash(ahoy test-bdd)"
    ],
    "deny": []
  }
}

JSON,
    ];

    yield 'last rule' => [
      $settings,
      ['test-bdd'],
      <<<'JSON'
{
  "permissions": {
    "allow": [
      "Bash(ahoy lint)",
      "Bash(ahoy test)",
      "Bash(ahoy test-unit)"
    ],
    "deny": []
  }
}

JSON,
    ];

    yield 'several rules' => [
      $settings,
      ['test', 'test-unit', 'test-bdd'],
      <<<'JSON'
{
  "permissions": {
    "allow": [
      "Bash(ahoy lint)"
    ],
    "deny": []
  }
}

JSON,
    ];

    yield 'every rule' => [
      $settings,
      ['lint', 'test', 'test-unit', 'test-bdd'],
      <<<'JSON'
{
  "permissions": {
    "allow": [
    ],
    "deny": []
  }
}

JSON,
    ];
  }

}
