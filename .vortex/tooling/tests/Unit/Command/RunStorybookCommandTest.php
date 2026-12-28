<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Command\RunStorybookCommand;
use DrevOps\VortexTooling\HttpResponse;
use DrevOps\VortexTooling\Tests\Fixtures\Command\FailingStorybookCommand;
use DrevOps\VortexTooling\Tests\Fixtures\RecordingHttpClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for the 'run storybook' command.
 */
#[CoversClass(RunStorybookCommand::class)]
#[Group('cli')]
class RunStorybookCommandTest extends CommandTestCase {

  const DRUSH = 'drush -y storybook:generate-all-stories --omit-server-url --force';

  const WATCH = 'env SHELL=/bin/sh ./web/themes/custom/your_site_theme/node_modules/.bin/chokidar ./web/themes/custom/your_site_theme/components/**/*.stories.twig -c ./vendor/bin/drush -y storybook:generate-all-stories --omit-server-url --force';

  const SERVER = 'env STORYBOOK_SERVER_URL=http://star-wars.docker.amazee.io npm --prefix=./web/themes/custom/your_site_theme run storybook -- --port 6006 --quiet --ci';

  const BUILD = 'env STORYBOOK_SERVER_URL= npm --prefix=./web/themes/custom/your_site_theme run storybook-build';

  const PKILL = ['pkill -f node .*storybook dev', 'pkill -f node .*chokidar .*storybook:generate-all-stories'];

  protected function setUp(): void {
    parent::setUp();

    self::envUnsetMultiple(['STORYBOOK_SERVER_URL', 'WEBROOT']);
    self::envSetMultiple(['DRUPAL_THEME' => 'your_site_theme', 'LOCALDEV_URL' => 'star-wars.docker.amazee.io']);
  }

  #[DataProvider('dataProviderStoriesAndBuild')]
  public function testStoriesAndBuild(array $input, array $env, array $responses, array $calls, array $expected, int $exit_code = 0): void {
    self::envSetMultiple($env);
    $this->createPrograms(['env', 'vendor/bin/drush'], $responses);

    $tester = $this->runCommand(['command' => 'run storybook'] + $input);

    $output = $tester->getDisplay() . $tester->getErrorOutput();
    $this->assertSame($exit_code, $tester->getStatusCode(), $output);
    $this->assertStringContainsOrNot($output, $expected);
    $this->assertSame($calls, $this->getCalls());
  }

  public static function dataProviderStoriesAndBuild(): array {
    return [
      'generate stories' => [
        ['action' => 'stories'],
        [],
        [],
        [self::DRUSH],
        ['* [ OK ] generate-stories', '! watch-stories'],
      ],
      'generate and watch stories' => [
        ['action' => 'stories', '--watch' => TRUE],
        [],
        [],
        [self::DRUSH, self::WATCH],
        ['* [ OK ] generate-stories', '* [ OK ] watch-stories'],
      ],
      // The URL of the development server does not reach the library.
      'build the library' => [
        ['action' => 'build'],
        ['STORYBOOK_SERVER_URL' => 'http://localhost:6006'],
        [],
        [self::DRUSH, self::BUILD],
        ['* [ OK ] generate-stories', '* [ OK ] build-library', '* Storybook library: http://star-wars.docker.amazee.io/storybook'],
      ],
      'build the library from custom locations' => [
        ['action' => 'build'],
        [
          'VORTEX_STORYBOOK_DIR' => './frontend/storybook',
          'VORTEX_STORYBOOK_BUILD_SCRIPT' => 'build-library',
          'VORTEX_STORYBOOK_BUILD_SERVER_URL' => 'https://cms.example.com',
          'VORTEX_STORYBOOK_LIBRARY_PATH' => '/components',
          'LOCALDEV_URL' => 'https://star-wars.docker.amazee.io, star-wars-alt.docker.amazee.io',
        ],
        [],
        [self::DRUSH, 'env STORYBOOK_SERVER_URL=https://cms.example.com npm --prefix=./frontend/storybook run build-library'],
        ['* Storybook library: https://star-wars.docker.amazee.io/components'],
      ],
      'build the library without a local URL' => [
        ['action' => 'build'],
        ['LOCALDEV_URL' => ''],
        [],
        [self::DRUSH, self::BUILD],
        ['* Storybook library: /storybook'],
      ],
      'stories cannot be generated' => [
        ['action' => 'stories'],
        [],
        [self::DRUSH => ['', 1]],
        [self::DRUSH],
        ['* Drush command "storybook:generate-all-stories" failed with exit code 1.'],
        1,
      ],
      'watcher fails' => [
        ['action' => 'stories', '--watch' => TRUE],
        [],
        [self::WATCH => ['', 1]],
        [self::DRUSH, self::WATCH],
        ['* [ OK ] generate-stories', '* Watching the templates failed.'],
        1,
      ],
      'build fails' => [
        ['action' => 'build'],
        [],
        [self::BUILD => ['', 1]],
        [self::DRUSH, self::BUILD],
        ['* Failed to build the Storybook application.', '! Storybook library:'],
        1,
      ],
      'unknown action' => [
        ['action' => 'publish'],
        [],
        [],
        [],
        ["* [FAIL] Unknown action 'publish'. Use 'dev', 'build' or 'stories'."],
        1,
      ],
      'missing action' => [
        [],
        [],
        [],
        [],
        ["* [FAIL] Unknown action ''. Use 'dev', 'build' or 'stories'."],
        1,
      ],
      'arguments of another action' => [
        ['action' => 'build', 'arguments' => ['--smoke-test']],
        [],
        [],
        [],
        ["* [FAIL] The action 'build' takes no arguments."],
        1,
      ],
    ];
  }

  #[DataProvider('dataProviderDev')]
  public function testDev(array $arguments, array $env, string $server, array $response, string $url, array $statuses, int $exit_code, array $expected): void {
    self::envSetMultiple($env);
    $this->createPrograms(['env', 'pkill', 'vendor/bin/drush'], [$server => $response, 'pkill *' => ['', 1]]);

    $http = new RecordingHttpClient();
    $http->responses = array_map(static fn(int $status): HttpResponse => new HttpResponse($status), array_values($statuses));

    $tester = $this->runCommand(['command' => 'run storybook', 'action' => 'dev', 'arguments' => $arguments], new RunStorybookCommand($http, 10000));

    $output = $tester->getDisplay() . $tester->getErrorOutput();
    $this->assertSame($exit_code, $tester->getStatusCode(), $output);
    $this->assertStringContainsOrNot($output, $expected);
    $this->assertSame([$url], array_values(array_unique(array_column($http->requests, 'url'))));

    $calls = $this->getCalls();
    $this->assertSame([...self::PKILL, self::DRUSH], array_slice($calls, 0, 3));
    $this->assertContains($server, $calls);
  }

  public static function dataProviderDev(): array {
    // A server that stops before it answers is asked until it has stopped.
    $refused = array_fill(0, 2000, 0);

    return [
      'server is ready' => [
        [],
        ['VORTEX_HOST_STORYBOOK_PORT' => '55197'],
        self::SERVER,
        ['Server output.', 0, 300000],
        'http://localhost:6006',
        [200],
        0,
        [
          '* [ OK ] generate-stories',
          '* Server output.',
          '* Storybook is ready at http://localhost:55197',
          '* [ OK ] run-server',
          '! Storybook development server did not start.',
          '! Storybook development server exited.',
        ],
      ],
      'custom settings' => [
        ['--smoke-test'],
        ['VORTEX_STORYBOOK_PORT' => '7007', 'VORTEX_STORYBOOK_DEV_SCRIPT' => 'dev', 'STORYBOOK_SERVER_URL' => 'https://cms.example.com'],
        'env STORYBOOK_SERVER_URL=https://cms.example.com npm --prefix=./web/themes/custom/your_site_theme run dev -- --port 7007 --quiet --ci --smoke-test',
        [],
        'http://localhost:7007',
        [200],
        0,
        ['* Storybook is ready at http://localhost:7007'],
      ],
      'server is ready after a retry' => [
        [],
        [],
        self::SERVER,
        ['', 0, 500000],
        'http://localhost:6006',
        [0, 404],
        0,
        ['* Storybook is ready at http://localhost:6006'],
      ],
      'server fails after it was ready' => [
        [],
        [],
        self::SERVER,
        ['', 2],
        'http://localhost:6006',
        [200],
        2,
        ['* Storybook is ready at http://localhost:6006', '! Storybook development server did not start.'],
      ],
      'server does not start' => [
        [],
        [],
        self::SERVER,
        ['', 1],
        'http://localhost:6006',
        $refused,
        1,
        ['* Storybook development server did not start.', '! Storybook is ready'],
      ],
      'server exits before it is ready' => [
        ['--smoke-test'],
        [],
        self::SERVER . ' --smoke-test',
        [],
        'http://localhost:6006',
        $refused,
        0,
        ['* Storybook development server exited.', '! Storybook is ready', '! Storybook development server did not start.'],
      ],
    ];
  }

  public function testDevServerCannotBeLaunched(): void {
    $this->createPrograms(['env', 'pkill', 'vendor/bin/drush']);

    $tester = $this->runCommand(['command' => 'run storybook', 'action' => 'dev'], new FailingStorybookCommand(new RecordingHttpClient()));

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('Unable to start the Storybook development server.', $tester->getErrorOutput());
  }

  public function testDevOnTheHost(): void {
    $this->createPrograms(['docker']);

    $tester = $this->runCommand(['command' => 'run storybook', 'action' => 'dev']);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('The development server runs in the container. Start it with "ahoy run-storybook".', $tester->getErrorOutput());
    $this->assertSame([], $this->getCalls());
  }

}
