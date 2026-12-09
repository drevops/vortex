#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Export the documentation diagrams to light and dark SVG images.
 *
 * Every diagrams/<name>.drawio source is exported twice into
 * static/img/diagrams/: <name>-light.svg as drawn, and <name>-dark.svg after
 * the light palette is swapped for the dark one in PALETTE.
 *
 * The draw.io desktop application does the rendering. Set DRAWIO_BIN when
 * its binary is not on the PATH or in the default macOS location.
 *
 * Usage:
 *   php update-diagrams.php                     # export every diagram
 *   php update-diagrams.php provision settings  # export a subset
 */

const SOURCE_DIR = __DIR__ . '/../diagrams';

const OUTPUT_DIR = __DIR__ . '/../static/img/diagrams';

const TMP_DIR = __DIR__ . '/../../../.artifacts/tmp/diagrams-export';

/**
 * Light colors mapped to their dark counterparts.
 *
 * The keys are the only colors a diagram may use outside brand logos, so a
 * new color has to be added here before it renders correctly in dark mode.
 */
const PALETTE = [
  // Node fill.
  '#ffffff' => '#16202f',
  // Group fill.
  '#f3f7fc' => '#111a2b',
  // Group border.
  '#d6e0ec' => '#283750',
  // Node border.
  '#c3d1e4' => '#3a4d70',
  // Text.
  '#0e1a2d' => '#eaf0fa',
  // Connectors and secondary text.
  '#56657c' => '#9bacc4',
  // Accent: icons, highlighted borders and text.
  '#1e4bb3' => '#7f9cff',
  // Accent fill.
  '#e8eefc' => '#1a2547',
  // Decision fill, border and text.
  '#fff6e0' => '#2b2412',
  '#d9a520' => '#c9a03c',
  '#7a5200' => '#f2c76b',
  // Success fill, border and text.
  '#e7f5ec' => '#122a1d',
  '#2f9e5f' => '#46c27e',
  '#17663a' => '#7fdca6',
  // Failure fill, border and text.
  '#fdeceb' => '#2f1517',
  '#d64545' => '#f07070',
  '#a3221b' => '#ff9a92',
];

/**
 * Palette keys that are also swapped inside embedded icons.
 *
 * Brand logos carry their own colors, white among them, so only the colors
 * that monochrome icons are tinted with are swapped there.
 */
const ICON_COLORS = ['#0e1a2d', '#56657c', '#1e4bb3', '#2f9e5f', '#d64545', '#d9a520'];

function main(array $argv): void {
  $names = [];
  foreach (array_slice($argv, 1) as $arg) {
    foreach (explode(',', $arg) as $name) {
      $name = trim($name);

      if ($name !== '') {
        $names[] = $name;
      }
    }
  }

  $sources = glob(SOURCE_DIR . '/*.drawio') ?: [];
  sort($sources);

  if ($names !== []) {
    $available = array_map(static fn(string $path): string => basename($path, '.drawio'), $sources);
    $unknown = array_diff($names, $available);

    if ($unknown !== []) {
      throw new RuntimeException(sprintf('Unknown diagram(s): %s. Available: %s.', implode(', ', $unknown), implode(', ', $available)));
    }

    $sources = array_values(array_filter($sources, static fn(string $path): bool => in_array(basename($path, '.drawio'), $names, TRUE)));
  }

  if ($sources === []) {
    throw new RuntimeException(sprintf('No diagrams found in %s.', SOURCE_DIR));
  }

  $bin = drawio_binary();

  foreach ([OUTPUT_DIR, TMP_DIR] as $dir) {
    if (!is_dir($dir) && !mkdir($dir, 0755, TRUE)) {
      throw new RuntimeException(sprintf('Unable to create %s.', $dir));
    }
  }

  foreach ($sources as $source) {
    $name = basename($source, '.drawio');

    export_svg($bin, $source, OUTPUT_DIR . '/' . $name . '-light.svg');

    $dark_source = TMP_DIR . '/' . $name . '-dark.drawio';
    $dark_xml = to_dark(read_drawio($source));

    if (file_put_contents($dark_source, $dark_xml) !== strlen($dark_xml)) {
      throw new RuntimeException(sprintf('Unable to write %s.', $dark_source));
    }

    export_svg($bin, $dark_source, OUTPUT_DIR . '/' . $name . '-dark.svg');

    echo sprintf('[ OK ] Exported %s.', $name) . PHP_EOL;
  }
}

function drawio_binary(): string {
  $candidates = array_filter([
    getenv('DRAWIO_BIN') ?: NULL,
    'drawio',
    '/Applications/draw.io.app/Contents/MacOS/draw.io',
  ]);

  foreach ($candidates as $candidate) {
    if (str_contains($candidate, '/')) {
      if (is_executable($candidate)) {
        return $candidate;
      }

      continue;
    }

    $path = trim((string) shell_exec('command -v ' . escapeshellarg($candidate) . ' 2>/dev/null'));
    if ($path !== '') {
      return $path;
    }
  }

  throw new RuntimeException('The draw.io binary was not found. Install draw.io desktop or set DRAWIO_BIN.');
}

/**
 * Read a .drawio file and return it with every page uncompressed.
 */
function read_drawio(string $path): string {
  $xml = file_get_contents($path);
  if ($xml === FALSE) {
    throw new RuntimeException(sprintf('Unable to read %s.', $path));
  }

  // draw.io stores a compressed page as base64 of raw-deflated, URL-encoded
  // XML in place of the <mxGraphModel> element.
  return (string) preg_replace_callback('/(<diagram\b[^>]*>)\s*([A-Za-z0-9+\/=\s]+?)\s*(<\/diagram>)/', static function (array $matches) use ($path): string {
    $inflated = gzinflate((string) base64_decode($matches[2], TRUE));

    if ($inflated === FALSE) {
      throw new RuntimeException(sprintf('Unable to decompress a page in %s.', $path));
    }

    return $matches[1] . rawurldecode($inflated) . $matches[3];
  }, $xml);
}

/**
 * Swap the light palette for the dark one, inside embedded icons too.
 */
function to_dark(string $xml): string {
  $icon_palette = array_intersect_key(PALETTE, array_flip(ICON_COLORS));

  $xml = (string) preg_replace_callback('/data:image\/svg\+xml,([A-Za-z0-9+\/=]+)/', static function (array $matches) use ($icon_palette): string {
    $svg = base64_decode($matches[1], TRUE);

    if ($svg === FALSE) {
      return $matches[0];
    }

    return 'data:image/svg+xml,' . base64_encode(swap_colors($svg, $icon_palette));
  }, $xml);

  // The icon data URIs are already swapped, and base64 text never holds '#'.
  return swap_colors($xml, PALETTE);
}

/**
 * Replace each hex color found in a map in 1 pass, so swaps never chain.
 */
function swap_colors(string $text, array $map): string {
  return (string) preg_replace_callback('/#[0-9a-fA-F]{6}\b/', static fn(array $matches): string => $map[strtolower($matches[0])] ?? $matches[0], $text);
}

function export_svg(string $bin, string $source, string $output): void {
  // The light theme stops draw.io from adapting colors on its own, and the
  // transparent background lets the page color show through.
  $command = sprintf('%s --export --format svg --svg-theme light --transparent --border 8 --output %s %s 2>&1', escapeshellarg($bin), escapeshellarg($output), escapeshellarg($source));

  exec($command, $lines, $code);

  if ($code !== 0 || !is_file($output)) {
    throw new RuntimeException(sprintf("Unable to export %s:\n%s", $source, implode("\n", $lines)));
  }
}

try {
  main($argv);
}
catch (Throwable $throwable) {
  fwrite(STDERR, '[FAIL] ' . $throwable->getMessage() . PHP_EOL);
  exit(1);
}
