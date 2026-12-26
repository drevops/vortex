<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Decision;

use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Decision\Decider;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Level;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Mark;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Decision\Outcome;
use DrevOps\VortexTooling\Decision\Override;
use DrevOps\VortexTooling\Decision\PlaceType;
use DrevOps\VortexTooling\Decision\Reach;
use DrevOps\VortexTooling\Decision\Reason;
use DrevOps\VortexTooling\Tests\Traits\DecisionTableTrait;
use DrevOps\VortexTooling\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the decision step against its truth table.
 */
#[CoversClass(Decider::class)]
#[CoversClass(Decision::class)]
#[CoversClass(Facts::class)]
#[CoversClass(Reason::class)]
#[Group('cli')]
class DeciderTest extends UnitTestCase {

  use DecisionTableTrait;

  /**
   * Tests every combination of a section against the section's rows.
   *
   * The same pass checks the rules that hold for every row, so the rules see
   * every combination that the table covers.
   */
  #[DataProvider('dataProviderTable')]
  public function testTable(string $title): void {
    ['facts' => $facts, 'rows' => $rows] = self::loadTable()[$title];

    $values = self::listValues();
    $covered = self::parseConditions($facts);
    $conditions = array_map(self::parseConditions(...), array_keys($rows));
    $expected = array_values($rows);
    $examples = [];

    foreach (self::combine($covered) as $combination) {
      $row = self::findRow($combination, $conditions);

      if ($row === NULL) {
        $this->fail('No row of the table covers: ' . self::formatCombination($combination));
      }

      $case = self::createFacts($combination, $values);
      $decision = Decider::decide($case);
      $actual = self::formatDecision($decision);

      if ($actual !== $expected[$row]) {
        $this->assertSame($expected[$row], $actual, self::formatCombination($combination));
      }

      $broken = self::findBrokenRule($case, $decision);

      if ($broken !== NULL) {
        $this->fail(sprintf('%s Broken by: %s', $broken, self::formatCombination($combination)));
      }

      $examples[$row] ??= $combination;
    }

    $this->assertSame([], array_diff_key(array_keys($rows), $examples), 'Every row is used.');

    // A fact that the section does not name must not change a decision.
    foreach ($examples as $row => $combination) {
      foreach (array_diff_key($values, $covered) as $name => $words) {
        foreach (array_keys($words) as $word) {
          $changed = [$name => (string) $word] + $combination;
          $this->assertSame($expected[$row], self::formatDecision(Decider::decide(self::createFacts($changed, $values))), self::formatCombination($changed));
        }
      }
    }
  }

  public static function dataProviderTable(): array {
    $titles = array_keys(self::loadTable());

    return array_combine($titles, array_map(static fn(string $title): array => [$title], $titles));
  }

  public function testSectionsCoverEveryCommand(): void {
    $values = self::listValues();
    $sections = array_map(static fn(array $section): array => self::parseConditions($section['facts']), self::loadTable());

    foreach (self::combine(array_intersect_key($values, array_flip(['operation', 'dataset', 'remote', 'place']))) as $combination) {
      $matches = array_filter($sections, static fn(array $section): bool => self::findRow($combination, [array_intersect_key($section, $combination)]) !== NULL);

      $this->assertCount(1, $matches, self::formatCombination($combination));
    }

    // Only the facts above may be limited to some of their values.
    foreach ($sections as $title => $section) {
      foreach (array_diff_key($section, array_flip(['operation', 'dataset', 'remote', 'place'])) as $name => $words) {
        $this->assertCount(count($values[$name]), $words, sprintf('"%s" in "%s"', $name, $title));
      }
    }
  }

  #[DataProvider('dataProviderRulesFindBrokenDecision')]
  public function testRulesFindBrokenDecision(Facts $facts, Decision $decision, string $expected): void {
    $this->assertSame($expected, self::findBrokenRule($facts, $decision));
  }

  public static function dataProviderRulesFindBrokenDecision(): array {
    $run = static fn(?Mark $data = NULL, Level $level = Level::Confirm): Decision => Decision::run($level, $data);

    return [
      'real data that nobody asked for' => [new Facts(Operation::Pull, place: PlaceType::DumpDepot, copy: Mark::Raw), $run(Mark::Raw), 'Real data only comes when it is asked for.'],
      '--raw gives sanitized data' => [new Facts(Operation::Pull, place: PlaceType::DumpDepot, mark: Mark::Raw, isMarkNamed: TRUE), $run(Mark::Sanitized), '--raw never quietly gives sanitized data.'],
      'Production without access' => [new Facts(Operation::Pull, place: PlaceType::Production, placeReach: Reach::Denied), $run(Mark::Sanitized), 'Nothing comes from or goes to a place without access to it.'],
      'depot without keys' => [new Facts(Operation::Push, place: PlaceType::DumpDepot, placeReach: Reach::Denied), $run(Mark::Sanitized), 'Nothing comes from or goes to a place without access to it.'],
      "Production's database" => [new Facts(Operation::Import, Location::Production, copy: Mark::Sanitized, hasData: TRUE), $run(Mark::Sanitized), "Production's data is only replaced by a person who types its name, or by the project's setting."],
      "Production's files" => [new Facts(Operation::Pull, Location::Production, dataset: Dataset::Files, place: PlaceType::DumpDepot, hasData: TRUE), $run(Mark::Sanitized), "Production's data is only replaced by a person who types its name, or by the project's setting."],
      'provision Production' => [new Facts(Operation::Provision, Location::Production, copy: Mark::Sanitized, hasData: TRUE), $run(Mark::Sanitized), "Production's data is only replaced by a person who types its name, or by the project's setting."],
      'deploy without asking' => [new Facts(Operation::Deploy), $run(level: Level::None), 'Nothing is deployed without asking.'],
      'remove Production' => [new Facts(Operation::Remove, place: PlaceType::Production), $run(), 'Production is never removed.'],
      'correct into a deployment' => [new Facts(Operation::Deploy), Decision::correct(Reason::DumpInsteadOfImage, Mark::Sanitized), 'A command is only corrected into a form that is just as safe.'],
      'correct into real data' => [new Facts(Operation::Pull, place: PlaceType::ImageDepot, mark: Mark::Raw), Decision::correct(Reason::DumpInsteadOfImage, Mark::Raw), 'A command is only corrected into a form that is just as safe.'],
      'correct into replacing a database' => [new Facts(Operation::Import, copy: Mark::Sanitized), Decision::correct(Reason::DumpInsteadOfImage, Mark::Sanitized), 'A command is only corrected into a form that is just as safe.'],
    ];
  }

  public function testReasonsHaveMessages(): void {
    foreach (Reason::cases() as $reason) {
      $this->assertStringEndsWith('.', $reason->message());
    }
  }

  /**
   * Finds the first row whose conditions a combination meets.
   *
   * @param array<string, string> $combination
   *   The word of each fact, keyed by fact.
   * @param list<array<string, array<string, mixed>>> $conditions
   *   The conditions of each row.
   *
   * @return int|null
   *   The index of the row, or NULL if there is none.
   */
  protected static function findRow(array $combination, array $conditions): ?int {
    foreach ($conditions as $index => $row) {
      foreach ($row as $name => $words) {
        if (!array_key_exists($combination[$name], $words)) {
          continue 2;
        }
      }

      return $index;
    }

    return NULL;
  }

  /**
   * Checks the rules that hold for every combination of facts.
   *
   * @param \DrevOps\VortexTooling\Decision\Facts $facts
   *   The facts.
   * @param \DrevOps\VortexTooling\Decision\Decision $decision
   *   The decision.
   *
   * @return string|null
   *   The rule that is broken, or NULL if there is none.
   */
  protected static function findBrokenRule(Facts $facts, Decision $decision): ?string {
    if ($decision->outcome === Outcome::Ask || $decision->outcome === Outcome::Refuse) {
      return NULL;
    }

    $operation = $facts->operation;

    // An import loads a copy as it is, and Production's own site is never
    // sanitized, so both follow the copy.
    $follows_copy = $operation === Operation::Import || ($operation === Operation::Provision && $facts->location === Location::Production && !$facts->place instanceof PlaceType);
    $is_asked = $facts->mark === Mark::Raw || ($operation === Operation::Provision && $facts->place instanceof PlaceType && $facts->pullMark === Mark::Raw) || ($follows_copy && $facts->copy === Mark::Raw);

    // The setting of 'provision' only skips sanitizing, but its option needs
    // real data.
    $is_raw_needed = $facts->mark === Mark::Raw && (in_array($operation, [Operation::Pull, Operation::Push, Operation::Export], TRUE) || ($operation === Operation::Provision && $facts->isMarkNamed));

    // The image depot is not read when the dump depot is used instead.
    $is_place_used = $facts->place instanceof PlaceType && $decision->outcome === Outcome::Run && in_array($operation, [Operation::Pull, Operation::Push, Operation::Provision], TRUE);

    $is_replacing = match ($operation) {
      Operation::Import, Operation::Sanitize => TRUE,
      Operation::Pull => !$facts->dataset->isDatabase(),
      Operation::Provision => $facts->place instanceof PlaceType || $decision->data instanceof Mark,
      default => FALSE,
    };

    $is_production_replaced = $is_replacing && $facts->location === Location::Production && $facts->hasData && in_array($facts->dataset, [Dataset::Db, Dataset::Files], TRUE);
    $is_allowed_by_project = $operation === Operation::Provision && !$facts->place instanceof PlaceType && $facts->override === Override::On;

    return match (TRUE) {
      $decision->outcome === Outcome::Correct && ($is_replacing || $decision->data === Mark::Raw || $operation === Operation::Deploy) => 'A command is only corrected into a form that is just as safe.',
      $decision->data === Mark::Raw && !$is_asked => 'Real data only comes when it is asked for.',
      $decision->data === Mark::Sanitized && $is_raw_needed => '--raw never quietly gives sanitized data.',
      $is_place_used && $facts->placeReach !== Reach::Available => 'Nothing comes from or goes to a place without access to it.',
      $is_production_replaced && $decision->level !== Level::Strict && !$is_allowed_by_project => "Production's data is only replaced by a person who types its name, or by the project's setting.",
      $operation === Operation::Deploy && $decision->level !== Level::Confirm => 'Nothing is deployed without asking.',
      $operation === Operation::Remove && $facts->place === PlaceType::Production => 'Production is never removed.',
      default => NULL,
    };
  }

}
