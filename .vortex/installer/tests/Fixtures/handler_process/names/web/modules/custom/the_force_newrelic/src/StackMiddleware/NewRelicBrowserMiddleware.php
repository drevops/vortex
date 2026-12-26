<?php

declare(strict_types=1);

namespace Drupal\the_force_newrelic\StackMiddleware;

use Drupal\Component\Utility\Html;
use Drupal\the_force_newrelic\NewRelicBrowserTiming;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Adds the New Relic browser monitoring scripts to HTML responses.
 *
 * The agent skips responses with a 'Content-Length' header, which Drupal core
 * sets, and writes its scripts without a Content Security Policy nonce.
 */
class NewRelicBrowserMiddleware implements HttpKernelInterface {

  public function __construct(
    protected HttpKernelInterface $httpKernel,
    protected NewRelicBrowserTiming $timing,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = TRUE): Response {
    if ($type !== self::MAIN_REQUEST || !$this->timing->isAvailable()) {
      return $this->httpKernel->handle($request, $type, $catch);
    }

    $this->timing->disableAutoInstrumentation();

    $response = $this->httpKernel->handle($request, $type, $catch);
    $this->addScripts($response);

    return $response;
  }

  /**
   * Adds the header and footer scripts to a full HTML document.
   */
  protected function addScripts(Response $response): void {
    if (!str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
      return;
    }

    $content = $response->getContent();

    if (!is_string($content)) {
      return;
    }

    $head_offset = $this->findHeadOffset($content);
    $body_offset = strripos($content, '</body>');

    if ($head_offset === NULL || $body_offset === FALSE) {
      return;
    }

    $restrictive_policies = array_filter($this->getPolicies($response), fn(string $policy): bool => !$this->allowsInlineScripts($policy));
    $nonce = $this->findNonce($restrictive_policies);

    // The browser blocks an inline script without the policy's nonce.
    if ($restrictive_policies !== [] && $nonce === NULL) {
      return;
    }

    $header = $this->timing->getHeader();

    if ($header === '') {
      return;
    }

    $footer = $this->timing->getFooter();

    // Insert the footer first, so the head offset stays valid.
    if ($footer !== '') {
      $content = substr_replace($content, $this->buildScript($footer, $nonce), $body_offset, 0);
    }

    $content = substr_replace($content, $this->buildScript($header, $nonce), $head_offset, 0);
    $response->setContent($content);

    if ($response->headers->has('Content-Length')) {
      $response->headers->set('Content-Length', (string) strlen($content));
    }
  }

  /**
   * Finds where the header script goes: after the charset, else after <head>.
   *
   * @return int|null
   *   The byte offset, or NULL when the content has no head element.
   */
  protected function findHeadOffset(string $content): ?int {
    // Stop at the first element or comment that can hold the charset as text.
    $charset = '/<head\b[^>]*>(?:(?!<script|<style|<title|<noscript|<!--|<\/head).)*?<meta\s+charset=[^>]*>/is';

    foreach ([$charset, '/<head\b[^>]*>/i'] as $pattern) {
      if (preg_match($pattern, $content, $matches, PREG_OFFSET_CAPTURE) === 1) {
        return $matches[0][1] + strlen($matches[0][0]);
      }
    }

    return NULL;
  }

  /**
   * Returns the policies the browser enforces on the response.
   *
   * @return array<int, string>
   *   The policies. A comma separates policies that share 1 header.
   */
  protected function getPolicies(Response $response): array {
    $headers = array_filter($response->headers->all('Content-Security-Policy'), is_string(...));

    return array_values(array_filter(array_map(trim(...), explode(',', implode(',', $headers)))));
  }

  /**
   * Checks whether a policy allows every inline script.
   */
  protected function allowsInlineScripts(string $policy): bool {
    $sources = $this->getScriptSources($policy);

    if ($sources === NULL) {
      return TRUE;
    }

    // The browser ignores 'unsafe-inline' next to any of these sources.
    if (preg_match("/'(?:nonce-|sha(?:256|384|512)-|strict-dynamic')/i", $sources) === 1) {
      return FALSE;
    }

    return stripos($sources, "'unsafe-inline'") !== FALSE;
  }

  /**
   * Finds the script nonce that every policy accepts.
   *
   * @param array<int, string> $policies
   *   The policies.
   *
   * @return string|null
   *   The nonce value, or NULL when no nonce satisfies every policy.
   */
  protected function findNonce(array $policies): ?string {
    if ($policies === []) {
      return NULL;
    }

    $nonces = array_map($this->extractScriptNonces(...), $policies);

    return array_values(array_intersect(...$nonces))[0] ?? NULL;
  }

  /**
   * Extracts the nonces from the directive that governs script elements.
   *
   * @return array<int, string>
   *   The nonce values.
   */
  protected function extractScriptNonces(string $policy): array {
    preg_match_all("/'nonce-([A-Za-z0-9+\/_=-]+)'/i", $this->getScriptSources($policy) ?? '', $matches);

    return $matches[1];
  }

  /**
   * Returns the sources of the directive that governs script elements.
   *
   * @return string|null
   *   The sources, or NULL when the policy does not restrict scripts. An empty
   *   string is a directive without sources, which blocks every script.
   */
  protected function getScriptSources(string $policy): ?string {
    $directives = [];

    foreach (explode(';', $policy) as $directive) {
      $parts = preg_split('/\s+/', trim($directive), 2) ?: [];
      // The browser uses the first of any repeated directives.
      $directives += [strtolower($parts[0] ?? '') => $parts[1] ?? ''];
    }

    return $directives['script-src-elem'] ?? $directives['script-src'] ?? $directives['default-src'] ?? NULL;
  }

  /**
   * Wraps JavaScript in a script element, with the nonce when there is one.
   */
  protected function buildScript(string $javascript, ?string $nonce): string {
    $attribute = $nonce === NULL ? '' : sprintf(' nonce="%s"', Html::escape($nonce));

    return sprintf('<script%s>%s</script>', $attribute, $javascript);
  }

}
