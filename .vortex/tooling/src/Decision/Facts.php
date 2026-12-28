<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Decision;

use DrevOps\VortexTooling\Dataset;

/**
 * Everything that the decision about a command depends on.
 *
 * A command sets the facts that apply to it. The others keep their defaults
 * and do not change its decision.
 */
readonly class Facts {

  /**
   * Constructs the facts.
   *
   * @param \DrevOps\VortexTooling\Decision\Operation $operation
   *   What the command does.
   * @param \DrevOps\VortexTooling\Decision\Location $location
   *   Where the command does its work: the environment after '@', or here.
   * @param \DrevOps\VortexTooling\Decision\Reach|null $remote
   *   How the environment after '@' is reached, or NULL without one.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The data that the command works on.
   * @param \DrevOps\VortexTooling\Decision\Hosting $hosting
   *   The project's hosting provider.
   * @param \DrevOps\VortexTooling\Decision\PlaceType|null $place
   *   The place after '--from' or '--to', or the usual one. NULL when the
   *   command uses none.
   * @param \DrevOps\VortexTooling\Decision\Reach $placeReach
   *   How the place is reached. For a push, the depot's keys are needed.
   * @param bool $isPlaceNamed
   *   Whether the place was given on the command line.
   * @param bool $isOtherEnvironment
   *   Whether '--to' of a deployment names an environment that is not the
   *   branch's own.
   * @param \DrevOps\VortexTooling\Decision\Mark $mark
   *   What was asked for, on the command line or by a setting. An import with
   *   'Raw' loads the copy as it is.
   * @param bool $isMarkNamed
   *   Whether the mark was given on the command line.
   * @param \DrevOps\VortexTooling\Decision\Mark $pullMark
   *   What the pull setting asks for, when 'provision' pulls the data.
   * @param \DrevOps\VortexTooling\Decision\Mark|null $copy
   *   The mark of the copy that would be used, or NULL if there is none. An
   *   image export uses the mark that its database remembers.
   * @param bool $isCopyNamed
   *   Whether the copy was given on the command line.
   * @param bool $isCopyTooOld
   *   Whether the copy is older than a pull accepts.
   * @param \DrevOps\VortexTooling\Decision\Form $form
   *   The form of the copy that would be used or made.
   * @param bool $isFormNamed
   *   Whether the form was given on the command line.
   * @param bool $hasDocker
   *   Whether Docker can be used where the command does its work.
   * @param bool $hasDumpDepot
   *   Whether there is a dump depot whose keys are set.
   * @param bool $hasData
   *   Whether the site already has the database or the files.
   * @param \DrevOps\VortexTooling\Decision\Override $override
   *   What 'provision' does with an existing database.
   * @param bool $isProfile
   *   Whether 'provision' installs from a profile and not from a copy.
   * @param bool $hasFallback
   *   Whether 'provision' installs from a profile when there is no copy.
   * @param string $environment
   *   The real name of the environment that the command changes. It is used
   *   in the approval, and does not change the decision.
   */
  public function __construct(
    public Operation $operation,
    public Location $location = Location::Local,
    public ?Reach $remote = NULL,
    public Dataset $dataset = Dataset::Db,
    public Hosting $hosting = Hosting::None,
    public ?PlaceType $place = NULL,
    public Reach $placeReach = Reach::Available,
    public bool $isPlaceNamed = FALSE,
    public bool $isOtherEnvironment = FALSE,
    public Mark $mark = Mark::Sanitized,
    public bool $isMarkNamed = FALSE,
    public Mark $pullMark = Mark::Sanitized,
    public ?Mark $copy = NULL,
    public bool $isCopyNamed = FALSE,
    public bool $isCopyTooOld = FALSE,
    public Form $form = Form::Dump,
    public bool $isFormNamed = FALSE,
    public bool $hasDocker = FALSE,
    public bool $hasDumpDepot = FALSE,
    public bool $hasData = FALSE,
    public Override $override = Override::Off,
    public bool $isProfile = FALSE,
    public bool $hasFallback = FALSE,
    public string $environment = '',
  ) {}

  /**
   * Creates the facts from decoded JSON.
   *
   * @param array<mixed> $data
   *   The data that toArray() returned. A missing fact keeps its default.
   *
   * @return self
   *   The facts.
   */
  public static function fromArray(array $data): self {
    $arguments = [];

    foreach ((new \ReflectionMethod(self::class, '__construct'))->getParameters() as $parameter) {
      $name = $parameter->getName();
      $type = $parameter->getType();

      if (!array_key_exists($name, $data) || !$type instanceof \ReflectionNamedType) {
        continue;
      }

      $value = $data[$name];
      $enum = $type->getName();

      if (is_string($value) && is_subclass_of($enum, \BackedEnum::class)) {
        $value = $enum::tryFrom($value) ?? throw new \UnexpectedValueException(sprintf('The fact "%s" has an unknown value.', $name));
      }

      $arguments[$name] = $value;
    }

    try {
      // @phpstan-ignore argument.type
      return new self(...$arguments);
    }
    catch (\TypeError $error) {
      throw new \UnexpectedValueException('The facts are not complete, or one has the wrong type.', 0, $error);
    }
  }

  /**
   * Gets the facts to encode as JSON.
   *
   * @return array<string, bool|int|string|null>
   *   The values, keyed by name.
   */
  public function toArray(): array {
    // @phpstan-ignore return.type
    return array_map(static fn(mixed $value): mixed => $value instanceof \BackedEnum ? $value->value : $value, get_object_vars($this));
  }

  /**
   * Creates a copy for a command that was sent from another machine.
   *
   * @param \DrevOps\VortexTooling\Decision\Reach $remote
   *   How the environment after '@' is reached.
   *
   * @return self
   *   The copy.
   */
  public function withRemote(Reach $remote): self {
    return self::fromArray(['remote' => $remote->value] + $this->toArray());
  }

  /**
   * Creates a copy with another mark.
   *
   * @param \DrevOps\VortexTooling\Decision\Mark $mark
   *   What is asked for.
   *
   * @return self
   *   The copy.
   */
  public function withMark(Mark $mark): self {
    return self::fromArray(['mark' => $mark->value] + $this->toArray());
  }

  /**
   * Checks whether the site's existing data is Production's.
   *
   * The data of a site being migrated is not protected.
   *
   * @return bool
   *   TRUE if replacing the data needs the strictest approval.
   */
  public function isProtected(): bool {
    return $this->location === Location::Production && !$this->dataset->getUnnumbered() instanceof Dataset && $this->hasData;
  }

  /**
   * Checks whether the project's setting replaces Production's database.
   *
   * @return bool
   *   TRUE if 'provision' replaces it without a person who types its name.
   */
  public function isReplacingProtected(): bool {
    return $this->operation === Operation::Provision && $this->override === Override::On && $this->isProtected();
  }

}
