<?php

declare(strict_types=1);

namespace Drupal\Tests\ys_newrelic\Unit;

use Drupal\Tests\UnitTestCase;
use Drupal\ys_newrelic\NewRelicBrowserTiming;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Tests for the New Relic agent wrapper.
 *
 * @package Drupal\ys_newrelic\Tests
 */
#[Group('YsNewrelic')]
class NewRelicBrowserTimingTest extends UnitTestCase {

  /**
   * Tests that every method is a no-op when the agent is not loaded.
   */
  public function testAgentNotLoaded(): void {
    if (extension_loaded('newrelic')) {
      $this->markTestSkipped('The New Relic extension is loaded.');
    }

    $timing = new NewRelicBrowserTiming();
    $timing->disableAutoInstrumentation();

    $this->assertFalse($timing->isAvailable());
    $this->assertSame('', $timing->getHeader());
    $this->assertSame('', $timing->getFooter());
  }

  /**
   * Tests that the scripts are read from the agent without tags.
   */
  #[RunInSeparateProcess]
  #[PreserveGlobalState(FALSE)]
  public function testAgentLoaded(): void {
    if (extension_loaded('newrelic')) {
      $this->markTestSkipped('The New Relic extension is loaded.');
    }

    require_once __DIR__ . '/../../fixtures/newrelic_agent.php';

    $timing = new NewRelicBrowserTiming();
    $timing->disableAutoInstrumentation();

    $this->assertTrue($GLOBALS['newrelic_autorum_disabled'] ?? FALSE);
    $this->assertTrue($timing->isAvailable());
    $this->assertSame('HEADER', $timing->getHeader());
    $this->assertSame('FOOTER', $timing->getFooter());
  }

}
