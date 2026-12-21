<?php

/**
 * @file
 * GDPR dumper settings.
 *
 * Replacements apply to 'drush sql:dump-gdpr' only: 'drush sql:dump' keeps
 * producing a raw dump.
 *
 * Each replacement is keyed by table and column. 'formatter' is the name of
 * a Faker formatter (https://fakerphp.org/formatters/); 'clear' writes an
 * empty string. 'unique' draws values from Faker's unique generator, so
 * columns with a unique index do not collide on import.
 *
 * Expressions are SQL expressions keyed by table and column that replace the
 * column in the SELECT used for the dump.
 */

declare(strict_types=1);

$config['gdpr_dumper.settings']['gdpr_expressions'] = [
  'users_field_data' => [
    'init' => 'uid',
  ],
];

$config['gdpr_dumper.settings']['gdpr_replacements'] = [
  'users_field_data' => [
    'name' => [
      'formatter' => 'userName',
      'unique' => TRUE,
    ],
    'mail' => [
      'formatter' => 'safeEmail',
      'unique' => TRUE,
    ],
    'pass' => [
      'formatter' => 'clear',
    ],
  ],
  'node_field_data' => [
    'title' => [
      'formatter' => 'sentence',
    ],
  ],
  'node_field_revision' => [
    'title' => [
      'formatter' => 'sentence',
    ],
  ],
];
