#!/usr/bin/env php
<?php

/**
 * @file
 * Writes a Docker Compose override that builds the stack from a layer cache.
 *
 * Every service with a 'build' section reads 'cache-<service>-<source>' from
 * the image repository. <source> is the branch when 'cache-cli-<branch>'
 * exists, otherwise the fallback branch, so a new branch starts from the cache
 * of the branch it was created from. Only 1 branch is read, because BuildKit
 * misses layers that only a second imported cache holds.
 *
 * A service that builds another service's stage through an
 * 'additional_contexts' entry such as 'service:cli' also reads that service's
 * cache. With '--write', every service writes 'cache-<service>-<branch>' with
 * 'mode=max', so the next build of the branch reuses every layer.
 *
 * Usage:
 *   php docker-compose-cache-override.php --repository=<repository>
 *     --branch=<branch> --fallback=<branch> --output=<file>
 *     [--write] [--config=<file>]
 *
 * Without '--config', the configuration is read from
 * 'docker compose config --format json' in the current directory.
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

    $branch = slug($options['branch']);
    $source = cache_exists($options['repository'] . ':' . tag('cli', $branch), $run) ? $branch : slug($options['fallback']);

    $override = render($services, $options['repository'], $source, $options['write'] ? $branch : NULL);
    if (file_put_contents($options['output'], $override) === FALSE) {
      throw new RuntimeException(sprintf('Unable to write %s.', $options['output']));
    }

    printf("==> Reading the layer cache of %s.\n", $source);
    printf($options['write'] ? "==> Writing the layer cache of %s.\n" : "==> Not writing the layer cache.\n", $branch);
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
 * @return array{repository: string, branch: string, fallback: string, output: string, write: bool, config: string|null}
 *   Options.
 */
function parse_options(array $args): array {
  $options = ['repository' => '', 'branch' => '', 'fallback' => '', 'output' => '', 'write' => FALSE, 'config' => NULL];

  foreach ($args as $arg) {
    if ($arg === '--write') {
      $options['write'] = TRUE;
      continue;
    }

    if (!preg_match('/^--(repository|branch|fallback|output|config)=(.*)$/s', $arg, $matches)) {
      throw new InvalidArgumentException(sprintf('Unknown argument "%s".', $arg));
    }

    $options[$matches[1]] = $matches[2];
  }

  foreach (['repository', 'branch', 'fallback', 'output'] as $name) {
    if ($options[$name] === '') {
      throw new InvalidArgumentException(sprintf('Missing required option --%s.', $name));
    }
  }

  // A registry repository is lowercase and carries no tag or digest.
  if (!preg_match('#^[a-z0-9]+([._-][a-z0-9]+)*(:[0-9]+)?(/[a-z0-9]+([._-][a-z0-9]+)*)+$#', $options['repository'])) {
    throw new InvalidArgumentException(sprintf('Invalid image repository "%s": use a lowercase "registry/namespace/name" without a tag.', $options['repository']));
  }

  foreach (['branch', 'fallback'] as $name) {
    if (slug($options[$name]) === '') {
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
 * Lists the services that are built, with the caches each one reads.
 *
 * @param array<string, mixed> $config
 *   Decoded Docker Compose configuration.
 *
 * @return array<string, list<string>>
 *   Cache names, keyed by service name, in configuration order. Each list
 *   starts with the service itself.
 */
function built_services(array $config): array {
  $services = [];

  foreach ($config['services'] ?? [] as $name => $service) {
    if (!is_array($service) || !isset($service['build'])) {
      continue;
    }

    if (!preg_match('/^[a-zA-Z0-9._-]+$/', (string) $name)) {
      throw new RuntimeException(sprintf('Service name "%s" cannot be used in an image tag.', $name));
    }

    $caches = [(string) $name];
    $contexts = is_array($service['build']) ? ($service['build']['additional_contexts'] ?? []) : [];
    foreach ((array) $contexts as $context) {
      if (is_string($context) && str_starts_with($context, 'service:')) {
        $caches[] = substr($context, strlen('service:'));
      }
    }

    $services[(string) $name] = array_values(array_unique($caches));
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
 *   Cache names, keyed by service name.
 * @param string $repository
 *   Image repository that holds the caches.
 * @param string $source
 *   Branch slug whose caches are read.
 * @param string|null $target
 *   Branch slug whose caches are written, or NULL to only read.
 *
 * @return string
 *   Override YAML.
 */
function render(array $services, string $repository, string $source, ?string $target): string {
  $lines = ['services:'];

  foreach ($services as $service => $caches) {
    $lines[] = sprintf('  %s:', $service);
    $lines[] = '    build:';
    $lines[] = '      cache_from:';
    foreach ($caches as $cache) {
      $lines[] = sprintf('        - "type=registry,ref=%s:%s"', $repository, tag($cache, $source));
    }

    if ($target !== NULL) {
      $lines[] = '      cache_to:';
      $lines[] = sprintf('        - "type=registry,ref=%s:%s,mode=max,ignore-error=true"', $repository, tag($service, $target));
    }
  }

  return implode("\n", $lines) . "\n";
}

/**
 * Checks whether a cache image exists in the registry.
 *
 * @param string $reference
 *   Full image reference.
 * @param callable(string): array{0: int, 1: string} $run
 *   Runs a shell command and returns its exit code and standard output.
 */
function cache_exists(string $reference, callable $run): bool {
  [$code] = $run(sprintf('docker buildx imagetools inspect %s', escapeshellarg($reference)));

  return $code === 0;
}

/**
 * Builds the cache tag of a service for a branch.
 *
 * @param string $service
 *   Service name.
 * @param string $branch
 *   Branch slug.
 */
function tag(string $service, string $branch): string {
  return substr(sprintf('cache-%s-%s', $service, $branch), 0, TAG_MAX_LENGTH);
}

/**
 * Converts a branch name into a string allowed in an image tag.
 *
 * @param string $branch
 *   Branch name.
 */
function slug(string $branch): string {
  return trim((string) preg_replace('/[^a-zA-Z0-9._-]+/', '-', $branch), '-');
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
