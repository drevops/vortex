<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Decision;

/**
 * Why a command is corrected, asks a question or is refused.
 */
enum Reason: string {

  // Corrections.
  case DumpInsteadOfImage = 'dump-instead-of-image';

  // Questions.
  case ChooseEnvironment = 'choose-environment';
  case DeployFirst = 'deploy-first';

  // Refusals.
  case ConflictingOptions = 'conflicting-options';
  case CopyNotNamed = 'copy-not-named';
  case CopyTooOld = 'copy-too-old';
  case DatasetNotSupported = 'dataset-not-supported';
  case HostingNotSupported = 'hosting-not-supported';
  case ImageNotOnHosting = 'image-not-on-hosting';
  case ImageNotSanitized = 'image-not-sanitized';
  case NoAccess = 'no-access';
  case NoCopy = 'no-copy';
  case NoData = 'no-data';
  case NoSuchPlace = 'no-such-place';
  case NotADepot = 'not-a-depot';
  case NotAtEnvironment = 'not-at-environment';
  case NotConfigured = 'not-configured';
  case NotOnProduction = 'not-on-production';
  case OtherEnvironment = 'other-environment';
  case PlaceNotNamed = 'place-not-named';
  case ProductionHasSite = 'production-has-site';
  case ProductionNotRemoved = 'production-not-removed';
  case RunOnHost = 'run-on-host';
  case SanitizeNeedsDocker = 'sanitize-needs-docker';
  case UseProvision = 'use-provision';
  case WrongForm = 'wrong-form';
  case WrongMark = 'wrong-mark';

  /**
   * Explains the reason to a person.
   *
   * @return string
   *   1 or 2 sentences. A command can print a message that names its settings
   *   instead.
   */
  public function message(): string {
    return match ($this) {
      self::DumpInsteadOfImage => 'Database images cannot be used there, so this will use a dump instead.',
      self::ChooseEnvironment => 'Several environments match that name. Name one of them.',
      self::DeployFirst => 'That environment does not exist yet. Deploy it first.',
      self::ConflictingOptions => 'The options --from and --keep-db cannot be used together.',
      self::CopyNotNamed => "Name the copy to replace Production's data with.",
      self::CopyTooOld => 'The newest copy is older than --max-age-hours allows.',
      self::DatasetNotSupported => 'This command does not work with that data.',
      self::HostingNotSupported => "This command does not work with the project's hosting.",
      self::ImageNotOnHosting => 'Hosting cannot use database images. Name a dump, or a depot that holds dumps.',
      self::ImageNotSanitized => 'An image from an origin cannot be sanitized. Use --raw to get the real data.',
      self::NoAccess => 'The login on this machine has no access to that place.',
      self::NoCopy => 'There is no copy to use.',
      self::NoData => 'The site has no data to use.',
      self::NoSuchPlace => 'The hosting has no such environment.',
      self::NotADepot => 'Data can only be pushed to a depot.',
      self::NotAtEnvironment => 'This command cannot run at another environment. Leave out the name after @.',
      self::NotConfigured => 'That place is not configured in this project.',
      self::NotOnProduction => "Production's data is never sanitized in place.",
      self::OtherEnvironment => 'On Lagoon a branch is its own environment, so --to cannot name a different one.',
      self::PlaceNotNamed => "Use --from to name the place to replace Production's files from.",
      self::ProductionHasSite => 'Production has a site already, so --from cannot be used there.',
      self::ProductionNotRemoved => 'The Production environment is never removed.',
      self::RunOnHost => 'Database images need Docker, which is not available here.',
      self::SanitizeNeedsDocker => 'Sanitizing a database from an origin needs Docker. Use --raw to get the real data.',
      self::UseProvision => "Acquia copies a database by replacing the one that is there. Use 'vortex provision' with --from instead.",
      self::WrongForm => 'The copy has a different form from what the depot holds.',
      self::WrongMark => 'The copy is not what was asked for: one is sanitized and the other is real data.',
    };
  }

}
