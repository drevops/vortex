<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/src/vortex-stack-images-override';

/**
 * Tests the Docker Compose layer reuse override script.
 */
class StackImagesOverrideTest extends TestCase {

  protected const PREFIX = 'ghcr.io/org/demo';

  protected string $dir;

  protected function setUp(): void {
    $this->dir = dirname(__DIR__, 3) . '/.artifacts/tmp/cache-override-' . bin2hex(random_bytes(4));
    mkdir($this->dir, 0777, TRUE);
  }

  protected function tearDown(): void {
    foreach (glob($this->dir . '/*') ?: [] as $file) {
      unlink($file);
    }
    rmdir($this->dir);
  }

  #[DataProvider('dataProviderTag')]
  public function testTag(string $branch, string $expected): void {
    $this->assertSame($expected, tag($branch));
  }

  public static function dataProviderTag(): array {
    return [
      'plain' => ['develop', 'develop'],
      'slash' => ['feature/foo', 'feature-foo'],
      'nested slashes' => ['feature/3452/split-build', 'feature-3452-split-build'],
      'dots and underscores kept' => ['release/1.2.3_rc', 'release-1.2.3_rc'],
      'uppercase kept' => ['Feature/ABC', 'Feature-ABC'],
      'runs of invalid characters collapse' => ['feat@@x##y', 'feat-x-y'],
      'leading and trailing dashes trimmed' => ['/feature/', 'feature'],
      'leading dot trimmed' => ['.hidden', 'hidden'],
      'nothing usable' => ['@#!', ''],
      'exactly at the limit' => [str_repeat('a', 122), str_repeat('a', 122)],
      'truncated to 122 characters' => [str_repeat('a', 200), str_repeat('a', 122)],
    ];
  }

  public function testImageName(): void {
    $this->assertSame('ghcr.io/org/demo-php', image_name(self::PREFIX, 'php'));
  }

  #[DataProvider('dataProviderBuiltServices')]
  public function testBuiltServices(array $config, array $expected): void {
    $this->assertSame($expected, built_services($config));
  }

  public static function dataProviderBuiltServices(): array {
    return [
      'only services with a build section, in order' => [
        ['services' => ['cli' => ['build' => ['context' => '.']], 'redis' => ['image' => 'valkey'], 'database' => ['build' => ['context' => '.']]]],
        ['cli' => ['cli'], 'database' => ['database']],
      ],
      'build given as a string' => [
        ['services' => ['solr' => ['build' => '.']]],
        ['solr' => ['solr']],
      ],
      'service context adds that service image' => [
        ['services' => ['cli' => ['build' => []], 'php' => ['build' => ['additional_contexts' => ['cli' => 'service:cli']]]]],
        ['cli' => ['cli'], 'php' => ['php', 'cli']],
      ],
      'non-service contexts ignored' => [
        ['services' => ['nginx' => ['build' => ['additional_contexts' => ['assets' => './assets', 'base' => 'docker-image://alpine']]]]],
        ['nginx' => ['nginx']],
      ],
      'duplicate and self contexts collapse' => [
        ['services' => ['php' => ['build' => ['additional_contexts' => ['a' => 'service:cli', 'b' => 'service:cli', 'c' => 'service:php']]]]],
        ['php' => ['php', 'cli']],
      ],
    ];
  }

  #[DataProvider('dataProviderBuiltServicesInvalid')]
  public function testBuiltServicesInvalid(array $config, string $message): void {
    $this->expectException(RuntimeException::class);
    $this->expectExceptionMessage($message);
    built_services($config);
  }

  public static function dataProviderBuiltServicesInvalid(): array {
    return [
      'no services' => [[], 'No service in the Docker Compose configuration has a "build" section.'],
      'no built services' => [['services' => ['redis' => ['image' => 'valkey']]], 'No service in the Docker Compose configuration has a "build" section.'],
      'space in the service name' => [['services' => ['bad name' => ['build' => '.']]], 'Service name "bad name" cannot be used in an image name.'],
      'uppercase service name' => [['services' => ['Cli' => ['build' => '.']]], 'Service name "Cli" cannot be used in an image name.'],
    ];
  }

  public function testRender(): void {
    $expected = <<<'YAML'
      services:
        cli:
          build:
            cache_from:
              - "type=registry,ref=ghcr.io/org/demo-cli:cache-develop"
            cache_to:
              - "type=registry,ref=ghcr.io/org/demo-cli:cache-feature-foo,mode=max,image-manifest=true,oci-mediatypes=true,compression=zstd,force-compression=true,ignore-error=true"
        php:
          build:
            cache_from:
              - "type=registry,ref=ghcr.io/org/demo-php:cache-develop"
            cache_to:
              - "type=registry,ref=ghcr.io/org/demo-php:cache-feature-foo,mode=max,image-manifest=true,oci-mediatypes=true,compression=zstd,force-compression=true,ignore-error=true"

      YAML;

    $this->assertSame($expected, render(['cli' => ['cli'], 'php' => ['php', 'cli']], self::PREFIX, 'develop', 'feature-foo'));
  }

  public function testRenderWithoutCacheWrite(): void {
    $expected = <<<'YAML'
      services:
        cli:
          build:
            cache_from:
              - "type=registry,ref=ghcr.io/org/demo-cli:cache-develop"

      YAML;

    $this->assertSame($expected, render(['cli' => ['cli']], self::PREFIX, 'develop', NULL));
  }

  #[DataProvider('dataProviderMain')]
  public function testMain(bool $branch_image_exists, string $expected_source, string $cache_write, ?string $expected_write): void {
    $config = $this->dir . '/config.json';
    file_put_contents($config, (string) json_encode(['services' => ['cli' => ['build' => []], 'php' => ['build' => ['additional_contexts' => ['cli' => 'service:cli']]], 'redis' => ['image' => 'valkey']]]));
    $output = $this->dir . '/override.yml';
    $github_output = $this->dir . '/github-output';
    file_put_contents($github_output, "existing=1\n");

    $commands = [];
    $run = function (string $command) use (&$commands, $branch_image_exists): array {
      $commands[] = $command;

      return [$branch_image_exists ? 0 : 1, ''];
    };

    ob_start();
    $code = main(['script', '--prefix=' . self::PREFIX, '--branch=feature/foo', '--fallback=develop', '--output=' . $output, '--cache-write=' . $cache_write, '--config=' . $config, '--github-output=' . $github_output], $run);
    $stdout = (string) ob_get_clean();

    $this->assertSame(0, $code);
    $this->assertSame(["docker buildx imagetools inspect 'ghcr.io/org/demo-cli:cache-feature-foo'"], $commands);
    $this->assertSame(sprintf("==> Reusing the layers of the %s images.\n==> Wrote %s.\n", $expected_source, $output), $stdout);
    $this->assertSame(render(['cli' => ['cli'], 'php' => ['php', 'cli']], self::PREFIX, $expected_source, $expected_write), file_get_contents($output));
    $this->assertSame(sprintf("existing=1\nbranch_tag=feature-foo\nfallback_tag=develop\nsource_tag=%s\n", $expected_source), file_get_contents($github_output));
  }

  public static function dataProviderMain(): array {
    return [
      'branch has a cache, read only' => [TRUE, 'feature-foo', '0', NULL],
      'branch has no cache, read only' => [FALSE, 'develop', '0', NULL],
      'branch has a cache, writes it' => [TRUE, 'feature-foo', '1', 'feature-foo'],
      'branch has no cache, writes its own' => [FALSE, 'develop', '1', 'feature-foo'],
    ];
  }

  public function testMainReadsDockerCompose(): void {
    $output = $this->dir . '/override.yml';
    $commands = [];
    $run = function (string $command) use (&$commands): array {
      $commands[] = $command;

      return str_starts_with($command, 'docker compose') ? [0, (string) json_encode(['services' => ['cli' => ['build' => []]]])] : [1, ''];
    };

    ob_start();
    $code = main(['script', '--prefix=' . self::PREFIX, '--branch=develop', '--fallback=develop', '--output=' . $output], $run);
    ob_end_clean();

    $this->assertSame(0, $code);
    $this->assertSame('docker compose config --format json', $commands[0]);
    $this->assertStringContainsString('ref=ghcr.io/org/demo-cli:cache-develop"', (string) file_get_contents($output));
  }

  #[DataProvider('dataProviderMainInvalid')]
  public function testMainInvalid(array $args, ?string $config_json, int $compose_code, string $message): void {
    $output = $this->dir . '/override.yml';
    $files = [];
    if ($config_json !== NULL) {
      $files[] = '--config=' . $this->dir . '/config.json';
      file_put_contents($this->dir . '/config.json', $config_json);
    }
    $run = static fn(string $command): array => [$compose_code, ''];
    $stderr = fopen('php://memory', 'w+');
    $this->assertIsResource($stderr);

    $code = main(array_merge(['script'], str_replace('OUTPUT', $output, $args), $files), $run, $stderr);
    rewind($stderr);
    $error = (string) stream_get_contents($stderr);

    $this->assertSame(1, $code);
    $this->assertStringStartsWith('ERROR: ', $error);
    $this->assertStringContainsString($message, $error);
    $this->assertFileDoesNotExist($output);
    $this->expectOutputString('');
  }

  public static function dataProviderMainInvalid(): array {
    $valid = ['--prefix=' . self::PREFIX, '--branch=feature/foo', '--fallback=develop', '--output=OUTPUT'];
    $config = '{"services":{"cli":{"build":{}}}}';

    return [
      'unknown argument' => [[...$valid, '--nope'], $config, 0, 'Unknown argument "--nope".'],
      'missing prefix' => [array_slice($valid, 1), $config, 0, 'Missing required option --prefix.'],
      'invalid prefix' => [['--prefix=ghcr.io/Org/demo', ...array_slice($valid, 1)], $config, 0, 'Invalid image name prefix'],
      'invalid JSON' => [$valid, 'not json', 0, 'not valid JSON'],
      'no built services' => [$valid, '{"services":{"redis":{"image":"valkey"}}}', 0, 'has a "build" section'],
      'docker compose fails' => [$valid, NULL, 1, '"docker compose config" failed.'],
    ];
  }

  #[DataProvider('dataProviderMainUnwritable')]
  public function testMainUnwritable(string $option, string $message): void {
    file_put_contents($this->dir . '/config.json', '{"services":{"cli":{"build":{}}}}');
    $args = ['--output' => $this->dir . '/override.yml', '--github-output' => $this->dir . '/github-output'];
    $args[$option] = $this->dir . '/missing/file';
    $stderr = fopen('php://memory', 'w+');
    $this->assertIsResource($stderr);

    ob_start();
    $code = @main(['script', '--prefix=' . self::PREFIX, '--branch=develop', '--fallback=develop', '--config=' . $this->dir . '/config.json', '--output=' . $args['--output'], '--github-output=' . $args['--github-output']], static fn(string $command): array => [1, ''], $stderr);
    ob_end_clean();
    rewind($stderr);

    $this->assertSame(1, $code);
    $this->assertStringContainsString($message, (string) stream_get_contents($stderr));
  }

  public static function dataProviderMainUnwritable(): array {
    return [
      'override' => ['--output', 'Unable to write'],
      'step output' => ['--github-output', 'Unable to write'],
    ];
  }

  #[DataProvider('dataProviderParseOptionsInvalid')]
  public function testParseOptionsInvalid(array $args, string $message): void {
    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage($message);
    parse_options($args);
  }

  public static function dataProviderParseOptionsInvalid(): array {
    $valid = ['--prefix=' . self::PREFIX, '--branch=feature/foo', '--fallback=develop', '--output=out.yml'];

    return [
      'unknown argument' => [[...$valid, '--nope'], 'Unknown argument "--nope".'],
      'flag without value' => [[...$valid, '--config'], 'Unknown argument "--config".'],
      'cache write not 0 or 1' => [[...$valid, '--cache-write=yes'], 'Option --cache-write must be 0 or 1, not "yes".'],
      'missing prefix' => [array_slice($valid, 1), 'Missing required option --prefix.'],
      'missing branch' => [[$valid[0], $valid[2], $valid[3]], 'Missing required option --branch.'],
      'missing fallback' => [[$valid[0], $valid[1], $valid[3]], 'Missing required option --fallback.'],
      'missing output' => [array_slice($valid, 0, 3), 'Missing required option --output.'],
      'uppercase prefix' => [['--prefix=ghcr.io/Org/demo', ...array_slice($valid, 1)], 'Invalid image name prefix'],
      'prefix with a tag' => [['--prefix=ghcr.io/org/demo:tag', ...array_slice($valid, 1)], 'Invalid image name prefix'],
      'prefix without an organisation' => [['--prefix=demo', ...array_slice($valid, 1)], 'Invalid image name prefix'],
      'branch with no usable characters' => [[$valid[0], '--branch=@@', $valid[2], $valid[3]], 'Option --branch has no characters'],
      'fallback with no usable characters' => [[$valid[0], $valid[1], '--fallback=//', $valid[3]], 'Option --fallback has no characters'],
    ];
  }

  #[DataProvider('dataProviderLoadConfigInvalid')]
  public function testLoadConfigInvalid(?string $config_json, int $compose_code, string $message): void {
    $file = NULL;
    if ($config_json !== NULL) {
      $file = $this->dir . '/config.json';
      file_put_contents($file, $config_json);
    }

    $this->expectException(RuntimeException::class);
    $this->expectExceptionMessage($message);
    load_config($file, static fn(string $command): array => [$compose_code, '']);
  }

  public static function dataProviderLoadConfigInvalid(): array {
    return [
      'invalid JSON file' => ['not json', 0, 'The Docker Compose configuration is not valid JSON.'],
      'docker compose fails' => [NULL, 1, '"docker compose config" failed.'],
      'docker compose prints nothing' => [NULL, 0, 'The Docker Compose configuration is not valid JSON.'],
    ];
  }

  public function testLoadConfigMissingFile(): void {
    $this->expectException(RuntimeException::class);
    $this->expectExceptionMessage('Unable to read');
    load_config($this->dir . '/missing.json', static fn(string $command): array => [0, '']);
  }

  #[DataProvider('dataProviderRunCommand')]
  public function testRunCommand(string $command, array $expected): void {
    $this->assertSame($expected, run_command($command));
  }

  public static function dataProviderRunCommand(): array {
    return [
      'success with output' => ['printf "a\nb"', [0, "a\nb"]],
      'failure exit code' => ['exit 3', [3, '']],
      'standard error discarded' => ['echo oops >&2', [0, '']],
    ];
  }

  #[DataProvider('dataProviderCli')]
  public function testCli(string $config_json, int $expected_code, string $expected_stdout, ?string $expected_override_part): void {
    $script = dirname(__DIR__) . '/src/vortex-stack-images-override';
    $config = $this->dir . '/config.json';
    $output = $this->dir . '/override.yml';
    file_put_contents($config, $config_json);

    $args = ['--prefix=' . self::PREFIX, '--branch=feature/foo', '--fallback=develop', '--output=' . $output, '--config=' . $config];
    $stdout = [];
    $code = 0;
    exec(sprintf('%s %s %s 2>&1', escapeshellarg(PHP_BINARY), escapeshellarg($script), implode(' ', array_map(escapeshellarg(...), $args))), $stdout, $code);

    $this->assertSame($expected_code, $code);
    $this->assertStringContainsString($expected_stdout, implode("\n", $stdout));
    if ($expected_override_part === NULL) {
      $this->assertFileDoesNotExist($output);
    }
    else {
      $this->assertStringContainsString($expected_override_part, (string) file_get_contents($output));
    }
  }

  public static function dataProviderCli(): array {
    return [
      // The real registry lookup fails for this prefix, so the fallback branch
      // is reused.
      'writes the override' => ['{"services":{"cli":{"build":{}}}}', 0, '==> Reusing the layers of the develop images.', 'ref=ghcr.io/org/demo-cli:cache-develop"'],
      'fails on invalid input' => ['not json', 1, 'ERROR: The Docker Compose configuration is not valid JSON.', NULL],
    ];
  }

}
