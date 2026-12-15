<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../docker-compose-cache-override.php';

/**
 * Tests the Docker Compose layer cache override script.
 */
class DockerComposeCacheOverrideTest extends TestCase {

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

  #[DataProvider('dataProviderSlug')]
  public function testSlug(string $branch, string $expected): void {
    $this->assertSame($expected, slug($branch));
  }

  public static function dataProviderSlug(): array {
    return [
      'plain' => ['main', 'main'],
      'slash' => ['feature/foo', 'feature-foo'],
      'nested slashes' => ['feature/3452/split-build', 'feature-3452-split-build'],
      'dots and underscores kept' => ['release/1.2.3_rc', 'release-1.2.3_rc'],
      'uppercase kept' => ['Feature/ABC', 'Feature-ABC'],
      'runs of invalid characters collapse' => ['feat@@x##y', 'feat-x-y'],
      'leading and trailing dashes trimmed' => ['/feature/', 'feature'],
      'nothing usable' => ['@#!', ''],
    ];
  }

  #[DataProvider('dataProviderTag')]
  public function testTag(string $service, string $branch, string $expected): void {
    $this->assertSame($expected, tag($service, $branch));
  }

  public static function dataProviderTag(): array {
    return [
      'short' => ['cli', 'develop', 'cache-cli-develop'],
      'exactly at the limit' => ['cli', str_repeat('a', 118), 'cache-cli-' . str_repeat('a', 118)],
      'truncated to 128 characters' => ['cli', str_repeat('a', 200), 'cache-cli-' . str_repeat('a', 118)],
    ];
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
      'service context adds that service cache' => [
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
      'service name unusable in a tag' => [['services' => ['bad name' => ['build' => '.']]], 'Service name "bad name" cannot be used in an image tag.'],
    ];
  }

  #[DataProvider('dataProviderRender')]
  public function testRender(array $services, ?string $target, string $expected): void {
    $this->assertSame($expected, render($services, 'ghcr.io/org/repo-ci', 'develop', $target));
  }

  public static function dataProviderRender(): array {
    return [
      'read only' => [
        ['cli' => ['cli'], 'php' => ['php', 'cli']],
        NULL,
        <<<'YAML'
          services:
            cli:
              build:
                cache_from:
                  - "type=registry,ref=ghcr.io/org/repo-ci:cache-cli-develop"
            php:
              build:
                cache_from:
                  - "type=registry,ref=ghcr.io/org/repo-ci:cache-php-develop"
                  - "type=registry,ref=ghcr.io/org/repo-ci:cache-cli-develop"

          YAML,
      ],
      'read and write' => [
        ['cli' => ['cli']],
        'feature-foo',
        <<<'YAML'
          services:
            cli:
              build:
                cache_from:
                  - "type=registry,ref=ghcr.io/org/repo-ci:cache-cli-develop"
                cache_to:
                  - "type=registry,ref=ghcr.io/org/repo-ci:cache-cli-feature-foo,mode=max,ignore-error=true"

          YAML,
      ],
    ];
  }

  #[DataProvider('dataProviderMain')]
  public function testMain(array $args, bool $branch_cache_exists, string $expected_output, string $expected_override): void {
    $config = $this->dir . '/config.json';
    file_put_contents($config, (string) json_encode(['services' => ['cli' => ['build' => []], 'php' => ['build' => ['additional_contexts' => ['cli' => 'service:cli']]], 'redis' => ['image' => 'valkey']]]));
    $output = $this->dir . '/override.yml';

    $commands = [];
    $run = function (string $command) use (&$commands, $branch_cache_exists): array {
      $commands[] = $command;

      return [$branch_cache_exists ? 0 : 1, ''];
    };

    ob_start();
    $code = main(array_merge(['script', '--repository=ghcr.io/org/repo-ci', '--output=' . $output, '--config=' . $config], $args), $run);
    $stdout = (string) ob_get_clean();

    $this->assertSame(0, $code);
    $this->assertSame(["docker buildx imagetools inspect 'ghcr.io/org/repo-ci:cache-cli-feature-foo'"], $commands);
    $this->assertStringContainsString($expected_output, $stdout);
    $this->assertSame($expected_override, file_get_contents($output));
  }

  public static function dataProviderMain(): array {
    $read = static fn(string $source): string => implode("\n", [
      'services:',
      '  cli:',
      '    build:',
      '      cache_from:',
      sprintf('        - "type=registry,ref=ghcr.io/org/repo-ci:cache-cli-%s"', $source),
      '  php:',
      '    build:',
      '      cache_from:',
      sprintf('        - "type=registry,ref=ghcr.io/org/repo-ci:cache-php-%s"', $source),
      sprintf('        - "type=registry,ref=ghcr.io/org/repo-ci:cache-cli-%s"', $source),
    ]) . "\n";

    return [
      'branch has a cache: read the branch' => [
        ['--branch=feature/foo', '--fallback=develop'],
        TRUE,
        "==> Reading the layer cache of feature-foo.\n==> Not writing the layer cache.\n",
        $read('feature-foo'),
      ],
      'branch has no cache: read the fallback' => [
        ['--branch=feature/foo', '--fallback=develop'],
        FALSE,
        "==> Reading the layer cache of develop.\n==> Not writing the layer cache.\n",
        $read('develop'),
      ],
      'write: read the fallback, write the branch' => [
        ['--branch=feature/foo', '--fallback=develop', '--write'],
        FALSE,
        "==> Reading the layer cache of develop.\n==> Writing the layer cache of feature-foo.\n",
        implode("\n", [
          'services:',
          '  cli:',
          '    build:',
          '      cache_from:',
          '        - "type=registry,ref=ghcr.io/org/repo-ci:cache-cli-develop"',
          '      cache_to:',
          '        - "type=registry,ref=ghcr.io/org/repo-ci:cache-cli-feature-foo,mode=max,ignore-error=true"',
          '  php:',
          '    build:',
          '      cache_from:',
          '        - "type=registry,ref=ghcr.io/org/repo-ci:cache-php-develop"',
          '        - "type=registry,ref=ghcr.io/org/repo-ci:cache-cli-develop"',
          '      cache_to:',
          '        - "type=registry,ref=ghcr.io/org/repo-ci:cache-php-feature-foo,mode=max,ignore-error=true"',
        ]) . "\n",
      ],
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
    $code = main(['script', '--repository=ghcr.io/org/repo-ci', '--branch=develop', '--fallback=develop', '--output=' . $output], $run);
    ob_end_clean();

    $this->assertSame(0, $code);
    $this->assertSame('docker compose config --format json', $commands[0]);
    $this->assertStringContainsString('cache-cli-develop', (string) file_get_contents($output));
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

    $this->assertSame(1, $code);
    $this->assertStringStartsWith('ERROR: ', (string) stream_get_contents($stderr));
    rewind($stderr);
    $this->assertStringContainsString($message, (string) stream_get_contents($stderr));
    $this->assertFileDoesNotExist($output);
    $this->expectOutputString('');
  }

  public static function dataProviderMainInvalid(): array {
    $valid = ['--repository=ghcr.io/org/repo-ci', '--branch=feature/foo', '--fallback=develop', '--output=OUTPUT'];

    return [
      'unknown argument' => [[...$valid, '--nope'], '{"services":{"cli":{"build":{}}}}', 0, 'Unknown argument "--nope".'],
      'missing repository' => [array_slice($valid, 1), '{"services":{"cli":{"build":{}}}}', 0, 'Missing required option --repository.'],
      'missing output' => [array_slice($valid, 0, 3), '{"services":{"cli":{"build":{}}}}', 0, 'Missing required option --output.'],
      'uppercase repository' => [['--repository=ghcr.io/Org/repo', ...array_slice($valid, 1)], '{"services":{"cli":{"build":{}}}}', 0, 'Invalid image repository'],
      'repository with a tag' => [['--repository=ghcr.io/org/repo:tag', ...array_slice($valid, 1)], '{"services":{"cli":{"build":{}}}}', 0, 'Invalid image repository'],
      'branch with no usable characters' => [['--repository=ghcr.io/org/repo', '--branch=@@', '--fallback=develop', '--output=OUTPUT'], '{"services":{"cli":{"build":{}}}}', 0, 'Option --branch has no characters'],
      'invalid JSON' => [$valid, 'not json', 0, 'not valid JSON'],
      'no built services' => [$valid, '{"services":{"redis":{"image":"valkey"}}}', 0, 'has a "build" section'],
      'docker compose fails' => [$valid, NULL, 1, '"docker compose config" failed.'],
    ];
  }

  #[DataProvider('dataProviderParseOptionsInvalid')]
  public function testParseOptionsInvalid(array $args, string $message): void {
    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage($message);
    parse_options($args);
  }

  public static function dataProviderParseOptionsInvalid(): array {
    $valid = ['--repository=ghcr.io/org/repo-ci', '--branch=feature/foo', '--fallback=develop', '--output=out.yml'];

    return [
      'unknown argument' => [[...$valid, '--nope'], 'Unknown argument "--nope".'],
      'missing repository' => [array_slice($valid, 1), 'Missing required option --repository.'],
      'missing branch' => [[$valid[0], $valid[2], $valid[3]], 'Missing required option --branch.'],
      'missing fallback' => [[$valid[0], $valid[1], $valid[3]], 'Missing required option --fallback.'],
      'missing output' => [array_slice($valid, 0, 3), 'Missing required option --output.'],
      'uppercase repository' => [['--repository=ghcr.io/Org/repo', ...array_slice($valid, 1)], 'Invalid image repository'],
      'repository with a tag' => [['--repository=ghcr.io/org/repo:tag', ...array_slice($valid, 1)], 'Invalid image repository'],
      'repository without a namespace' => [['--repository=repo', ...array_slice($valid, 1)], 'Invalid image repository'],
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

  public function testMainUnwritableOutput(): void {
    file_put_contents($this->dir . '/config.json', '{"services":{"cli":{"build":{}}}}');
    $stderr = fopen('php://memory', 'w+');
    $this->assertIsResource($stderr);

    $code = @main(['script', '--repository=ghcr.io/org/repo-ci', '--branch=develop', '--fallback=develop', '--output=' . $this->dir . '/missing/override.yml', '--config=' . $this->dir . '/config.json'], static fn(string $command): array => [1, ''], $stderr);
    rewind($stderr);

    $this->assertSame(1, $code);
    $this->assertStringContainsString('Unable to write', (string) stream_get_contents($stderr));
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
  public function testCli(string $config_json, array $extra_args, int $expected_code, string $expected_stdout, ?string $expected_override_part): void {
    $script = dirname(__DIR__) . '/docker-compose-cache-override.php';
    $config = $this->dir . '/config.json';
    $output = $this->dir . '/override.yml';
    file_put_contents($config, $config_json);

    $args = array_merge(['--repository=ghcr.io/org/repo-ci', '--branch=feature/foo', '--fallback=develop', '--output=' . $output, '--config=' . $config], $extra_args);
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
    $config = '{"services":{"cli":{"build":{}}}}';

    return [
      // The real registry lookup fails for this repository, so the fallback
      // branch is read.
      'writes the override' => [$config, [], 0, '==> Reading the layer cache of develop.', 'ref=ghcr.io/org/repo-ci:cache-cli-develop"'],
      'writes the cache with --write' => [$config, ['--write'], 0, '==> Writing the layer cache of feature-foo.', 'cache-cli-feature-foo,mode=max,ignore-error=true"'],
      'fails on invalid input' => ['not json', [], 1, 'ERROR: The Docker Compose configuration is not valid JSON.', NULL],
    ];
  }

  public function testLoadConfigMissingFile(): void {
    $this->expectException(RuntimeException::class);
    $this->expectExceptionMessage('Unable to read');
    load_config($this->dir . '/missing.json', static fn(string $command): array => [0, '']);
  }

}
