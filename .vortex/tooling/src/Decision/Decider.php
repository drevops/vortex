<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Decision;

use DrevOps\VortexTooling\Dataset;

/**
 * Decides what a command may do.
 *
 * The decision depends on the facts only: no network, files, variables or
 * other input.
 */
class Decider {

  /**
   * Decides whether a command runs, and with which approval.
   *
   * @param \DrevOps\VortexTooling\Decision\Facts $facts
   *   The facts.
   *
   * @return \DrevOps\VortexTooling\Decision\Decision
   *   The decision.
   */
  public static function decide(Facts $facts): Decision {
    return self::checkRemote($facts) ?? match ($facts->operation) {
      Operation::Read => Decision::run(Level::None),
      Operation::Pull => self::decidePull($facts),
      Operation::Push => self::decidePush($facts),
      Operation::Export => self::decideExport($facts),
      Operation::Import => self::decideImport($facts),
      Operation::Provision => self::decideProvision($facts),
      Operation::Sanitize => self::decideSanitize($facts),
      Operation::Deploy => self::decideDeploy($facts),
      Operation::Purge => self::decidePurge($facts),
      Operation::Remove => self::decideRemove($facts),
      // What a person's own command does is unknown.
      Operation::Execute => Decision::run($facts->remote instanceof Reach ? Level::Confirm : Level::None),
      Operation::Write => Decision::run(Level::Confirm),
    };
  }

  /**
   * Checks the environment after '@'.
   *
   * @param \DrevOps\VortexTooling\Decision\Facts $facts
   *   The facts.
   *
   * @return \DrevOps\VortexTooling\Decision\Decision|null
   *   The decision, or NULL if the environment can be used.
   */
  protected static function checkRemote(Facts $facts): ?Decision {
    if (!$facts->remote instanceof Reach) {
      return NULL;
    }

    if (in_array($facts->operation, [Operation::Deploy, Operation::Remove, Operation::Write], TRUE)) {
      return Decision::refuse(Reason::NotAtEnvironment);
    }

    return $facts->remote === Reach::Missing ? Decision::ask(Reason::DeployFirst) : self::checkReach($facts->remote);
  }

  /**
   * Checks that a place can be used.
   *
   * @param \DrevOps\VortexTooling\Decision\Reach $reach
   *   How the place is reached.
   *
   * @return \DrevOps\VortexTooling\Decision\Decision|null
   *   The decision, or NULL if the place can be used.
   */
  protected static function checkReach(Reach $reach): ?Decision {
    return match ($reach) {
      Reach::Available => NULL,
      Reach::Ambiguous => Decision::ask(Reason::ChooseEnvironment),
      Reach::Denied => Decision::refuse(Reason::NoAccess),
      Reach::Missing => Decision::refuse(Reason::NoSuchPlace),
      Reach::NotConfigured => Decision::refuse(Reason::NotConfigured),
    };
  }

  /**
   * Checks that database images can be used where the command does its work.
   *
   * @param \DrevOps\VortexTooling\Decision\Facts $facts
   *   The facts.
   *
   * @return \DrevOps\VortexTooling\Decision\Decision|null
   *   The decision, or NULL if images can be used.
   */
  protected static function checkImages(Facts $facts): ?Decision {
    return match (TRUE) {
      $facts->location->isHosting() => Decision::refuse(Reason::ImageNotOnHosting),
      !$facts->hasDocker => Decision::refuse(Reason::RunOnHost),
      default => NULL,
    };
  }

  /**
   * Checks that there is a copy with the right mark.
   *
   * @param \DrevOps\VortexTooling\Decision\Facts $facts
   *   The facts.
   * @param \DrevOps\VortexTooling\Decision\Mark $mark
   *   The mark that was asked for.
   *
   * @return \DrevOps\VortexTooling\Decision\Decision|null
   *   The decision, or NULL if the copy can be used.
   */
  protected static function checkCopy(Facts $facts, Mark $mark): ?Decision {
    return match ($facts->copy) {
      NULL => Decision::refuse(Reason::NoCopy),
      $mark => NULL,
      default => Decision::refuse(Reason::WrongMark),
    };
  }

  /**
   * Checks that data with a mark can be brought from the place.
   *
   * @param \DrevOps\VortexTooling\Decision\Facts $facts
   *   The facts.
   * @param \DrevOps\VortexTooling\Decision\Mark $mark
   *   The mark that was asked for.
   *
   * @return \DrevOps\VortexTooling\Decision\Decision|null
   *   The decision, or NULL if the data can be brought.
   */
  protected static function checkSource(Facts $facts, Mark $mark): ?Decision {
    if (!$facts->place instanceof PlaceType) {
      return Decision::refuse(Reason::NotConfigured);
    }

    $is_image = $facts->place === PlaceType::ImageDepot || $facts->place === PlaceType::ImageOrigin;

    if ($is_image && !$facts->dataset->isDatabase()) {
      return Decision::refuse(Reason::DatasetNotSupported);
    }

    $refusal = self::checkReach($facts->placeReach) ?? ($is_image ? self::checkImages($facts) : NULL);

    if ($refusal instanceof Decision) {
      return $refusal;
    }

    return match ($facts->place) {
      PlaceType::DumpDepot, PlaceType::ImageDepot => self::checkCopy($facts, $mark),
      PlaceType::ImageOrigin => $mark === Mark::Sanitized ? Decision::refuse(Reason::ImageNotSanitized) : NULL,
      // A database is sanitized in a spare database container.
      PlaceType::Origin => $mark === Mark::Sanitized && $facts->dataset->isDatabase() && !$facts->hasDocker ? Decision::refuse(Reason::SanitizeNeedsDocker) : NULL,
      PlaceType::Production, PlaceType::Environment => NULL,
    };
  }

  /**
   * Decides about a pull.
   *
   * @param \DrevOps\VortexTooling\Decision\Facts $facts
   *   The facts.
   *
   * @return \DrevOps\VortexTooling\Decision\Decision
   *   The decision.
   */
  protected static function decidePull(Facts $facts): Decision {
    if (!$facts->dataset->isDatabase()) {
      return self::decidePullFiles($facts);
    }

    $is_usual_image = $facts->place === PlaceType::ImageDepot && !$facts->isPlaceNamed && $facts->placeReach !== Reach::NotConfigured;

    // The keys of the image depot do not matter here, because it is not read.
    if ($is_usual_image && $facts->location->isHosting()) {
      return self::correctToDump($facts);
    }

    $refusal = self::checkSource($facts, $facts->mark);

    if ($refusal instanceof Decision) {
      return $refusal;
    }

    $is_environment = $facts->place === PlaceType::Production || $facts->place === PlaceType::Environment;

    if ($is_environment && $facts->hosting === Hosting::Acquia && $facts->location->isHosting()) {
      return Decision::refuse(Reason::UseProvision);
    }

    return $facts->isCopyTooOld ? Decision::refuse(Reason::CopyTooOld) : Decision::run(Level::None, $facts->mark);
  }

  /**
   * Corrects a pull of an image to a pull from the dump depot.
   *
   * @param \DrevOps\VortexTooling\Decision\Facts $facts
   *   The facts.
   *
   * @return \DrevOps\VortexTooling\Decision\Decision
   *   The decision. A correction never brings real data.
   */
  protected static function correctToDump(Facts $facts): Decision {
    if (!$facts->hasDumpDepot || $facts->mark === Mark::Raw) {
      return Decision::refuse(Reason::ImageNotOnHosting);
    }

    return self::checkCopy($facts, $facts->mark) ?? ($facts->isCopyTooOld ? Decision::refuse(Reason::CopyTooOld) : Decision::correct(Reason::DumpInsteadOfImage, $facts->mark));
  }

  /**
   * Decides about a pull of files, which changes the site at once.
   *
   * @param \DrevOps\VortexTooling\Decision\Facts $facts
   *   The facts.
   *
   * @return \DrevOps\VortexTooling\Decision\Decision
   *   The decision.
   */
  protected static function decidePullFiles(Facts $facts): Decision {
    $refusal = self::checkSource($facts, $facts->mark);

    if ($refusal instanceof Decision) {
      return $refusal;
    }

    if ($facts->isCopyTooOld) {
      return Decision::refuse(Reason::CopyTooOld);
    }

    if ($facts->isProtected()) {
      return $facts->isPlaceNamed ? Decision::run(Level::Strict, $facts->mark) : Decision::refuse(Reason::PlaceNotNamed);
    }

    return Decision::run($facts->remote instanceof Reach ? Level::Confirm : Level::None, $facts->mark);
  }

  /**
   * Decides about a push to 1 depot.
   *
   * @param \DrevOps\VortexTooling\Decision\Facts $facts
   *   The facts.
   *
   * @return \DrevOps\VortexTooling\Decision\Decision
   *   The decision.
   */
  protected static function decidePush(Facts $facts): Decision {
    $is_image = $facts->place === PlaceType::ImageDepot;

    if ($facts->place !== PlaceType::DumpDepot && !$is_image) {
      return Decision::refuse(Reason::NotADepot);
    }

    if ($is_image && !$facts->dataset->isDatabase()) {
      return Decision::refuse(Reason::DatasetNotSupported);
    }

    $refusal = self::checkReach($facts->placeReach) ?? ($is_image ? self::checkImages($facts) : NULL);

    if ($refusal instanceof Decision) {
      return $refusal;
    }

    // Files are sanitized while they are sent, unless a copy is named.
    if (!$facts->dataset->isDatabase() && !$facts->isCopyNamed) {
      return $facts->hasData ? Decision::run(Level::Confirm, $facts->mark) : Decision::refuse(Reason::NoData);
    }

    if ($facts->dataset->isDatabase() && $facts->copy instanceof Mark && $is_image !== ($facts->form === Form::Image)) {
      return Decision::refuse(Reason::WrongForm);
    }

    return self::checkCopy($facts, $facts->mark) ?? Decision::run(Level::Confirm, $facts->mark);
  }

  /**
   * Decides about an export.
   *
   * @param \DrevOps\VortexTooling\Decision\Facts $facts
   *   The facts.
   *
   * @return \DrevOps\VortexTooling\Decision\Decision
   *   The decision.
   */
  protected static function decideExport(Facts $facts): Decision {
    if (!$facts->hasData) {
      return Decision::refuse(Reason::NoData);
    }

    if (!$facts->dataset->isDatabase() || $facts->form === Form::Dump) {
      return Decision::run(Level::None, $facts->mark);
    }

    if ($facts->location->isHosting()) {
      return match (TRUE) {
        // Hosting always exports a dump, whatever the storage setting says.
        !$facts->isFormNamed => Decision::run(Level::None, $facts->mark),
        $facts->mark === Mark::Raw => Decision::refuse(Reason::ImageNotOnHosting),
        default => Decision::correct(Reason::DumpInsteadOfImage, $facts->mark),
      };
    }

    $refusal = self::checkImages($facts);

    if ($refusal instanceof Decision) {
      return $refusal;
    }

    // An image holds the database as it is. Without a mark it counts as raw.
    return ($facts->copy ?? Mark::Raw) === $facts->mark ? Decision::run(Level::None, $facts->mark) : Decision::refuse(Reason::WrongMark);
  }

  /**
   * Decides about an import.
   *
   * @param \DrevOps\VortexTooling\Decision\Facts $facts
   *   The facts.
   *
   * @return \DrevOps\VortexTooling\Decision\Decision
   *   The decision.
   */
  protected static function decideImport(Facts $facts): Decision {
    if (!$facts->dataset->isDatabase()) {
      return Decision::refuse(Reason::DatasetNotSupported);
    }

    if ($facts->location === Location::Production && !$facts->dataset->getUnnumbered() instanceof Dataset && $facts->mark === Mark::Sanitized) {
      return Decision::refuse(Reason::NotOnProduction);
    }

    $refusal = $facts->form === Form::Image ? self::checkImages($facts) : NULL;

    if ($refusal instanceof Decision) {
      return $refusal;
    }

    if (!$facts->copy instanceof Mark) {
      return Decision::refuse(Reason::NoCopy);
    }

    if ($facts->isProtected() && !$facts->isCopyNamed) {
      return Decision::refuse(Reason::CopyNotNamed);
    }

    return Decision::run($facts->isProtected() ? Level::Strict : Level::Confirm, $facts->mark === Mark::Sanitized ? Mark::Sanitized : $facts->copy);
  }

  /**
   * Decides about provisioning.
   *
   * @param \DrevOps\VortexTooling\Decision\Facts $facts
   *   The facts.
   *
   * @return \DrevOps\VortexTooling\Decision\Decision
   *   The decision.
   */
  protected static function decideProvision(Facts $facts): Decision {
    if ($facts->dataset !== Dataset::Db) {
      return Decision::refuse(Reason::DatasetNotSupported);
    }

    if ($facts->place instanceof PlaceType) {
      return self::decideProvisionFrom($facts);
    }

    if ($facts->isProfile) {
      return Decision::run(Level::Confirm);
    }

    // Production and Acquia never run a database image.
    $can_run_image = !$facts->location->isHosting() || ($facts->location === Location::Hosting && $facts->hosting !== Hosting::Acquia);

    if ($facts->form === Form::Image && $can_run_image) {
      return self::decideProvisionImage($facts);
    }

    if ($facts->hasData && $facts->override !== Override::On) {
      return Decision::run(Level::Confirm);
    }

    if (!$facts->copy instanceof Mark) {
      return $facts->hasFallback ? Decision::run(Level::Confirm) : Decision::refuse(Reason::NoCopy);
    }

    return self::loadCopy($facts, $facts->copy);
  }

  /**
   * Decides about provisioning from a named place.
   *
   * @param \DrevOps\VortexTooling\Decision\Facts $facts
   *   The facts.
   *
   * @return \DrevOps\VortexTooling\Decision\Decision
   *   The decision.
   */
  protected static function decideProvisionFrom(Facts $facts): Decision {
    if ($facts->override === Override::Keep) {
      return Decision::refuse(Reason::ConflictingOptions);
    }

    if ($facts->isProtected()) {
      return Decision::refuse(Reason::ProductionHasSite);
    }

    // '--raw' also asks for a raw pull. The setting only skips sanitizing.
    $mark = $facts->isMarkNamed ? $facts->mark : $facts->pullMark;

    return self::checkSource($facts, $mark) ?? ($facts->isCopyTooOld ? Decision::refuse(Reason::CopyTooOld) : self::loadCopy($facts, $mark));
  }

  /**
   * Decides about provisioning a site that runs on a database image.
   *
   * @param \DrevOps\VortexTooling\Decision\Facts $facts
   *   The facts.
   *
   * @return \DrevOps\VortexTooling\Decision\Decision
   *   The decision.
   */
  protected static function decideProvisionImage(Facts $facts): Decision {
    if ($facts->location === Location::Local) {
      if ($facts->hasData && $facts->override === Override::Keep) {
        return Decision::run(Level::Confirm);
      }

      $refusal = self::checkImages($facts);

      if ($refusal instanceof Decision) {
        return $refusal;
      }

      if (!$facts->copy instanceof Mark) {
        return Decision::refuse(Reason::NoCopy);
      }
    }

    // Elsewhere the container already runs the image. Without a mark, the
    // image counts as raw.
    return self::loadCopy($facts, $facts->copy ?? Mark::Raw);
  }

  /**
   * Decides about loading a copy and sanitizing it when it is raw.
   *
   * @param \DrevOps\VortexTooling\Decision\Facts $facts
   *   The facts.
   * @param \DrevOps\VortexTooling\Decision\Mark $copy
   *   The mark of the copy.
   *
   * @return \DrevOps\VortexTooling\Decision\Decision
   *   The decision.
   */
  protected static function loadCopy(Facts $facts, Mark $copy): Decision {
    if ($facts->isMarkNamed && $facts->mark !== $copy && $facts->mark === Mark::Raw) {
      return Decision::refuse(Reason::WrongMark);
    }

    $is_sanitized = $facts->mark === Mark::Sanitized && $facts->location !== Location::Production;

    return Decision::run(Level::Confirm, $is_sanitized ? Mark::Sanitized : $copy);
  }

  /**
   * Decides about sanitizing the site's own data in place.
   *
   * @param \DrevOps\VortexTooling\Decision\Facts $facts
   *   The facts.
   *
   * @return \DrevOps\VortexTooling\Decision\Decision
   *   The decision.
   */
  protected static function decideSanitize(Facts $facts): Decision {
    return match (TRUE) {
      $facts->dataset->getUnnumbered() instanceof Dataset => Decision::refuse(Reason::DatasetNotSupported),
      $facts->location === Location::Production => Decision::refuse(Reason::NotOnProduction),
      !$facts->hasData => Decision::refuse(Reason::NoData),
      default => Decision::run(Level::Confirm, Mark::Sanitized),
    };
  }

  /**
   * Decides about a deployment.
   *
   * @param \DrevOps\VortexTooling\Decision\Facts $facts
   *   The facts.
   *
   * @return \DrevOps\VortexTooling\Decision\Decision
   *   The decision.
   */
  protected static function decideDeploy(Facts $facts): Decision {
    if (!$facts->place instanceof PlaceType) {
      return Decision::run(Level::Confirm);
    }

    return match (TRUE) {
      $facts->hosting === Hosting::None => Decision::refuse(Reason::NotConfigured),
      $facts->place !== PlaceType::Production && $facts->place !== PlaceType::Environment => Decision::refuse(Reason::NoSuchPlace),
      $facts->hosting === Hosting::Lagoon => $facts->isOtherEnvironment ? Decision::refuse(Reason::OtherEnvironment) : Decision::run(Level::Confirm),
      default => self::checkReach($facts->placeReach) ?? Decision::run(Level::Confirm),
    };
  }

  /**
   * Decides about clearing the caches of an environment.
   *
   * @param \DrevOps\VortexTooling\Decision\Facts $facts
   *   The facts.
   *
   * @return \DrevOps\VortexTooling\Decision\Decision
   *   The decision.
   */
  protected static function decidePurge(Facts $facts): Decision {
    if ($facts->hosting !== Hosting::Acquia) {
      return Decision::refuse(Reason::HostingNotSupported);
    }

    return self::checkReach($facts->placeReach) ?? Decision::run(Level::Confirm);
  }

  /**
   * Decides about removing an environment.
   *
   * @param \DrevOps\VortexTooling\Decision\Facts $facts
   *   The facts.
   *
   * @return \DrevOps\VortexTooling\Decision\Decision
   *   The decision.
   */
  protected static function decideRemove(Facts $facts): Decision {
    return match (TRUE) {
      $facts->hosting !== Hosting::Lagoon => Decision::refuse(Reason::HostingNotSupported),
      $facts->place === PlaceType::Production => Decision::refuse(Reason::ProductionNotRemoved),
      $facts->place === PlaceType::Environment => Decision::run(Level::Confirm),
      default => Decision::refuse(Reason::NoSuchPlace),
    };
  }

}
