<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Schema;

use DrevOps\VortexInstaller\Prompts\Handlers\HandlerInterface;
use DrevOps\VortexInstaller\Prompts\PromptException;
use DrevOps\VortexInstaller\Prompts\PromptManager;
use DrevOps\VortexInstaller\Utils\Config;
use DrevOps\VortexInstaller\Utils\Tui;
use Symfony\Component\Console\Output\NullOutput;

/**
 * Resolves the answers of a non-interactive installation without installing.
 */
class AnswersResolver {

  /**
   * Constructor.
   *
   * @param \DrevOps\VortexInstaller\Utils\Config $config
   *   The installer config.
   */
  public function __construct(
    protected Config $config,
  ) {
  }

  /**
   * Resolve every answer from the given ones, the project and the defaults.
   *
   * @param array<string, mixed> $given
   *   The given answers, keyed by prompt ID.
   *
   * @return array{valid: bool, errors: array<int, array{prompt: string|null, message: string}>, warnings: array<int, array{prompt: string, message: string}>, resolved: array<string, mixed>, origins: array<string, string>}
   *   The validation result. 'resolved' and 'origins' are keyed by prompt ID,
   *   and are empty when the answers are not valid.
   */
  public function resolve(array $given): array {
    Tui::init(new NullOutput(), FALSE);

    $validator = new SchemaValidator($this->createManager([])->getHandlers());
    $errors = $validator->validate($given)['errors'];

    if ($errors !== []) {
      return $this->result($errors);
    }

    $manager = $this->createManager($given);

    try {
      $manager->runPrompts();
    }
    catch (PromptException $exception) {
      return $this->result([['prompt' => $exception->prompt, 'message' => $exception->getMessage()]]);
    }

    $answers = $manager->getAnswers();
    $handlers = array_intersect_key($manager->getHandlers(), $answers);
    $origins = array_map(fn(HandlerInterface $handler): string => $handler->origin($answers), $handlers);
    // Keep both maps in the order of the prompts.
    $origins = array_replace($answers, $origins);

    return $this->result([], $this->collectWarnings($validator, $given, $answers, $origins), $answers, $origins);
  }

  /**
   * Create a prompt manager that answers its prompts without asking.
   *
   * @param array<string, mixed> $given
   *   The given answers, keyed by prompt ID.
   *
   * @return \DrevOps\VortexInstaller\Prompts\PromptManager
   *   The prompt manager.
   */
  protected function createManager(array $given): PromptManager {
    $config = clone $this->config;
    $config->set(Config::NO_INTERACTION, TRUE, TRUE);
    $config->set(Config::PROMPTS, $given, TRUE);

    return new PromptManager($config);
  }

  /**
   * Collect a warning for each given answer that the installation ignores.
   *
   * @param \DrevOps\VortexInstaller\Schema\SchemaValidator $validator
   *   The validator.
   * @param array<string, mixed> $given
   *   The given answers.
   * @param array<string, mixed> $answers
   *   The resolved answers.
   * @param array<string, string> $origins
   *   The origins of the resolved answers.
   *
   * @return array<int, array{prompt: string, message: string}>
   *   The warnings.
   */
  protected function collectWarnings(SchemaValidator $validator, array $given, array $answers, array $origins): array {
    // A dependency can be met by an answer that was not given.
    $unmet = array_column($validator->validate($answers + $given)['warnings'], 'message', 'prompt');
    $warnings = [];

    foreach ($given as $id => $value) {
      if (!array_key_exists($id, $answers)) {
        $message = $unmet[$id] ?? 'Value will be ignored: the prompt does not apply to this project.';
        $warnings[] = ['prompt' => $id, 'message' => $message];
      }
      elseif ($origins[$id] !== HandlerInterface::ORIGIN_GIVEN && $answers[$id] !== $value) {
        $message = sprintf('Value will be ignored: the installation uses %s (%s).', json_encode($answers[$id], JSON_UNESCAPED_SLASHES), $origins[$id]);
        $warnings[] = ['prompt' => $id, 'message' => $message];
      }
    }

    return $warnings;
  }

  /**
   * Build the validation result.
   *
   * @param array<int, array{prompt: string|null, message: string}> $errors
   *   The errors.
   * @param array<int, array{prompt: string, message: string}> $warnings
   *   The warnings.
   * @param array<string, mixed> $resolved
   *   The resolved answers.
   * @param array<string, string> $origins
   *   The origins of the resolved answers.
   *
   * @return array{valid: bool, errors: array<int, array{prompt: string|null, message: string}>, warnings: array<int, array{prompt: string, message: string}>, resolved: array<string, mixed>, origins: array<string, string>}
   *   The validation result.
   */
  protected function result(array $errors, array $warnings = [], array $resolved = [], array $origins = []): array {
    return [
      'valid' => $errors === [],
      'errors' => $errors,
      'warnings' => $warnings,
      'resolved' => $resolved,
      'origins' => $origins,
    ];
  }

}
