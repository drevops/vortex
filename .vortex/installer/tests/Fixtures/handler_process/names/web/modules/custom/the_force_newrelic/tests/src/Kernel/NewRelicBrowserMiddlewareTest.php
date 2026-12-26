<?php

declare(strict_types=1);

namespace Drupal\Tests\the_force_newrelic\Kernel;

use Drupal\Core\PageCache\RequestPolicyInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\the_force_newrelic\NewRelicBrowserTiming;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tests the New Relic browser monitoring middleware in the HTTP kernel.
 *
 * @package Drupal\the_force_newrelic\Tests
 */
#[Group('TheForceNewrelic')]
#[RunTestsInSeparateProcesses]
class NewRelicBrowserMiddlewareTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'page_cache', 'test_page_test', 'the_force_newrelic'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installConfig(['system', 'user']);
    $this->config('system.performance')->set('cache.page.max_age', 300)->save();

    // The default policy denies page caching on the command line.
    $policy = $this->createStub(RequestPolicyInterface::class);
    $policy->method('check')->willReturn(RequestPolicyInterface::ALLOW);
    $this->container->set('page_cache_request_policy', $policy);
  }

  /**
   * Tests that uncached and cached pages both get the scripts once.
   */
  public function testScriptsAreAddedToCachedPages(): void {
    $timing = $this->createStub(NewRelicBrowserTiming::class);
    $timing->method('isAvailable')->willReturn(TRUE);
    $timing->method('getHeader')->willReturn('HEADER');
    $timing->method('getFooter')->willReturn('FOOTER');
    $this->container->set(NewRelicBrowserTiming::class, $timing);

    foreach (['MISS', 'HIT'] as $expected_cache) {
      $response = $this->requestTestPage();
      $content = (string) $response->getContent();

      $this->assertSame($expected_cache, $response->headers->get('X-Drupal-Cache'));
      $this->assertSame(1, substr_count($content, '<script>HEADER</script>'));
      $this->assertSame(1, substr_count($content, '<script>FOOTER</script></body>'));
      $this->assertSame((string) strlen($content), $response->headers->get('Content-Length'));
    }
  }

  /**
   * Tests that the module leaves pages unchanged when no agent is loaded.
   */
  public function testPageIsUnchangedWithoutAgent(): void {
    $with_module = $this->requestTestPage();

    $this->disableModules(['the_force_newrelic']);
    $without_module = $this->requestTestPage();

    $this->assertStringContainsString('</body>', (string) $without_module->getContent());
    $this->assertSame($without_module->getContent(), $with_module->getContent());
    $this->assertSame($without_module->headers->get('Content-Length'), $with_module->headers->get('Content-Length'));
  }

  /**
   * Requests the test page through the full middleware stack.
   */
  protected function requestTestPage(): Response {
    /** @var \Symfony\Component\HttpKernel\HttpKernelInterface $kernel */
    $kernel = $this->container->get('http_kernel');
    $response = $kernel->handle(Request::create('/test-page'));

    $this->assertSame(200, $response->getStatusCode());

    return $response;
  }

}
