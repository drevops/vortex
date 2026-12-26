<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Remote;

/**
 * A command that another machine sends to an environment.
 *
 * Without an approval, the environment only reports what it would do.
 */
readonly class Request {

  /**
   * Constructs the request.
   *
   * @param string $command
   *   The command name, such as 'import db'.
   * @param array<string, mixed> $parameters
   *   Arguments keyed by name, and options keyed by name with 2 hyphens.
   * @param string $where
   *   The word that was typed after '@'.
   * @param bool $isDecorated
   *   Whether the output can have colors.
   * @param \DrevOps\VortexTooling\Remote\Approved|null $approved
   *   What a person approved, or NULL to only report.
   */
  public function __construct(
    public string $command,
    public array $parameters,
    public string $where,
    public bool $isDecorated = FALSE,
    public ?Approved $approved = NULL,
  ) {}

  /**
   * Decodes a request.
   *
   * @param string $json
   *   The line that encode() returned.
   *
   * @return self
   *   The request.
   */
  public static function decode(string $json): self {
    $data = json_decode($json, TRUE);

    if (!is_array($data) || !is_string($data['command'] ?? NULL) || !is_string($data['where'] ?? NULL) || !is_array($data['parameters'] ?? NULL)) {
      throw new \UnexpectedValueException('The standard input has no request. This command is for "vortex @environment", which sends one.');
    }

    $parameters = [];

    foreach ($data['parameters'] as $name => $value) {
      $parameters[(string) $name] = $value;
    }

    $approved = is_array($data['approved'] ?? NULL) ? Approved::fromArray($data['approved']) : NULL;

    return new self($data['command'], $parameters, $data['where'], ($data['decorated'] ?? FALSE) === TRUE, $approved);
  }

  /**
   * Creates a copy with an approval.
   *
   * @param \DrevOps\VortexTooling\Remote\Approved $approved
   *   What a person approved.
   *
   * @return self
   *   The copy.
   */
  public function withApproval(Approved $approved): self {
    return new self($this->command, $this->parameters, $this->where, $this->isDecorated, $approved);
  }

  /**
   * Encodes the request.
   *
   * @return string
   *   JSON in 1 line, with a line break at the end.
   */
  public function encode(): string {
    return json_encode([
      'command' => $this->command,
      'parameters' => $this->parameters,
      'where' => $this->where,
      'decorated' => $this->isDecorated,
      'approved' => $this->approved?->toArray(),
    ], JSON_THROW_ON_ERROR) . "\n";
  }

}
