<?php

/**
 * @file
 * The truth table of the decision step.
 *
 * Every expected decision is written by hand from the specification. Never
 * generate one from the code under test.
 *
 * A section has 'facts', the values that it covers, and 'rows'. The test lists
 * every combination of the values, and each one takes the first row whose
 * conditions it meets. '*' is every value, '-' is none. A fact that a section
 * does not name must not change the decision.
 *
 * A row is one of:
 * - run <level> [<mark of the data>]
 * - correct <reason> <mark of the data>
 * - ask <reason>
 * - refuse <reason>
 */

declare(strict_types=1);

$here_or_reached = 'remote=-|available';

return [
  'environment after @ cannot be used' => [
    'facts' => 'operation=* remote=denied|missing|ambiguous|not-configured',
    'rows' => [
      'operation=deploy|remove|write' => 'refuse not-at-environment',
      'remote=missing' => 'ask deploy-first',
      'remote=ambiguous' => 'ask choose-environment',
      'remote=denied' => 'refuse no-access',
      'remote=not-configured' => 'refuse not-configured',
    ],
  ],

  'print information' => [
    'facts' => 'operation=read ' . $here_or_reached,
    'rows' => ['' => 'run none'],
  ],

  "a person's own command" => [
    'facts' => 'operation=execute ' . $here_or_reached,
    'rows' => [
      'remote=-' => 'run none',
      'remote=available' => 'run confirm',
    ],
  ],

  "write the project's files" => [
    'facts' => 'operation=write ' . $here_or_reached,
    'rows' => [
      'remote=-' => 'run confirm',
      'remote=available' => 'refuse not-at-environment',
    ],
  ],

  'pull a database' => [
    'facts' => 'operation=pull dataset=db|db2 location=* hosting=* place=* placeReach=* isPlaceNamed=* mark=* copy=* isCopyTooOld=* hasDocker=* hasDumpDepot=* ' . $here_or_reached,
    'rows' => [
      'place=-' => 'refuse not-configured',
      'placeReach=not-configured' => 'refuse not-configured',

      // Hosting has no images, so the plain command takes the dump.
      'place=image-depot location=hosting|production isPlaceNamed=no mark=raw' => 'refuse image-not-on-hosting',
      'place=image-depot location=hosting|production isPlaceNamed=no hasDumpDepot=no' => 'refuse image-not-on-hosting',
      'place=image-depot location=hosting|production isPlaceNamed=no copy=-' => 'refuse no-copy',
      'place=image-depot location=hosting|production isPlaceNamed=no copy=raw' => 'refuse wrong-mark',
      'place=image-depot location=hosting|production isPlaceNamed=no isCopyTooOld=yes' => 'refuse copy-too-old',
      'place=image-depot location=hosting|production isPlaceNamed=no copy=sanitized' => 'correct dump-instead-of-image sanitized',

      'placeReach=denied' => 'refuse no-access',
      'placeReach=missing' => 'refuse no-such-place',
      'placeReach=ambiguous' => 'ask choose-environment',

      'place=image-depot|image-origin location=hosting|production' => 'refuse image-not-on-hosting',
      'place=image-depot|image-origin hasDocker=no' => 'refuse run-on-host',

      'place=dump-depot|image-depot copy=-' => 'refuse no-copy',
      'place=dump-depot|image-depot mark=sanitized copy=raw' => 'refuse wrong-mark',
      'place=dump-depot|image-depot mark=raw copy=sanitized' => 'refuse wrong-mark',

      'place=image-origin mark=sanitized' => 'refuse image-not-sanitized',
      'place=origin mark=sanitized hasDocker=no' => 'refuse sanitize-needs-docker',

      // Acquia copies a database by replacing the one that is there.
      'place=production|environment hosting=acquia location=hosting|production' => 'refuse use-provision',

      'isCopyTooOld=yes' => 'refuse copy-too-old',

      'place=dump-depot|image-depot mark=sanitized copy=sanitized' => 'run none sanitized',
      'place=dump-depot|image-depot mark=raw copy=raw' => 'run none raw',
      'place=image-origin mark=raw' => 'run none raw',
      'place=origin mark=sanitized hasDocker=yes' => 'run none sanitized',
      'place=origin mark=raw' => 'run none raw',
      'place=production|environment mark=sanitized' => 'run none sanitized',
      'place=production|environment mark=raw' => 'run none raw',
    ],
  ],

  'pull files' => [
    'facts' => 'operation=pull dataset=files|files2 location=* place=* placeReach=* isPlaceNamed=* mark=* copy=* isCopyTooOld=* hasData=* ' . $here_or_reached,
    'rows' => [
      'place=-' => 'refuse not-configured',
      'place=image-depot|image-origin' => 'refuse dataset-not-supported',
      'placeReach=not-configured' => 'refuse not-configured',
      'placeReach=denied' => 'refuse no-access',
      'placeReach=missing' => 'refuse no-such-place',
      'placeReach=ambiguous' => 'ask choose-environment',
      'place=dump-depot copy=-' => 'refuse no-copy',
      'place=dump-depot mark=sanitized copy=raw' => 'refuse wrong-mark',
      'place=dump-depot mark=raw copy=sanitized' => 'refuse wrong-mark',
      'isCopyTooOld=yes' => 'refuse copy-too-old',

      // Production's existing files are protected.
      'dataset=files location=production hasData=yes isPlaceNamed=no' => 'refuse place-not-named',
      'dataset=files location=production hasData=yes mark=sanitized' => 'run strict sanitized',
      'dataset=files location=production hasData=yes mark=raw' => 'run strict raw',

      'remote=- mark=sanitized' => 'run none sanitized',
      'remote=- mark=raw' => 'run none raw',
      'remote=available mark=sanitized' => 'run confirm sanitized',
      'remote=available mark=raw' => 'run confirm raw',
    ],
  ],

  'push a database' => [
    'facts' => 'operation=push dataset=db|db2 location=* place=* placeReach=* mark=* copy=* form=* hasDocker=* ' . $here_or_reached,
    'rows' => [
      'place=-|production|environment|origin|image-origin' => 'refuse not-a-depot',
      'placeReach=not-configured' => 'refuse not-configured',
      'placeReach=denied' => 'refuse no-access',
      'placeReach=missing' => 'refuse no-such-place',
      'placeReach=ambiguous' => 'ask choose-environment',
      'place=image-depot location=hosting|production' => 'refuse image-not-on-hosting',
      'place=image-depot hasDocker=no' => 'refuse run-on-host',
      'copy=-' => 'refuse no-copy',
      'place=image-depot form=dump' => 'refuse wrong-form',
      'place=dump-depot form=image' => 'refuse wrong-form',
      'mark=sanitized copy=raw' => 'refuse wrong-mark',
      'mark=raw copy=sanitized' => 'refuse wrong-mark',
      'mark=sanitized copy=sanitized' => 'run confirm sanitized',
      'mark=raw copy=raw' => 'run confirm raw',
    ],
  ],

  'push files' => [
    'facts' => 'operation=push dataset=files|files2 place=* placeReach=* mark=* copy=* isCopyNamed=* hasData=* ' . $here_or_reached,
    'rows' => [
      'place=-|production|environment|origin|image-origin' => 'refuse not-a-depot',
      'place=image-depot' => 'refuse dataset-not-supported',
      'placeReach=not-configured' => 'refuse not-configured',
      'placeReach=denied' => 'refuse no-access',
      'placeReach=missing' => 'refuse no-such-place',
      'placeReach=ambiguous' => 'ask choose-environment',

      // The site's own files are sanitized while they are sent.
      'isCopyNamed=no hasData=no' => 'refuse no-data',
      'isCopyNamed=no mark=sanitized' => 'run confirm sanitized',
      'isCopyNamed=no mark=raw' => 'run confirm raw',

      // A named directory is sent as it is.
      'copy=-' => 'refuse no-copy',
      'mark=sanitized copy=raw' => 'refuse wrong-mark',
      'mark=raw copy=sanitized' => 'refuse wrong-mark',
      'mark=sanitized copy=sanitized' => 'run confirm sanitized',
      'mark=raw copy=raw' => 'run confirm raw',
    ],
  ],

  'export a database' => [
    'facts' => 'operation=export dataset=db|db2 location=* mark=* copy=* form=* isFormNamed=* hasDocker=* hasData=* ' . $here_or_reached,
    'rows' => [
      'hasData=no' => 'refuse no-data',
      'form=dump mark=sanitized' => 'run none sanitized',
      'form=dump mark=raw' => 'run none raw',

      // Hosting always exports a dump.
      'location=hosting|production isFormNamed=no mark=sanitized' => 'run none sanitized',
      'location=hosting|production isFormNamed=no mark=raw' => 'run none raw',
      'location=hosting|production isFormNamed=yes mark=sanitized' => 'correct dump-instead-of-image sanitized',
      'location=hosting|production isFormNamed=yes mark=raw' => 'refuse image-not-on-hosting',

      // An image keeps the mark of its database, and none counts as raw.
      'hasDocker=no' => 'refuse run-on-host',
      'mark=sanitized copy=sanitized' => 'run none sanitized',
      'mark=sanitized copy=raw|-' => 'refuse wrong-mark',
      'mark=raw copy=raw|-' => 'run none raw',
      'mark=raw copy=sanitized' => 'refuse wrong-mark',
    ],
  ],

  'export files' => [
    'facts' => 'operation=export dataset=files|files2 mark=* hasData=* ' . $here_or_reached,
    'rows' => [
      'hasData=no' => 'refuse no-data',
      'mark=sanitized' => 'run none sanitized',
      'mark=raw' => 'run none raw',
    ],
  ],

  'import a database' => [
    'facts' => 'operation=import dataset=db|db2 location=* mark=* copy=* isCopyNamed=* form=* hasDocker=* hasData=* ' . $here_or_reached,
    'rows' => [
      'dataset=db location=production mark=sanitized' => 'refuse not-on-production',
      'form=image location=hosting|production' => 'refuse image-not-on-hosting',
      'form=image hasDocker=no' => 'refuse run-on-host',
      'copy=-' => 'refuse no-copy',

      // Production's existing database is protected.
      'dataset=db location=production hasData=yes isCopyNamed=no' => 'refuse copy-not-named',
      'dataset=db location=production hasData=yes copy=sanitized' => 'run strict sanitized',
      'dataset=db location=production hasData=yes copy=raw' => 'run strict raw',

      // Without '--sanitized' the copy is loaded as it is.
      'mark=sanitized' => 'run confirm sanitized',
      'mark=raw copy=sanitized' => 'run confirm sanitized',
      'mark=raw copy=raw' => 'run confirm raw',
    ],
  ],

  'import files' => [
    'facts' => 'operation=import dataset=files|files2 ' . $here_or_reached,
    'rows' => ['' => 'refuse dataset-not-supported'],
  ],

  'provision with the copy that is here' => [
    'facts' => 'operation=provision dataset=db place=- location=* hosting=* mark=* isMarkNamed=* copy=* form=* hasDocker=* hasData=* override=* isProfile=* hasFallback=* ' . $here_or_reached,
    'rows' => [
      'isProfile=yes' => 'run confirm',

      // A person's machine starts the container again from the image.
      'form=image location=local override=keep hasData=yes' => 'run confirm',
      'form=image location=local hasDocker=no' => 'refuse run-on-host',
      'form=image location=local copy=-' => 'refuse no-copy',

      // CI and Lagoon already run the image, and no mark counts as raw.
      'form=image location=local|ci mark=raw isMarkNamed=yes copy=sanitized' => 'refuse wrong-mark',
      'form=image location=local|ci mark=sanitized' => 'run confirm sanitized',
      'form=image location=local|ci mark=raw copy=sanitized' => 'run confirm sanitized',
      'form=image location=local|ci mark=raw copy=raw|-' => 'run confirm raw',
      'form=image location=hosting hosting=none|lagoon mark=raw isMarkNamed=yes copy=sanitized' => 'refuse wrong-mark',
      'form=image location=hosting hosting=none|lagoon mark=sanitized' => 'run confirm sanitized',
      'form=image location=hosting hosting=none|lagoon mark=raw copy=sanitized' => 'run confirm sanitized',
      'form=image location=hosting hosting=none|lagoon mark=raw copy=raw|-' => 'run confirm raw',

      // An existing database is kept, unless the setting replaces it.
      'hasData=yes override=off|keep' => 'run confirm',

      'copy=- hasFallback=yes' => 'run confirm',
      'copy=- hasFallback=no' => 'refuse no-copy',
      'mark=raw isMarkNamed=yes copy=sanitized' => 'refuse wrong-mark',
      'copy=sanitized' => 'run confirm sanitized',

      // A raw copy is sanitized after it is loaded, except on Production.
      'copy=raw location=production' => 'run confirm raw',
      'copy=raw mark=sanitized' => 'run confirm sanitized',
      'copy=raw mark=raw' => 'run confirm raw',
    ],
  ],

  'provision with --from' => [
    'facts' => 'operation=provision dataset=db place=production|environment|dump-depot|image-depot|origin|image-origin location=* placeReach=* mark=* isMarkNamed=* pullMark=* copy=* isCopyTooOld=* hasDocker=* hasData=* override=* ' . $here_or_reached,
    'rows' => [
      'override=keep' => 'refuse conflicting-options',
      'location=production hasData=yes' => 'refuse production-has-site',

      'placeReach=not-configured' => 'refuse not-configured',
      'placeReach=denied' => 'refuse no-access',
      'placeReach=missing' => 'refuse no-such-place',
      'placeReach=ambiguous' => 'ask choose-environment',
      'place=image-depot|image-origin location=hosting|production' => 'refuse image-not-on-hosting',
      'place=image-depot|image-origin hasDocker=no' => 'refuse run-on-host',

      // '--raw' and '--sanitized' decide what is pulled, then the pull setting.
      'place=dump-depot|image-depot copy=-' => 'refuse no-copy',
      'place=dump-depot|image-depot isMarkNamed=yes mark=raw copy=sanitized' => 'refuse wrong-mark',
      'place=dump-depot|image-depot isMarkNamed=yes mark=sanitized copy=raw' => 'refuse wrong-mark',
      'place=dump-depot|image-depot isMarkNamed=no pullMark=raw copy=sanitized' => 'refuse wrong-mark',
      'place=dump-depot|image-depot isMarkNamed=no pullMark=sanitized copy=raw' => 'refuse wrong-mark',
      'place=image-origin isMarkNamed=yes mark=sanitized' => 'refuse image-not-sanitized',
      'place=image-origin isMarkNamed=no pullMark=sanitized' => 'refuse image-not-sanitized',
      'place=origin hasDocker=no isMarkNamed=yes mark=sanitized' => 'refuse sanitize-needs-docker',
      'place=origin hasDocker=no isMarkNamed=no pullMark=sanitized' => 'refuse sanitize-needs-docker',

      'isCopyTooOld=yes' => 'refuse copy-too-old',

      'isMarkNamed=yes mark=raw' => 'run confirm raw',
      'isMarkNamed=yes mark=sanitized' => 'run confirm sanitized',
      'isMarkNamed=no pullMark=sanitized' => 'run confirm sanitized',

      // Real data that the setting pulls is sanitized after it is loaded,
      // except on Production or when the setting turns sanitizing off.
      'isMarkNamed=no pullMark=raw location=production' => 'run confirm raw',
      'isMarkNamed=no pullMark=raw mark=sanitized' => 'run confirm sanitized',
      'isMarkNamed=no pullMark=raw mark=raw' => 'run confirm raw',
    ],
  ],

  'provision other data' => [
    'facts' => 'operation=provision dataset=files|db2|files2 place=* ' . $here_or_reached,
    'rows' => ['' => 'refuse dataset-not-supported'],
  ],

  'sanitize' => [
    'facts' => 'operation=sanitize dataset=* location=* hasData=* ' . $here_or_reached,
    'rows' => [
      'dataset=db2|files2' => 'refuse dataset-not-supported',
      'location=production' => 'refuse not-on-production',
      'hasData=no' => 'refuse no-data',
      '' => 'run confirm sanitized',
    ],
  ],

  'deploy' => [
    'facts' => 'operation=deploy hosting=* place=* placeReach=* isOtherEnvironment=* ' . $here_or_reached,
    'rows' => [
      'remote=available' => 'refuse not-at-environment',
      'place=-' => 'run confirm',
      'hosting=none' => 'refuse not-configured',
      'place=dump-depot|image-depot|origin|image-origin' => 'refuse no-such-place',
      'hosting=lagoon isOtherEnvironment=yes' => 'refuse other-environment',
      'hosting=lagoon isOtherEnvironment=no' => 'run confirm',
      'placeReach=not-configured' => 'refuse not-configured',
      'placeReach=denied' => 'refuse no-access',
      'placeReach=missing' => 'refuse no-such-place',
      'placeReach=ambiguous' => 'ask choose-environment',
      'placeReach=available' => 'run confirm',
    ],
  ],

  'clear the caches of an environment' => [
    'facts' => 'operation=purge hosting=* placeReach=* ' . $here_or_reached,
    'rows' => [
      'hosting=none|lagoon' => 'refuse hosting-not-supported',
      'placeReach=not-configured' => 'refuse not-configured',
      'placeReach=denied' => 'refuse no-access',
      'placeReach=missing' => 'refuse no-such-place',
      'placeReach=ambiguous' => 'ask choose-environment',
      'placeReach=available' => 'run confirm',
    ],
  ],

  'remove an environment' => [
    'facts' => 'operation=remove hosting=* place=* ' . $here_or_reached,
    'rows' => [
      'remote=available' => 'refuse not-at-environment',
      'hosting=none|acquia' => 'refuse hosting-not-supported',
      'place=production' => 'refuse production-not-removed',
      'place=environment' => 'run confirm',
      'place=-|dump-depot|image-depot|origin|image-origin' => 'refuse no-such-place',
    ],
  ],
];
