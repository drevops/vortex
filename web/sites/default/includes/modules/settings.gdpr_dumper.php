<?php

/**
 * @file
 * GDPR dumper settings.
 *
 * Rules apply to 'drush sql:dump-gdpr' only. Columns without a rule are
 * exported unchanged, so add a rule for every column that holds personal data.
 *
 * A replacement names a Faker formatter (https://fakerphp.org/formatters/);
 * 'clear' writes an empty string. 'unique' draws values from Faker's unique
 * generator, so columns with a unique index import without collisions.
 *
 * An expression is SQL that replaces the column in the SELECT for the dump.
 */

declare(strict_types=1);

$config['gdpr_dumper.settings']['gdpr_expressions'] = [
  'users_field_data' => [
    'init' => 'uid',
  ],
];

$config['gdpr_dumper.settings']['gdpr_replacements'] = [
  'comment_field_data' => [
    'name' => [
      'formatter' => 'userName',
    ],
    'mail' => [
      'formatter' => 'safeEmail',
    ],
    'homepage' => [
      'formatter' => 'url',
    ],
    'hostname' => [
      'formatter' => 'ipv4',
    ],
  ],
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
