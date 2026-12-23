<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Unit\Utils;

use DrevOps\VortexInstaller\Tests\Unit\UnitTestCase;
use DrevOps\VortexInstaller\Utils\Env;
use DrevOps\VortexInstaller\Utils\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[CoversClass(Env::class)]
#[RunTestsInSeparateProcesses]
class EnvTest extends UnitTestCase {

  #[DataProvider('dataProviderGet')]
  public function testGet(string $name, string $value, ?string $default, ?string $expected): void {
    static::envSet($name, $expected);

    $this->assertSame($expected, Env::get($name, $default));
  }

  public static function dataProviderGet(): \Iterator {
    yield ['VAR', 'VAL1', 'DEF1', 'VAL1'];
    yield ['VAR', 'VAL1', NULL, 'VAL1'];
    yield ['VAR', 'VAL1', 'VAL2', 'VAL1'];
    yield ['VAR', '', 'DEF1', 'DEF1'];
    yield ['VAR', '', NULL, ''];
    yield ['VAR', '', 'VAL2', 'VAL2'];
  }

  #[DataProvider('dataProviderGetFromDotenv')]
  public function testGetFromDotenv(string $name, ?string $value, ?string $value_dotenv, ?string $expected): void {
    if ($expected !== NULL) {
      static::envSet($name, $expected);
    }
    else {
      static::envUnset($name);
    }

    $content = '';
    if ($value_dotenv) {
      $content = sprintf('%s=%s', $name, $value_dotenv);
    }

    $filename = $this->createFixtureEnvFile($content);

    $actual = Env::getFromDotenv($name, dirname($filename));
    $this->assertEquals($expected, $actual);
  }

  public static function dataProviderGetFromDotenv(): \Iterator {
    yield ['VAR', 'VAL1', NULL, 'VAL1'];
    yield ['VAR', 'VAL1', 'VALDOTENV1', 'VAL1'];
    yield ['VAR', NULL, 'VALDOTENV1', 'VALDOTENV1'];
    yield ['VAR', NULL, NULL, NULL];
  }

  #[DataProvider('dataProviderPutFromDotenv')]
  public function testPutFromDotenv(string $name, ?string $value, ?string $value_dotenv, bool $override_existing, ?string $expected): void {
    if ($value) {
      static::envSet($name, $value);
      $GLOBALS['_ENV'][$name] = $value;
      $GLOBALS['_SERVER'][$name] = $value;
    }

    $content = '';
    if ($value_dotenv) {
      $content = sprintf('%s=%s', $name, $value_dotenv);
    }
    $filename = $this->createFixtureEnvFile($content);

    Env::putFromDotenv($filename, $override_existing);

    $this->assertEquals($expected, getenv($name));
    $this->assertEquals($GLOBALS['_ENV'][$name], $expected);
    $this->assertEquals($GLOBALS['_SERVER'][$name], $expected);
  }

  public static function dataProviderPutFromDotenv(): \Iterator {
    yield ['VAR', 'VAL1', NULL, FALSE, 'VAL1'];
    yield ['VAR', 'VAL1', 'VALDOTENV1', FALSE, 'VAL1'];
    yield ['VAR', NULL, 'VALDOTENV1', FALSE, 'VALDOTENV1'];
    yield ['VAR', NULL, NULL, FALSE, NULL];
    yield ['VAR', 'VAL1', NULL, TRUE, 'VAL1'];
    yield ['VAR', 'VAL1', 'VALDOTENV1', TRUE, 'VALDOTENV1'];
    yield ['VAR', NULL, 'VALDOTENV1', TRUE, 'VALDOTENV1'];
    yield ['VAR', NULL, NULL, TRUE, NULL];
  }

  public function testWriteValueDotenv(): void {
    $fixture_dir = __DIR__ . '/../Fixtures/env';
    $actual_file = static::$sut . '/.env';
    File::copy($fixture_dir . '/_baseline/.env', $actual_file);

    // Apply updates to every variable to transform it to the after state.
    Env::writeValueDotenv('SIMPLE_VAR', 'new_simple_value', $actual_file);
    Env::writeValueDotenv('QUOTED_VAR', 'new value with spaces', $actual_file);
    Env::writeValueDotenv('EMPTY_VAR', '', $actual_file);
    Env::writeValueDotenv('QUOTED_CONTENT_VAR', 'new value with "quotes"', $actual_file);
    Env::writeValueDotenv('EQUALS_VAR', 'new key=value', $actual_file);
    Env::writeValueDotenv('SPECIAL_VAR', 'new !@#$%^&*()', $actual_file);
    Env::writeValueDotenv('MULTILINE_VAR', "new line1\nline2", $actual_file);
    Env::writeValueDotenv('URL_VAR', 'new https://example.com/path?param=value', $actual_file);
    Env::writeValueDotenv('SPACE_VAR', ' new leading and trailing ', $actual_file);
    Env::writeValueDotenv('NUMERIC_VAR', 'new_123', $actual_file);
    Env::writeValueDotenv('BOOL_VAR', 'false', $actual_file);
    Env::writeValueDotenv('PATH_VAR', '/path/to/new file', $actual_file);
    Env::writeValueDotenv('EMAIL_VAR', 'new user@domain.com', $actual_file);
    Env::writeValueDotenv('REMOVE_VAR', NULL, $actual_file);
    Env::writeValueDotenv('NEW_VAR', 'new_added_value', $actual_file);

    $this->assertDirectoriesIdentical(static::$sut, $fixture_dir . '/after');
  }

  #[DataProvider('dataProviderFormatValueForDotenv')]
  public function testFormatValueForDotenv(string $input, string $expected): void {
    $reflection = new \ReflectionClass(Env::class);
    $method = $reflection->getMethod('formatValueForDotenv');

    $result = $method->invoke(NULL, $input);
    $this->assertEquals($expected, $result);
  }

  public static function dataProviderFormatValueForDotenv(): \Iterator {
    // Values without special characters or whitespace - should not be quoted.
    yield ['simple_value', 'simple_value'];
    yield ['123', '123'];
    yield ['true', 'true'];
    yield ['path/to/file', 'path/to/file'];
    yield ['with-dashes', 'with-dashes'];
    yield ['with_underscores', 'with_underscores'];
    yield ['UPPERCASE', 'UPPERCASE'];
    yield ['mixedCase', 'mixedCase'];
    yield ['email@domain.com', 'email@domain.com'];
    yield ['https://example.com', 'https://example.com'];
    yield ['', ''];
    // Values with whitespace - should be quoted.
    yield ['value with spaces', '"value with spaces"'];
    yield [' leading space', '" leading space"'];
    yield ['trailing space ', '"trailing space "'];
    yield [' both spaces ', '" both spaces "'];
    yield ['multiple   spaces', '"multiple   spaces"'];
    yield ["tab\tcharacter", "\"tab\tcharacter\""];
    yield ["new\nline", "\"new\nline\""];
    yield ['path with spaces/to/file', '"path with spaces/to/file"'];
    yield ['sentence with multiple words', '"sentence with multiple words"'];
    // Values with shell special characters - should be quoted.
    yield ['value#comment', '"value#comment"'];
    yield ['value$variable', '"value$variable"'];
    yield ['value!history', '"value!history"'];
    yield ['command;another', '"command;another"'];
    yield ['background&process', '"background&process"'];
    yield ['pipe|value', '"pipe|value"'];
    yield ['redirect>output', '"redirect>output"'];
    yield ['input<file', '"input<file"'];
    yield ['glob*pattern', '"glob*pattern"'];
    yield ['wildcard?match', '"wildcard?match"'];
    yield ['group(content)', '"group(content)"'];
    yield ['expand{a,b}', '"expand{a,b}"'];
    yield ['array[index]', '"array[index]"'];
    yield ['command`substitution', '"command`substitution"'];
    yield ["single'quote", '"single\'quote"'];
    yield ['double"quote', '"double\\"quote"'];
    yield ['value with "quotes"', '"value with \\"quotes\\""'];
    yield ['email|name with spaces', '"email|name with spaces"'];
    yield ['command; with spaces', '"command; with spaces"'];
    yield ['path with spaces & special', '"path with spaces & special"'];
    // = is not a special character, so no quoting needed.
    yield ['key=value', 'key=value'];
    yield ['webmaster@your-site-domain.example|Webmaster', '"webmaster@your-site-domain.example|Webmaster"'];
  }

  #[DataProvider('dataProviderParseDotenv')]
  public function testParseDotenv(string $content, ?array $expected, ?string $exception_message): void {
    $filename = $this->createFixtureEnvFile($content);

    if ($exception_message) {
      $this->expectException(\RuntimeException::class);
      $this->expectExceptionMessageMatches('/' . preg_quote($exception_message, '/') . '/');
    }

    $result = Env::parseDotenv($filename);

    if (!$exception_message) {
      $this->assertEquals($expected, $result);
    }

    File::remove($filename);
  }

  public static function dataProviderParseDotenv(): \Iterator {
    yield ['VAR1=value1', ['VAR1' => 'value1'], NULL];
    yield ["VAR1=value1\nVAR2=value2", ['VAR1' => 'value1', 'VAR2' => 'value2'], NULL];
    yield ['VAR="quoted value"', ['VAR' => 'quoted value'], NULL];
    yield ['VAR=', ['VAR' => ''], NULL];
    yield ['', [], NULL];
    yield ["VAR1=value1\n# This is a comment\nVAR2=value2", ['VAR1' => 'value1', 'VAR2' => 'value2'], NULL];
    yield ['VAR="value with # in quotes"', ['VAR' => 'value with # in quotes'], NULL];
    yield ['VAR[invalid', NULL, 'Unable to parse file'];
    yield ['VAR=value1' . "\n" . 'INVALID[bracket', NULL, 'Unable to parse file'];
    yield ["VAR1=value1\nVAR2[invalid=value2", NULL, 'Unable to parse file'];
  }

  #[DataProvider('dataProviderGetRawFromDotenv')]
  public function testGetRawFromDotenv(?string $content, ?string $env_value, ?string $expected): void {
    static::envUnset('VAR');

    if ($env_value !== NULL) {
      static::envSet('VAR', $env_value);
    }

    $dir = static::$tmp . '/' . uniqid('raw');
    File::mkdir($dir);

    if ($content !== NULL) {
      File::dump($dir . '/.env', $content);
    }

    $this->assertSame($expected, Env::getRawFromDotenv('VAR', $dir));

    File::remove($dir);
  }

  public static function dataProviderGetRawFromDotenv(): \Iterator {
    yield 'plain' => ['VAR=main', NULL, 'main'];
    yield 'keyword off' => ['VAR=off', NULL, 'off'];
    yield 'keyword yes' => ['VAR=yes', NULL, 'yes'];
    yield 'keyword null' => ['VAR=null', NULL, 'null'];
    yield 'number zero' => ['VAR=0', NULL, '0'];
    yield 'double quotes' => ['VAR="release/live"', NULL, 'release/live'];
    yield 'single quotes' => ["VAR='release/live'", NULL, 'release/live'];
    yield 'single quotes inside double quotes' => ["VAR=\"'release/live'\"", NULL, "'release/live'"];
    yield 'inline comment' => ['VAR=main # comment', NULL, 'main'];
    yield 'quoted with inline comment' => ['VAR="main" # comment', NULL, 'main'];
    yield 'empty' => ['VAR=', NULL, ''];
    yield 'last assignment wins' => ["VAR=first\nVAR=second", NULL, 'second'];
    yield 'spaces around equals' => ['VAR = release', NULL, 'release'];
    yield 'tab before equals' => ["VAR\t=release", NULL, 'release'];
    yield 'other multiline value' => ["OTHER=\"first\nsecond\"\nVAR=main", NULL, 'main'];
    yield 'similar name' => ["VAR_OTHER=x\nVAR=main", NULL, 'main'];
    yield 'missing variable' => ['OTHER=main', NULL, NULL];
    yield 'missing file' => [NULL, NULL, NULL];
    yield 'environment wins' => ['VAR=main', 'production', 'production'];
  }

  public function testParseDotenvFileNotReadable(): void {
    $result = Env::parseDotenv('/nonexistent/file.env');
    $this->assertEquals([], $result);
  }

  public function testParseDotenvFileReadFailure(): void {
    if (PHP_OS_FAMILY === 'Windows') {
      $this->markTestSkipped('Windows does not restrict reads by file mode.');
    }

    $filename = $this->createFixtureEnvFile('VAR=value');
    File::chmod($filename, 0000);

    $result = Env::parseDotenv($filename);
    $this->assertEquals([], $result);

    File::chmod($filename, 0644);
    File::remove($filename);
  }

  #[DataProvider('dataProviderToValue')]
  public function testToValue(string $input, mixed $expected): void {
    $result = Env::toValue($input);
    $this->assertSame($expected, $result);
  }

  public static function dataProviderToValue(): \Iterator {
    yield ['true', TRUE];
    yield ['false', FALSE];
    yield ['null', NULL];
    yield ['123', 123];
    yield ['0', 0];
    yield ['-456', -456];
    yield ['regular_string', 'regular_string'];
    yield ['non-numeric', 'non-numeric'];
    yield ['item1,item2,item3', ['item1', 'item2', 'item3']];
    yield ['single,item', ['single', 'item']];
  }

  public function testPut(): void {
    $name = 'TEST_PUT_VAR';
    $value = 'test_value';

    Env::put($name, $value);

    $this->assertEquals($value, getenv($name));
    static::envUnset($name);
  }

  public function testGetFromDotenvFileNotReadable(): void {
    $result = Env::getFromDotenv('SOME_VAR', '/nonexistent/directory');
    $this->assertNull($result);
  }

  public function testGetFromDotenvReturnsParsedValue(): void {
    $content = "TEST_VAR=dotenv_value";
    $filename = $this->createFixtureEnvFile($content);
    $dir = dirname($filename);

    $dotenv_file = $dir . '/.env';
    File::rename($filename, $dotenv_file);

    static::envUnset('TEST_VAR');

    $result = Env::getFromDotenv('TEST_VAR', $dir);
    $this->assertEquals('dotenv_value', $result);

    File::remove($dotenv_file);
  }

  public function testWriteValueDotenvFileNotReadable(): void {
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('File "/nonexistent/file.env" is not readable.');

    Env::writeValueDotenv('TEST_VAR', 'value', '/nonexistent/file.env');
  }

  public function testWriteValueDotenvFileReadFailure(): void {
    if (PHP_OS_FAMILY === 'Windows') {
      $this->markTestSkipped('Windows does not restrict reads by file mode.');
    }

    $filename = $this->createFixtureEnvFile('VAR=value');
    File::chmod($filename, 0000);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage(sprintf('File "%s" is not readable.', $filename));

    try {
      Env::writeValueDotenv('TEST_VAR', 'value', $filename);
    }
    finally {
      File::chmod($filename, 0644);
      File::remove($filename);
    }
  }

  public function testWriteValueDotenvAddNewVariableToFileWithoutNewline(): void {
    $filename = $this->createFixtureEnvFile('EXISTING_VAR=value');

    Env::writeValueDotenv('NEW_VAR', 'new_value', $filename);

    $content = File::read($filename);
    $expected = "EXISTING_VAR=value\nNEW_VAR=new_value\n";
    $this->assertEquals($expected, $content);

    File::remove($filename);
  }

  public function testWriteValueDotenvReplaceVariableToFileWithoutNewline(): void {
    $filename = $this->createFixtureEnvFile('EXISTING_VAR=old_value');

    Env::writeValueDotenv('NEW_VAR', 'new value with spaces', $filename);

    $content = File::read($filename);
    $expected = "EXISTING_VAR=old_value\nNEW_VAR=\"new value with spaces\"\n";
    $this->assertEquals($expected, $content);

    File::remove($filename);
  }

  public function testWriteValueDotenvAddEmptyVariable(): void {
    $filename = $this->createFixtureEnvFile("EXISTING_VAR=value\n");

    Env::writeValueDotenv('NEW_VAR', NULL, $filename);

    $content = File::read($filename);
    $expected = "EXISTING_VAR=value\nNEW_VAR=\n";
    $this->assertEquals($expected, $content);

    File::remove($filename);
  }

  public function testWriteValueDotenvAddEmptyVariableToFileWithoutNewline(): void {
    $filename = $this->createFixtureEnvFile('EXISTING_VAR=value');

    Env::writeValueDotenv('NEW_VAR', NULL, $filename);

    $content = File::read($filename);
    $expected = "EXISTING_VAR=value\nNEW_VAR=\n";
    $this->assertEquals($expected, $content);

    File::remove($filename);
  }

  #[DataProvider('dataProviderWriteValueDotenvWithEnabled')]
  public function testWriteValueDotenvWithEnabled(string $initial_content, string $name, ?string $value, bool $enabled, string $expected_content): void {
    $filename = $this->createFixtureEnvFile($initial_content);

    Env::writeValueDotenv($name, $value, $filename, $enabled);

    $content = File::read($filename);
    $this->assertEquals($expected_content, $content);

    File::remove($filename);
  }

  public static function dataProviderWriteValueDotenvWithEnabled(): \Iterator {
    yield 'disable active variable' => [
      "VAR=active_value\n",
      'VAR',
      'active_value',
      FALSE,
      "# VAR=active_value\n",
    ];
    yield 'enable commented variable' => [
      "# VAR=commented_value\n",
      'VAR',
      'new_value',
      TRUE,
      "VAR=new_value\n",
    ];
    yield 'disable and update active variable' => [
      "VAR=old_value\n",
      'VAR',
      'new_value',
      FALSE,
      "# VAR=new_value\n",
    ];
    yield 'enable and update commented variable' => [
      "# VAR=old_value\n",
      'VAR',
      'new_value',
      TRUE,
      "VAR=new_value\n",
    ];
    yield 'add new disabled variable' => [
      "EXISTING=value\n",
      'NEW_VAR',
      'new_value',
      FALSE,
      "EXISTING=value\n# NEW_VAR=new_value\n",
    ];
    yield 'add new active variable' => [
      "EXISTING=value\n",
      'NEW_VAR',
      'new_value',
      TRUE,
      "EXISTING=value\nNEW_VAR=new_value\n",
    ];
    yield 'update variable commented with spaces' => [
      "#  VAR=old_value\n",
      'VAR',
      'new_value',
      TRUE,
      "VAR=new_value\n",
    ];
    yield 'disabled empty variable' => [
      "EXISTING=value\n",
      'NEW_VAR',
      NULL,
      FALSE,
      "EXISTING=value\n# NEW_VAR=\n",
    ];
    yield 'active empty variable' => [
      "EXISTING=value\n",
      'NEW_VAR',
      NULL,
      TRUE,
      "EXISTING=value\nNEW_VAR=\n",
    ];
    yield 'disable variable with special chars' => [
      "VAR=value\n",
      'VAR',
      'value with spaces',
      FALSE,
      "# VAR=\"value with spaces\"\n",
    ];
    yield 'enable variable with special chars' => [
      "# VAR=old\n",
      'VAR',
      'value with spaces',
      TRUE,
      "VAR=\"value with spaces\"\n",
    ];
    yield 'disable one among multiple variables' => [
      "VAR1=value1\nVAR2=value2\nVAR3=value3\n",
      'VAR2',
      'new_value2',
      FALSE,
      "VAR1=value1\n# VAR2=new_value2\nVAR3=value3\n",
    ];
    yield 'enable one among multiple variables' => [
      "VAR1=value1\n# VAR2=value2\nVAR3=value3\n",
      'VAR2',
      'new_value2',
      TRUE,
      "VAR1=value1\nVAR2=new_value2\nVAR3=value3\n",
    ];
  }

  public function testParseDotenvFileGetContentsFailure(): void {
    // A directory in place of the file is not readable as one.
    $dirname = static::$tmp . '/' . uniqid('.env');
    File::mkdir($dirname);

    $result = Env::parseDotenv($dirname);
    $this->assertEquals([], $result);

    File::remove($dirname);
  }

  protected function createFixtureEnvFile(string $content): string {
    $filename = static::$tmp . '/' . uniqid('.env');

    File::dump($filename, $content);

    return $filename;
  }

}
