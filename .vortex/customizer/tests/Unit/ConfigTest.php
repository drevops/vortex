<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Unit;

use DrevOps\VortexCustomizer\Utils\Config;
use DrevOps\VortexCustomizer\Utils\Env;
use DrevOps\VortexCustomizer\Utils\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for the Config class.
 */
#[CoversClass(Config::class)]
class ConfigTest extends UnitTestCase {

  protected function setUp(): void {
    parent::setUp();

    // Clear any existing environment variables that could interfere with tests.
    // Both prefixes are cleared because the superseded one still resolves
    // through the fallback in Env::get().
    static::envUnsetPrefix('VORTEX_CUSTOMIZER');
    static::envUnsetPrefix('VORTEX_INSTALLER');

    Env::resetLegacyUsed();
  }

  public function testConstructorDefaults(): void {
    $config = new Config();

    $this->assertEquals(File::cwd(), $config->getRoot());
    $this->assertEquals(File::cwd(), $config->getDst());
    $this->assertNotNull($config->get(Config::TMP));
  }

  public function testConstructorWithParameters(): void {
    $root = '/custom/root';
    $dst = '/custom/dst';
    $tmp = '/custom/tmp';

    $config = new Config($root, $dst, $tmp);

    $this->assertEquals($root, $config->getRoot());
    $this->assertEquals($dst, $config->getDst());
    $this->assertEquals($tmp, $config->get(Config::TMP));
  }

  public function testConstructorWithNullParameters(): void {
    $config = new Config();

    $this->assertEquals(File::cwd(), $config->getRoot());
    $this->assertEquals(File::cwd(), $config->getDst());
    $this->assertNotNull($config->get(Config::TMP));
  }

  #[DataProvider('dataProviderFromStringValid')]
  public function testFromStringValid(string $json, array $expected_values): void {
    $config = Config::fromString($json);

    if (empty($expected_values)) {
      // For empty JSON, just assert that config was created successfully.
      $this->assertInstanceOf(Config::class, $config);
    }
    else {
      foreach ($expected_values as $key => $value) {
        $this->assertEquals($value, $config->get($key));
      }
    }
  }

  public static function dataProviderFromStringValid(): \Iterator {
    yield 'empty_json' => [
      '{}',
      [],
    ];
    yield 'single_value' => [
      '{"name": "test"}',
      ['NAME' => 'test'],
    ];
    yield 'multiple_values' => [
      '{"name": "test", "version": "1.0.0", "debug": true}',
      ['NAME' => 'test', 'VERSION' => '1.0.0', 'DEBUG' => TRUE],
    ];
    yield 'mixed_types' => [
      '{"string": "value", "number": 42, "boolean": true, "null": null}',
      ['STRING' => 'value', 'NUMBER' => 42, 'BOOLEAN' => TRUE],
    ];
    yield 'nested_objects_and_arrays' => [
      '{"config": {"nested": "value"}, "list": [1, 2, 3]}',
      ['CONFIG' => ['nested' => 'value'], 'LIST' => [1, 2, 3]],
    ];
    yield 'lowercase_keys_get_uppercased' => [
      '{"lowercase_key": "value", "MixedCase": "value2"}',
      ['LOWERCASE_KEY' => 'value', 'MIXEDCASE' => 'value2'],
    ];
  }

  #[DataProvider('dataProviderFromStringInvalid')]
  public function testFromStringInvalid(string $json, string $expected_error): void {
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage($expected_error);

    Config::fromString($json);
  }

  public static function dataProviderFromStringInvalid(): \Iterator {
    yield 'invalid_json' => [
      '{invalid json}',
      'Invalid configuration JSON string provided.',
    ];
    yield 'non_object_json' => [
      '"just a string"',
      'Invalid configuration JSON string provided.',
    ];
    yield 'array_json' => [
      '[1, 2, 3]',
      'Invalid key "0" in JSON string provided.',
    ];
    yield 'numeric_json' => [
      '42',
      'Invalid configuration JSON string provided.',
    ];
    yield 'boolean_json' => [
      'true',
      'Invalid configuration JSON string provided.',
    ];
    yield 'null_json' => [
      'null',
      'Invalid configuration JSON string provided.',
    ];
    yield 'numeric_key' => [
      '{"123": "value"}',
      'Invalid key "123" in JSON string provided.',
    ];
  }

  #[DataProvider('dataProviderGetAndSet')]
  public function testGetAndSet(string $name, mixed $value, mixed $default, mixed $expected): void {
    $config = new Config();

    // Test default behavior.
    $this->assertEquals($default, $config->get($name, $default));

    // Test setting and getting.
    $result = $config->set($name, $value);
    // Test fluent interface.
    $this->assertSame($config, $result);
    $this->assertEquals($expected, $config->get($name));
  }

  public static function dataProviderGetAndSet(): \Iterator {
    yield 'string_value' => ['TEST_STRING', 'test_value', 'default', 'test_value'];
    yield 'integer_value' => ['TEST_INT', 42, 0, 42];
    yield 'boolean_true' => ['TEST_BOOL_TRUE', TRUE, FALSE, TRUE];
    yield 'boolean_false' => ['TEST_BOOL_FALSE', FALSE, TRUE, FALSE];
    yield 'null_value' => ['TEST_NULL', NULL, 'default', NULL];
    yield 'array_value' => ['TEST_ARRAY', ['a', 'b', 'c'], [], ['a', 'b', 'c']];
    yield 'object_value' => ['TEST_OBJECT', (object) ['key' => 'value'], NULL, (object) ['key' => 'value']];
  }

  public function testSetWithEnvironmentVariable(): void {
    $config = new Config();
    $env_key = 'TEST_ENV_VAR';
    $env_value = 'env_value';
    $set_value = 'set_value';

    // Set environment variable.
    static::envSet($env_key, $env_value);

    // Environment variable should take precedence.
    $config->set($env_key, $set_value);
    $this->assertEquals($env_value, $config->get($env_key));
  }

  public function testSetSkipEnvironment(): void {
    $config = new Config();
    $env_key = 'TEST_ENV_VAR_SKIP';
    $env_value = 'env_value';
    $set_value = 'set_value';

    // Set environment variable.
    static::envSet($env_key, $env_value);

    // Skip environment check.
    $config->set($env_key, $set_value, TRUE);
    $this->assertEquals($set_value, $config->get($env_key));
  }

  public function testGetRoot(): void {
    $root = '/test/root';
    $config = new Config($root);

    $this->assertEquals($root, $config->getRoot());
    $this->assertEquals($root, $config->get(Config::ROOT));
  }

  public function testGetDst(): void {
    $dst = '/test/dst';
    $config = new Config(NULL, $dst);

    $this->assertEquals($dst, $config->getDst());
    $this->assertEquals($dst, $config->get(Config::DST));
  }

  #[DataProvider('dataProviderIsQuiet')]
  public function testIsQuiet(mixed $value, bool $expected): void {
    $config = new Config();
    $config->set(Config::QUIET, $value);

    $this->assertEquals($expected, $config->isQuiet());
  }

  public static function dataProviderIsQuiet(): \Iterator {
    yield 'boolean_true' => [TRUE, TRUE];
    yield 'boolean_false' => [FALSE, FALSE];
    yield 'string_true' => ['true', TRUE];
    // Non-empty string is truthy.
    yield 'string_false' => ['false', TRUE];
    yield 'string_empty' => ['', FALSE];
    yield 'integer_zero' => [0, FALSE];
    yield 'integer_non_zero' => [1, TRUE];
    yield 'null' => [NULL, FALSE];
  }

  public function testSetQuiet(): void {
    $config = new Config();

    // Test default parameter (true).
    $config->setQuiet();
    $this->assertTrue($config->isQuiet());

    // Test explicit false.
    $config->setQuiet(FALSE);
    $this->assertFalse($config->isQuiet());

    // Test explicit true.
    $config->setQuiet(TRUE);
    $this->assertTrue($config->isQuiet());
  }

  #[DataProvider('dataProviderGetNoInteraction')]
  public function testGetNoInteraction(mixed $value, bool $expected): void {
    $config = new Config();
    $config->set(Config::NO_INTERACTION, $value);

    $this->assertEquals($expected, $config->getNoInteraction());
  }

  public static function dataProviderGetNoInteraction(): \Iterator {
    yield 'boolean_true' => [TRUE, TRUE];
    yield 'boolean_false' => [FALSE, FALSE];
    yield 'string_true' => ['true', TRUE];
    // Non-empty string is truthy.
    yield 'string_false' => ['false', TRUE];
    yield 'string_empty' => ['', FALSE];
    yield 'integer_zero' => [0, FALSE];
    yield 'integer_non_zero' => [1, TRUE];
    yield 'null' => [NULL, FALSE];
  }

  public function testSetNoInteraction(): void {
    $config = new Config();

    // Test default parameter (true).
    $config->setNoInteraction();
    $this->assertTrue($config->getNoInteraction());

    // Test explicit false.
    $config->setNoInteraction(FALSE);
    $this->assertFalse($config->getNoInteraction());

    // Test explicit true.
    $config->setNoInteraction(TRUE);
    $this->assertTrue($config->getNoInteraction());
  }

  #[DataProvider('dataProviderIsVortexProject')]
  public function testIsVortexProject(mixed $value, bool $expected): void {
    $config = new Config();
    $config->set(Config::IS_VORTEX_PROJECT, $value);

    $this->assertEquals($expected, $config->isVortexProject());
  }

  public static function dataProviderIsVortexProject(): \Iterator {
    yield 'boolean_true' => [TRUE, TRUE];
    yield 'boolean_false' => [FALSE, FALSE];
    yield 'string_true' => ['true', TRUE];
    // Non-empty string is truthy.
    yield 'string_false' => ['false', TRUE];
    yield 'string_empty' => ['', FALSE];
    yield 'integer_zero' => [0, FALSE];
    yield 'integer_non_zero' => [1, TRUE];
    yield 'null' => [NULL, FALSE];
  }

  public function testConstants(): void {
    // Test that all constants are defined and have expected values.
    $this->assertEquals('VORTEX_CUSTOMIZER_INSTALL_ROOT_DIR', Config::ROOT);
    $this->assertEquals('VORTEX_CUSTOMIZER_INSTALL_DST_DIR', Config::DST);
    $this->assertEquals('VORTEX_CUSTOMIZER_INSTALL_TMP_DIR', Config::TMP);
    $this->assertEquals('VORTEX_CUSTOMIZER_INSTALL_TEMPLATE_REPO', Config::REPO);
    $this->assertEquals('VORTEX_CUSTOMIZER_INSTALL_TEMPLATE_REF', Config::REF);
    $this->assertEquals('VORTEX_CUSTOMIZER_INSTALL_PROCEED', Config::PROCEED);
    $this->assertEquals('VORTEX_CUSTOMIZER_INSTALL_IS_DEMO', Config::IS_DEMO);
    $this->assertEquals('VORTEX_CUSTOMIZER_INSTALL_IS_DEMO_DB_FETCH_SKIP', Config::IS_DEMO_DB_FETCH_SKIP);
    $this->assertEquals('VORTEX_CUSTOMIZER_INSTALL_IS_VORTEX_PROJECT', Config::IS_VORTEX_PROJECT);
    $this->assertEquals('VORTEX_CUSTOMIZER_VERSION', Config::VERSION);
    $this->assertEquals('VORTEX_CUSTOMIZER_INSTALL_NO_INTERACTION', Config::NO_INTERACTION);
    $this->assertEquals('VORTEX_CUSTOMIZER_INSTALL_QUIET', Config::QUIET);
    $this->assertEquals('VORTEX_CUSTOMIZER_INSTALL_NO_CLEANUP', Config::NO_CLEANUP);
  }

  public function testSupersededEnvironmentVariableStillResolves(): void {
    static::envSet('VORTEX_INSTALLER_TMP_DIR', '/legacy/tmp');

    $config = new Config();

    $this->assertEquals('/legacy/tmp', $config->get(Config::TMP));
    $this->assertSame([Config::TMP => 'VORTEX_INSTALLER_TMP_DIR'], Env::legacyUsed());
  }

  public function testCurrentEnvironmentVariableWinsOverSuperseded(): void {
    static::envSet('VORTEX_CUSTOMIZER_INSTALL_TMP_DIR', '/current/tmp');
    static::envSet('VORTEX_INSTALLER_TMP_DIR', '/legacy/tmp');

    $config = new Config();

    $this->assertEquals('/current/tmp', $config->get(Config::TMP));
    $this->assertSame([], Env::legacyUsed());
  }

  public function testEnvironmentVariablePrecedenceInConstructor(): void {
    // Set environment variables.
    static::envSetMultiple([
      Config::ROOT => '/env/root',
      Config::DST => '/env/dst',
      Config::TMP => '/env/tmp',
    ]);

    $config = new Config('/param/root', '/param/dst', '/param/tmp');

    // Environment variables should take precedence for ROOT and TMP.
    $this->assertEquals('/env/root', $config->getRoot());
    // DST is set with skip_env=TRUE in constructor, so param value is used.
    $this->assertEquals('/param/dst', $config->getDst());
    $this->assertEquals('/env/tmp', $config->get(Config::TMP));
  }

  public function testFluentInterface(): void {
    $config = new Config();

    $result = $config
      ->set('KEY1', 'value1')
      ->set('KEY2', 'value2')
      ->set('KEY3', 'value3');

    $this->assertSame($config, $result);
    $this->assertEquals('value1', $config->get('KEY1'));
    $this->assertEquals('value2', $config->get('KEY2'));
    $this->assertEquals('value3', $config->get('KEY3'));
  }

  public function testDefaultValues(): void {
    $config = new Config();

    // Test default values for boolean methods.
    $this->assertFalse($config->isQuiet());
    $this->assertFalse($config->getNoInteraction());
    $this->assertFalse($config->isVortexProject());
  }

}
