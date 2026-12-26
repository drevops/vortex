<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * The kinds of place that a project configures for a dataset.
 *
 * The value is the kind's word in variable names.
 */
enum PlaceKind: string {

  // A place outside the project that data comes from.
  case Origin = 'ORIGIN';

  // The project's own storage for copies.
  case Depot = 'DEPOT';

}
