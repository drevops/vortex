<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Decision;

/**
 * What a command does.
 */
enum Operation: string {

  // Prints information.
  case Read = 'read';

  // Brings a copy to where the command runs.
  case Pull = 'pull';

  // Sends a copy to a depot.
  case Push = 'push';

  // Saves the site's data as a copy.
  case Export = 'export';

  // Loads a copy into the site.
  case Import = 'import';

  // Loads the database and applies the code.
  case Provision = 'provision';

  // Sanitizes the site's own data in place.
  case Sanitize = 'sanitize';

  // Puts a branch on an environment.
  case Deploy = 'deploy';

  // Clears the caches of a hosting environment.
  case Purge = 'purge';

  // Removes a hosting environment.
  case Remove = 'remove';

  // Runs a Drush or shell command that a person wrote.
  case Execute = 'execute';

  // Writes the project's files.
  case Write = 'write';

}
