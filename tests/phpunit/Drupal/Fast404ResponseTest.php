<?php

declare(strict_types=1);

namespace Drupal;

use Drupal\Core\Site\Settings;
use Drupal\fast404\Fast404;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * Class Fast404ResponseTest.
 *
 * Tests that a fast 404 ends with an exception the kernel can handle.
 *
 * @see https://www.drupal.org/project/fast_404/issues/3194034
 */
#[Group('fast_404')]
class Fast404ResponseTest extends TestCase {

  /**
   * Test that the 404 page is sent and an HTTP exception ends the request.
   *
   * Runs isolated so that the site settings do not leak into other tests.
   */
  #[DataProvider('dataProviderResponse')]
  #[RunInSeparateProcess]
  public function testResponse(string $path): void {
    require_once dirname(__DIR__, 3) . '/web/modules/contrib/fast_404/src/Fast404.php';
    new Settings([]);

    $fast_404 = new Fast404(Request::create($path));
    $fast_404->extensionCheck();
    $message = sprintf('The requested URL "%s" was not found on this server.', $path);

    $this->assertTrue($fast_404->respond404);
    $this->expectOutputRegex('/' . preg_quote($message, '/') . '/');
    $this->expectException(ServiceUnavailableHttpException::class);
    $this->expectExceptionMessage($message);

    $fast_404->response();
  }

  /**
   * Data provider for testResponse().
   */
  public static function dataProviderResponse(): \Iterator {
    yield 'image' => ['/favicon.png'];
    yield 'nested image' => ['/static/favicon.ico'];
    yield 'script' => ['/sw.js'];
  }

}
