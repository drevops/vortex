#!/usr/bin/env php
<?php

/**
 * @file
 * Writes the generated parts of the command and variable references.
 *
 * Reads the table of the variables found in the project's files from the
 * standard input. The part of each page from its marker heading to the end is
 * replaced.
 *
 * Usage: php update-references.php < table.md
 */

declare(strict_types=1);

use DrevOps\Vortex\Docs\ReferenceBuilder;
use DrevOps\VortexTooling\Application;

$root = dirname(__DIR__, 3);

require $root . '/.vortex/tooling/vendor/autoload.php';
require __DIR__ . '/ReferenceBuilder.php';

$write = static function (string $file, string $heading, string $content) use ($root): void {
  $path = $root . '/.vortex/docs/content/development/' . $file;
  $page = (string) file_get_contents($path);
  $position = strpos($page, "\n" . $heading . "\n");

  if ($position === FALSE) {
    throw new \RuntimeException(sprintf('The page "%s" has no heading "%s".', $path, $heading));
  }

  file_put_contents($path, substr($page, 0, $position) . "\n" . $heading . "\n\n" . rtrim($content) . "\n");
};

preg_match_all('/^([A-Z][A-Z0-9_]*)=(.*)$/m', (string) file_get_contents($root . '/.env'), $matches);
$shipped = array_map(static fn(string $value): string => trim($value, '"\' '), array_combine($matches[1], $matches[2]));

$table = (string) stream_get_contents(STDIN);
$builder = new ReferenceBuilder(new Application(), $shipped);

$variables = "The commands' own settings and [Shellvar](https://github.com/alexSkrypnyk/shellvar) generate this list.\n\n" . $builder->buildVariables($table);
$places = "### Settings of origins and depots\n\nThe name of each variable starts with its place, such as `VORTEX_DB_DEPOT_S3_BUCKET`.\n\n" . $builder->buildPlaces();

$write('variables.mdx', '## Variables list', $variables . "\n" . $places);
$write('commands.mdx', '## Command list', $builder->buildCommands());
