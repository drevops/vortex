<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Remote;

use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Level;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Mark;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Decision\Reach;
use DrevOps\VortexTooling\Remote\Approved;
use DrevOps\VortexTooling\Remote\Report;
use DrevOps\VortexTooling\Remote\Request;
use DrevOps\VortexTooling\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests what 2 machines send each other about a command.
 */
#[CoversClass(Approved::class)]
#[CoversClass(Facts::class)]
#[CoversClass(Report::class)]
#[CoversClass(Request::class)]
#[Group('cli')]
class RemoteTest extends UnitTestCase {

  public function testRequest(): void {
    $request = new Request('import db', ['form' => "it's.sql", '--max' => '3'], 'prod', TRUE);
    $approved = new Approved('vortex import db', "it's.sql", 'main (production)', Level::Strict);

    $this->assertEquals($request, Request::decode($request->encode()));
    $this->assertEquals($approved, Request::decode($request->withApproval($approved)->encode())->approved);
    $this->assertSame(1, substr_count($request->encode(), "\n"));
  }

  #[DataProvider('dataProviderBrokenRequest')]
  public function testBrokenRequest(string $json, string $expected): void {
    $this->expectException(\UnexpectedValueException::class);
    $this->expectExceptionMessage($expected);

    Request::decode($json);
  }

  public static function dataProviderBrokenRequest(): array {
    $request = '{"command": "import db", "where": "prod", "parameters": {}, "approved": %s}';

    return [
      'empty' => ['', 'The standard input has no request.'],
      'no parameters' => ['{"command": "import db", "where": "prod"}', 'The standard input has no request.'],
      'empty approval' => [sprintf($request, '{}'), 'The approval is not complete.'],
      'approval without a copy' => [sprintf($request, '{"command": "a", "environment": "b", "level": "none"}'), 'The approval is not complete.'],
      'approval with an unknown level' => [sprintf($request, '{"command": "a", "copy": "", "environment": "b", "level": "any"}'), 'The approval is not complete.'],
    ];
  }

  #[DataProvider('dataProviderDifferences')]
  public function testDifferences(Approved $actual, array $expected): void {
    $approved = new Approved('command', 'copy', 'main (production)', Level::Confirm);

    $this->assertSame($expected, $approved->findDifferences($actual));
  }

  public static function dataProviderDifferences(): array {
    return [
      'same' => [new Approved('command', 'copy', 'main (production)', Level::Confirm), []],
      'command' => [new Approved('other', 'copy', 'main (production)', Level::Confirm), ['command: the command line is not the one that was approved']],
      'copy' => [new Approved('command', '', 'main (production)', Level::Confirm), ['copy: approved "copy", but it is "" now']],
      'environment and level' => [
        new Approved('command', 'copy', 'main (stage)', Level::Strict),
        ['environment: approved "main (production)", but it is "main (stage)" now', 'level: approved "confirm", but it is "strict" now'],
      ],
    ];
  }

  public function testReport(): void {
    $facts = new Facts(Operation::Import, Location::Production, Reach::Available, Dataset::Db2, copy: Mark::Raw, isCopyNamed: TRUE, environment: 'prod');
    $report = new Report('main', 'production', [], $facts, 'vortex import db', 'a.sql', ['Copy' => 'a.sql'], [['load-db', 'Load it', 'the database']], 'prod');

    $this->assertEquals($report, Report::find("Welcome {\n{\"other\": 1}\n" . $report->encode() . "\nBye"));
    $this->assertNull(Report::find("Welcome\n{}"));
  }

  public function testReportWithControlCharacters(): void {
    $report = new Report('main', 'production', ["a\nb\e[2J"], NULL, "vortex\e[1A\r\u{9B}fake", '', ["La\ebel" => "x\ny"], [["a\e", 'b', 'c']], "pr\eod");
    $found = Report::find($report->encode());

    $this->assertInstanceOf(Report::class, $found);
    $this->assertSame(["a\nb [2J"], $found->problems);
    $this->assertSame("vortex\e[1A\r\u{9B}fake", $found->command, 'The approval needs the exact text.');
    $this->assertSame(['La bel' => 'x y'], $found->details);
    $this->assertSame([['a ', 'b', 'c']], $found->steps);
    $this->assertSame('pr od', $found->acquiaSource);
  }

  #[DataProvider('dataProviderBrokenFacts')]
  public function testBrokenFacts(array $data, string $expected): void {
    $this->expectException(\UnexpectedValueException::class);
    $this->expectExceptionMessage($expected);

    Facts::fromArray($data);
  }

  public static function dataProviderBrokenFacts(): array {
    return [
      'no operation' => [['location' => 'local'], 'The facts are not complete, or one has the wrong type.'],
      'unknown operation' => [['operation' => 'other'], 'The fact "operation" has an unknown value.'],
      'wrong type' => [['operation' => 'read', 'hasData' => []], 'The facts are not complete, or one has the wrong type.'],
    ];
  }

}
