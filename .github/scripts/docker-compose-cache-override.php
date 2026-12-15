#!/usr/bin/env php
<?php

/**
 * @file
 * Writes a Docker Compose override that reuses layers from earlier images.
 *
 * Every service with a 'build' section is pushed as '<prefix>-<service>', for
 * example 'ghcr.io/drevops/vortex-demo-php'. Each build reads the layers of
 * '<prefix>-<service>:<source>', where <source> is the branch tag when
 * '<prefix>-cli:<branch>' exists, otherwise the fallback branch tag, so a new
 * branch starts from the images of the branch it was created from. Only 1 tag
 * is read, because BuildKit misses layers that only a second imported source
 * holds.
 *
 * A service that builds another service's stage through an
 * 'additional_contexts' entry such as 'service:cli' also reads that service's
 * image. Every build writes an inline cache, which records in the image which
 * Dockerfile step produced each layer, so the pushed image is the source of
 * later builds.
 *
 * Usage:
 *   php docker-compose-cache-override.php --prefix=<prefix>
 *     --branch=<branch> --fallback=<branch> --output=<file>
 *     [--config=<file>] [--github-output=<file>]
 *
 * Without '--config', the configuration is read from
 * 'docker compose config --format json' in the current directory. With
 * '--github-output', 'branch_tag', 'fallback_tag' and 'source_tag' are appended
 * to that file in the GitHub Actions step output format.
 */

declare(strict_types=1);

// Longest tag a registry accepts.
const TAG_MAX_LENGTH = 128;

/**
 * Runs the script.
 *
 * @param list<string> $argv
 *   Command line arguments, the script name first.
 * @param callable(string): array{0: int, 1: string} $run
 *   Runs a shell command and returns its exit code and standard output.
 * @param resource $stderr
 *   Stream that receives the error message.
 *
 * @return int
 *   Exit code.
 */
function main(array $argv, callable $run, $stderr = STDERR): int {
  try {
    $options = parse_options(array_slice($argv, 1));

    $config = load_config($options['config'], $run);
    $services = built_services($config);

    $branch = tag($options['branch']);
    $source = image_exists(image_name($options['prefix'], 'cli') . ':' . $branch, $run) ? $branch : tag($options['fallback']);

    if (file_put_contents($options['output'], render($services, $options['prefix'], $source)) === FALSE) {
      throw new RuntimeException(sprintf('Unable to write %s.', $options['output']));
    }

    if ($options['github-output'] !== NULL && file_put_contents($options['github-output'], sprintf("branch_tag=%s\nfallback_tag=%s\nsource_tag=%s\n", $branch, tag($options['fallback']), $source), FILE_APPEND) === FALSE) {
      throw new RuntimeException(sprintf('Unable to write %s.', $options['github-output']));
    }

    printf("==> Reusing the layers of the %s images.\n", $source);
    printf("==> Wrote %s.\n", $options['output']);

    return 0;
  }
  catch (InvalidArgumentException | RuntimeException $exception) {
    fwrite($stderr, sprintf("ERROR: %s\n", $exception->getMessage()));

    return 1;
  }
}

/**
 * Parses and validates the command line options.
 *
 * @param list<string> $args
 *   Command line arguments without the script name.
 *
 * @return array{prefix: string, branch: string, fallback: string, output: string, config: string|null, github-output: string|null}
 *   Options.
 */
function parse_options(array $args): array {
  $options = ['prefix' => '', 'branch' => '', 'fallback' => '', 'output' => '', 'config' => NULL, 'github-output' => NULL];

  foreach ($args as $arg) {
    if (!preg_match('/^--(prefix|branch|fallback|output|config|github-output)=(.*)$/s', $arg, $matches)) {
      throw new InvalidArgumentException(sprintf('Unknown argument "%s".', $arg));
    }

    $options[$matches[1]] = $matches[2];
  }

  foreach (['prefix', 'branch', 'fallback', 'output'] as $name) {
    if ($options[$name] === '') {
      throw new InvalidArgumentException(sprintf('Missing required option --%s.', $name));
    }
  }

  // An image name is lowercase and carries no tag or digest.
  if (!preg_match('#^[a-z0-9]+([._-][a-z0-9]+)*(:[0-9]+)?(/[a-z0-9]+([._-][a-z0-9]+)*)+$#', $options['prefix'])) {
    throw new InvalidArgumentException(sprintf('Invalid image name prefix "%s": use a lowercase "registry/organisation/name" without a tag.', $options['prefix']));
  }

  foreach (['branch', 'fallback'] as $name) {
    if (tag($options[$name]) === '') {
      throw new InvalidArgumentException(sprintf('Option --%s has no characters usable in an image tag.', $name));
    }
  }

  return $options;
}

/**
 * Loads the Docker Compose configuration.
 *
 * @param string|null $file
 *   JSON file to read, or NULL to ask Docker Compose.
 * @param callable(string): array{0: int, 1: string} $run
 *   Runs a shell command and returns its exit code and standard output.
 *
 * @return array<string, mixed>
 *   Decoded configuration.
 */
function load_config(?string $file, callable $run): array {
  if ($file !== NULL) {
    $json = @file_get_contents($file);
    if ($json === FALSE) {
      throw new RuntimeException(sprintf('Unable to read %s.', $file));
    }
  }
  else {
    [$code, $json] = $run('docker compose config --format json');
    if ($code !== 0) {
      throw new RuntimeException('"docker compose config" failed.');
    }
  }

  $config = json_decode($json, TRUE);
  if (!is_array($config)) {
    throw new RuntimeException('The Docker Compose configuration is not valid JSON.');
  }

  return $config;
}

/**
 * Lists the services that are built, with the images each one reuses.
 *
 * @param array<string, mixed> $config
 *   Decoded Docker Compose configuration.
 *
 * @return array<string, list<string>>
 *   Service names whose images are reused, keyed by service name, in
 *   configuration order. Each list starts with the service itself.
 */
function built_services(array $config): array {
  $services = [];

  foreach ($config['services'] ?? [] as $name => $service) {
    if (!is_array($service) || !isset($service['build'])) {
      continue;
    }

    // The service name becomes an image name, which is lowercase.
    if (!preg_match('/^[a-z0-9]+([._-][a-z0-9]+)*$/', (string) $name)) {
      throw new RuntimeException(sprintf('Service name "%s" cannot be used in an image name.', $name));
    }

    $sources = [(string) $name];
    $contexts = is_array($service['build']) ? ($service['build']['additional_contexts'] ?? []) : [];
    foreach ((array) $contexts as $context) {
      if (is_string($context) && str_starts_with($context, 'service:')) {
        $sources[] = substr($context, strlen('service:'));
      }
    }

    $services[(string) $name] = array_values(array_unique($sources));
  }

  if ($services === []) {
    throw new RuntimeException('No service in the Docker Compose configuration has a "build" section.');
  }

  return $services;
}

/**
 * Renders the Docker Compose override.
 *
 * @param array<string, list<string>> $services
 *   Service names whose images are reused, keyed by service name.
 * @param string $prefix
 *   Image name prefix; each service's image is '<prefix>-<service>'.
 * @param string $source
 *   Tag whose images are reused.
 *
 * @return string
 *   Override YAML.
 */
function render(array $services, string $prefix, string $source): string {
  $lines = ['services:'];

  foreach ($services as $service => $sources) {
    $lines[] = sprintf('  %s:', $service);
    $lines[] = '    build:';
    $lines[] = '      cache_from:';
    foreach ($sources as $item) {
      $lines[] = sprintf('        - "type=registry,ref=%s:%s"', image_name($prefix, $item), $source);
    }
    $lines[] = '      cache_to:';
    $lines[] = '        - "type=inline"';
  }

  return implode("\n", $lines) . "\n";
}

/**
 * Checks whether an image exists in the registry.
 *
 * @param string $reference
 *   Full image reference.
 * @param callable(string): array{0: int, 1: string} $run
 *   Runs a shell command and returns its exit code and standard output.
 */
function image_exists(string $reference, callable $run): bool {
  [$code] = $run(sprintf('docker buildx imagetools inspect %s', escapeshellarg($reference)));

  return $code === 0;
}

/**
 * Builds the image name of a service.
 *
 * @param string $prefix
 *   Image name prefix.
 * @param string $service
 *   Service name.
 */
function image_name(string $prefix, string $service): string {
  return $prefix . '-' . $service;
}

/**
 * Converts a branch name into an image tag.
 *
 * @param string $branch
 *   Branch name.
 */
function tag(string $branch): string {
  return substr(trim((string) preg_replace('/[^a-zA-Z0-9._-]+/', '-', $branch), '-.'), 0, TAG_MAX_LENGTH);
}

/**
 * Runs a shell command.
 *
 * @param string $command
 *   Command to run.
 *
 * @return array{0: int, 1: string}
 *   Exit code and standard output.
 */
function run_command(string $command): array {
  $output = [];
  $code = 0;
  exec(sprintf('(%s) 2>/dev/null', $command), $output, $code);

  return [$code, implode("\n", $output)];
}

// Runs only when called directly, so the tests can include the file. The
// tests run it as a subprocess, which coverage does not count.
// @codeCoverageIgnoreStart
if (PHP_SAPI === 'cli' && realpath($_SERVER['argv'][0] ?? '') === __FILE__) {
  exit(main($_SERVER['argv'], 'run_command'));
}
// @codeCoverageIgnoreEnd
