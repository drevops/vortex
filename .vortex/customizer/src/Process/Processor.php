<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Process;

use DrevOps\PhpTui\Answers\Answers;
use DrevOps\PhpTui\Handler\HandlerRegistry;
use DrevOps\VortexCustomizer\Form\VortexForm;
use DrevOps\VortexCustomizer\Prompts\Handlers\CiProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\HandlerInterface;
use DrevOps\VortexCustomizer\Prompts\Handlers\HostingProvider;
use DrevOps\VortexCustomizer\Utils\Config;

/**
 * Applies collected answers by running handlers in a fixed order.
 *
 * Every handler runs, not only the ones whose question was shown: a question
 * hidden by a condition still leaves its handler to act on the answer set as a
 * whole. Order is the customizer's concern rather than the form's - specific
 * string replacements must run before the generic ones they overlap with - so
 * it comes from the weight map and not from the order questions appear in.
 *
 * @package DrevOps\VortexCustomizer\Process
 */
class Processor {

  /**
   * The handlers contributing guidance once the files are in place.
   */
  protected const array POST_INSTALL = [HostingProvider::class, CiProvider::class];

  /**
   * Apply the collected answers to the project directory.
   *
   * @param \DrevOps\PhpTui\Answers\Answers $answers
   *   The self-describing answer set.
   * @param \DrevOps\PhpTui\Handler\HandlerRegistry $handlers
   *   The handler registry resolving a question id to its handler class.
   * @param \DrevOps\VortexCustomizer\Utils\Config $config
   *   The customizer configuration the handlers operate on.
   * @param array<int,array{id:string,weight:int}> $processors
   *   The question-less processors that always run, each an id and a weight.
   * @param array<string,int> $weights
   *   The processing weight of each question id; lower processes earlier.
   *
   * @throws \RuntimeException
   *   When an id has no handler behind it.
   */
  public function apply(Answers $answers, HandlerRegistry $handlers, Config $config, array $processors, array $weights): void {
    $items = $weights;

    foreach ($processors as $processor) {
      $items[$processor['id']] = $processor['weight'];
    }

    asort($items);

    $responses = $this->responses($answers, $weights);

    foreach (array_keys($items) as $id) {
      $handler = VortexForm::handler($handlers, $config, (string) $id)->setResponses($responses);

      // A question the form never asked has no answer to act on, so its
      // handler sits out - the questions it depends on already removed
      // whatever it would have removed.
      if (array_key_exists($id, $weights) && !$handler->shouldRun($responses)) {
        continue;
      }

      $handler->process();
    }
  }

  /**
   * The answer set every handler sees, including the questions never asked.
   *
   * A question hidden by a condition is not collected, but a handler still
   * reads it - and reads it expecting a value, not a missing key. Every
   * question is present, with the ones never asked holding NULL.
   *
   * @param \DrevOps\PhpTui\Answers\Answers $answers
   *   The collected answers.
   * @param array<string,int> $weights
   *   The processing weight of each question id; its keys are every question.
   *
   * @return array<string,mixed>
   *   The answers, keyed by every question id.
   */
  public function responses(Answers $answers, array $weights): array {
    return array_replace(array_fill_keys(array_keys($weights), NULL), $answers->values);
  }

  /**
   * Collect the guidance handlers offer once the files are in place.
   *
   * @param \DrevOps\PhpTui\Answers\Answers $answers
   *   The self-describing answer set.
   * @param \DrevOps\VortexCustomizer\Utils\Config $config
   *   The customizer configuration the handlers operate on.
   *
   * @return string
   *   The concatenated messages; empty when no handler has anything to say.
   */
  public function postInstall(Answers $answers, Config $config): string {
    $messages = '';

    foreach (static::POST_INSTALL as $class) {
      $handler = new $class($config);

      if (!$handler instanceof HandlerInterface) {
        // @codeCoverageIgnoreStart
        continue;
        // @codeCoverageIgnoreEnd
      }

      $handler->setResponses($answers->values);
      $messages .= (string) $handler->postInstall();
    }

    return $messages;
  }

}
