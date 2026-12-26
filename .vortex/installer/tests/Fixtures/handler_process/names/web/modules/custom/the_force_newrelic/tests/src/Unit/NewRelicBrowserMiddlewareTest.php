<?php

declare(strict_types=1);

namespace Drupal\Tests\the_force_newrelic\Unit;

use Drupal\Tests\UnitTestCase;
use Drupal\the_force_newrelic\NewRelicBrowserTiming;
use Drupal\the_force_newrelic\StackMiddleware\NewRelicBrowserMiddleware;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Tests for the New Relic browser monitoring middleware.
 *
 * @package Drupal\the_force_newrelic\Tests
 */
#[Group('TheForceNewrelic')]
class NewRelicBrowserMiddlewareTest extends UnitTestCase {

  /**
   * A document with a charset declaration.
   */
  protected const string DOCUMENT = '<!DOCTYPE html><html><head><meta charset="utf-8" /><title>T</title></head><body><p>B</p></body></html>';

  /**
   * Tests which policies the scripts are added under, and with which nonce.
   *
   * @param array<int, string> $policies
   *   The values of the 'Content-Security-Policy' header.
   * @param string|null $expected_attribute
   *   The expected script attribute, or NULL when no script is expected.
   */
  #[DataProvider('dataProviderPolicy')]
  public function testPolicy(array $policies, ?string $expected_attribute): void {
    $response = $this->createHtmlResponse(self::DOCUMENT);

    if ($policies !== []) {
      $response->headers->set('Content-Security-Policy', $policies);
    }

    $actual = $this->createMiddleware($response)->handle(Request::create('/'));

    $expected = $expected_attribute === NULL ? self::DOCUMENT : sprintf('<!DOCTYPE html><html><head><meta charset="utf-8" /><script%1$s>HEADER</script><title>T</title></head><body><p>B</p><script%1$s>FOOTER</script></body></html>', $expected_attribute);
    $this->assertSame($expected, $actual->getContent());
  }

  /**
   * Data provider for testPolicy().
   */
  public static function dataProviderPolicy(): \Iterator {
    yield 'no policy' => [[], ''];
    yield 'empty policy' => [[''], ''];
    yield 'script-src nonce' => [["default-src 'self'; script-src 'self' 'nonce-Ab1_c-D2+/=' 'sha256-x='"], ' nonce="Ab1_c-D2+/="'];
    yield 'script-src-elem nonce takes precedence' => [["script-src 'nonce-aaa'; script-src-elem 'nonce-bbb'"], ' nonce="bbb"'];
    yield 'default-src nonce' => [["default-src 'nonce-aaa'"], ' nonce="aaa"'];
    yield 'uppercase directive' => [["Script-Src 'nonce-aaa'"], ' nonce="aaa"'];
    yield 'first repeated directive applies' => [["script-src 'nonce-aaa'; script-src 'nonce-bbb'"], ' nonce="aaa"'];
    yield 'same nonce in 2 headers' => [["script-src 'nonce-aaa'", "script-src 'nonce-bbb' 'nonce-aaa'"], ' nonce="aaa"'];
    yield 'unsafe-inline' => [["script-src 'self' 'unsafe-inline'"], ''];
    yield 'unsafe-inline in script-src-elem' => [["script-src 'self'; script-src-elem 'unsafe-inline'"], ''];
    yield 'unsafe-inline in default-src' => [["default-src 'self' 'unsafe-inline'"], ''];
    yield 'uppercase unsafe-inline' => [["script-src 'UNSAFE-INLINE'"], ''];
    yield 'unsafe-inline in 2 headers' => [["script-src 'unsafe-inline'", "default-src 'unsafe-inline'"], ''];
    yield 'unsafe-inline with a nonce' => [["script-src 'unsafe-inline' 'nonce-aaa'"], ' nonce="aaa"'];
    yield 'unsafe-inline, then a nonce in the second header' => [["script-src 'unsafe-inline'", "script-src 'nonce-aaa'"], ' nonce="aaa"'];
    yield 'unsafe-inline with a hash' => [["script-src 'unsafe-inline' 'sha256-x='"], NULL];
    yield 'unsafe-inline with strict-dynamic' => [["script-src 'unsafe-inline' 'strict-dynamic'"], NULL];
    yield 'unsafe-inline for styles only' => [["script-src 'self'; style-src 'unsafe-inline'"], NULL];
    yield 'script-src overrides default-src unsafe-inline' => [["default-src 'unsafe-inline'; script-src 'self'"], NULL];
    yield 'unsafe-inline missing from the second header' => [["script-src 'unsafe-inline'", "script-src 'self'"], NULL];
    yield 'no nonce' => [["script-src 'self'"], NULL];
    yield 'style nonce only' => [["script-src 'self'; style-src 'nonce-aaa'"], NULL];
    yield 'script-src overrides default-src nonce' => [["default-src 'nonce-aaa'; script-src 'self'"], NULL];
    yield 'no script directive' => [["frame-ancestors 'self'"], ''];
    yield 'no script directive, then a nonce in the second header' => [["frame-ancestors 'self'", "script-src 'nonce-aaa'"], ' nonce="aaa"'];
    yield 'no script directive, then no nonce in the second header' => [["frame-ancestors 'self'", "script-src 'self'"], NULL];
    yield 'script directive without sources' => [["script-src; frame-ancestors 'self'"], NULL];
    yield 'nonce missing from the second header' => [["script-src 'nonce-aaa'", "script-src 'self'"], NULL];
    yield 'nonce missing from the second policy of 1 header' => [["script-src 'nonce-aaa', script-src 'self'"], NULL];
  }

  /**
   * Tests that a report-only policy does not affect the scripts.
   */
  public function testReportOnlyPolicy(): void {
    $response = $this->createHtmlResponse(self::DOCUMENT);
    $response->headers->set('Content-Security-Policy-Report-Only', "script-src 'self'");

    $actual = $this->createMiddleware($response)->handle(Request::create('/'));

    $this->assertStringContainsString('<script>HEADER</script>', (string) $actual->getContent());
  }

  /**
   * Tests where the scripts are placed.
   */
  #[DataProvider('dataProviderPlacement')]
  public function testPlacement(string $content, string $expected, string $footer = 'FOOTER'): void {
    $actual = $this->createMiddleware($this->createHtmlResponse($content), footer: $footer)->handle(Request::create('/'));

    $this->assertSame($expected, $actual->getContent());
  }

  /**
   * Data provider for testPlacement().
   */
  public static function dataProviderPlacement(): \Iterator {
    yield 'after head without charset' => [
      '<html><head lang="en"><title>T</title></head><body></body></html>',
      '<html><head lang="en"><script>HEADER</script><title>T</title></head><body><script>FOOTER</script></body></html>',
    ];
    yield 'after charset that follows another element' => [
      '<html><head><link rel="icon" href="/i.ico"><meta charset="utf-8"><title>T</title></head><body></body></html>',
      '<html><head><link rel="icon" href="/i.ico"><meta charset="utf-8"><script>HEADER</script><title>T</title></head><body><script>FOOTER</script></body></html>',
    ];
    yield 'charset text inside a script' => [
      '<html><head><script>const m = "<meta charset=utf-8>";</script></head><body></body></html>',
      '<html><head><script>HEADER</script><script>const m = "<meta charset=utf-8>";</script></head><body><script>FOOTER</script></body></html>',
    ];
    yield 'charset text inside a comment' => [
      '<html><head><!-- <meta charset="utf-8"> --></head><body></body></html>',
      '<html><head><script>HEADER</script><!-- <meta charset="utf-8"> --></head><body><script>FOOTER</script></body></html>',
    ];
    yield 'charset text inside the body' => [
      '<html><head></head><body><textarea><meta charset="utf-8"></textarea></body></html>',
      '<html><head><script>HEADER</script></head><body><textarea><meta charset="utf-8"></textarea><script>FOOTER</script></body></html>',
    ];
    yield 'before the last closing body tag' => [
      '<html><head></head><body><pre></body></pre></body></html>',
      '<html><head><script>HEADER</script></head><body><pre></body></pre><script>FOOTER</script></body></html>',
    ];
    yield 'uppercase tags' => [
      '<HTML><HEAD></HEAD><BODY></BODY></HTML>',
      '<HTML><HEAD><script>HEADER</script></HEAD><BODY><script>FOOTER</script></BODY></HTML>',
    ];
    yield 'multibyte content' => [
      '<html><head><title>Ünïcödé</title></head><body>日本語</body></html>',
      '<html><head><script>HEADER</script><title>Ünïcödé</title></head><body>日本語<script>FOOTER</script></body></html>',
    ];
    yield 'empty footer' => [
      '<html><head></head><body></body></html>',
      '<html><head><script>HEADER</script></head><body></body></html>',
      '',
    ];
  }

  /**
   * Tests that an existing content length counts the added scripts in bytes.
   */
  public function testContentLengthIsCorrected(): void {
    $content = '<html><head></head><body>日本語</body></html>';
    $response = $this->createHtmlResponse($content);
    $response->headers->set('Content-Length', (string) strlen($content));

    $actual = $this->createMiddleware($response)->handle(Request::create('/'));

    $this->assertSame((string) (strlen($content) + strlen('<script>HEADER</script><script>FOOTER</script>')), $actual->headers->get('Content-Length'));
  }

  /**
   * Tests that a response without a content length does not gain one.
   */
  public function testContentLengthIsNotAdded(): void {
    $actual = $this->createMiddleware($this->createHtmlResponse(self::DOCUMENT))->handle(Request::create('/'));

    $this->assertFalse($actual->headers->has('Content-Length'));
  }

  /**
   * Tests that responses that cannot hold the scripts are unchanged.
   *
   * @param string $content
   *   The response content.
   * @param array<string, string> $headers
   *   The response headers.
   * @param string $header
   *   The header script the agent returns.
   */
  #[DataProvider('dataProviderResponseIsUnchanged')]
  public function testResponseIsUnchanged(string $content, array $headers, string $header = 'HEADER'): void {
    $response = new Response($content, 200, $headers + ['Content-Length' => (string) strlen($content)]);

    $actual = $this->createMiddleware($response, header: $header)->handle(Request::create('/'));

    $this->assertSame($content, $actual->getContent());
    $this->assertSame((string) strlen($content), $actual->headers->get('Content-Length'));
  }

  /**
   * Data provider for testResponseIsUnchanged().
   */
  public static function dataProviderResponseIsUnchanged(): \Iterator {
    $html = ['Content-Type' => 'text/html; charset=UTF-8'];

    yield 'not html' => [self::DOCUMENT, ['Content-Type' => 'application/json']];
    yield 'no content type' => [self::DOCUMENT, []];
    yield 'empty content' => ['', $html];
    yield 'fragment without head' => ['<div>Fragment</div></body>', $html];
    yield 'document without closing body tag' => ['<html><head></head><body>', $html];
    yield 'empty header from the agent' => [self::DOCUMENT, $html, ''];
  }

  /**
   * Tests that a response without readable content is passed through.
   */
  public function testFileResponseIsUnchanged(): void {
    $response = new BinaryFileResponse(__FILE__, 200, ['Content-Type' => 'text/html']);

    $actual = $this->createMiddleware($response)->handle(Request::create('/'));

    $this->assertSame($response, $actual);
    $this->assertFalse($actual->getContent());
  }

  /**
   * Tests when the agent's own injection is turned off.
   */
  #[DataProvider('dataProviderAutoInstrumentation')]
  public function testAutoInstrumentation(bool $available, int $type, bool $expected): void {
    $timing = $this->createMock(NewRelicBrowserTiming::class);
    $timing->method('isAvailable')->willReturn($available);
    $timing->method('getHeader')->willReturn('HEADER');
    $timing->expects($expected ? $this->once() : $this->never())->method('disableAutoInstrumentation');

    $middleware = new NewRelicBrowserMiddleware($this->createKernel($this->createHtmlResponse(self::DOCUMENT)), $timing);
    $actual = $middleware->handle(Request::create('/'), $type);

    $this->assertSame($expected, $actual->getContent() !== self::DOCUMENT);
  }

  /**
   * Data provider for testAutoInstrumentation().
   */
  public static function dataProviderAutoInstrumentation(): \Iterator {
    yield 'main request' => [TRUE, HttpKernelInterface::MAIN_REQUEST, TRUE];
    yield 'sub-request' => [TRUE, HttpKernelInterface::SUB_REQUEST, FALSE];
    yield 'agent not loaded' => [FALSE, HttpKernelInterface::MAIN_REQUEST, FALSE];
  }

  /**
   * Creates the middleware around a kernel returning the given response.
   */
  protected function createMiddleware(Response $response, string $header = 'HEADER', string $footer = 'FOOTER'): NewRelicBrowserMiddleware {
    $timing = $this->createStub(NewRelicBrowserTiming::class);
    $timing->method('isAvailable')->willReturn(TRUE);
    $timing->method('getHeader')->willReturn($header);
    $timing->method('getFooter')->willReturn($footer);

    return new NewRelicBrowserMiddleware($this->createKernel($response), $timing);
  }

  /**
   * Creates a kernel returning the given response.
   */
  protected function createKernel(Response $response): HttpKernelInterface {
    $kernel = $this->createStub(HttpKernelInterface::class);
    $kernel->method('handle')->willReturn($response);

    return $kernel;
  }

  /**
   * Creates an HTML response.
   */
  protected function createHtmlResponse(string $content): Response {
    return new Response($content, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
  }

}
