<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Command\CheckLocalCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests 'vortex check local'.
 *
 * The tools are scripts in the only directory of 'PATH', so no test depends on
 * the tools of the host.
 */
#[CoversClass(CheckLocalCommand::class)]
#[Group('cli')]
class CheckLocalCommandTest extends CommandTestCase {

  const MOCK_NAMESPACE = 'DrevOps\\VortexTooling\\Command';

  const PASSED = '* [ OK ] All required checks have passed.';

  const ALL_OFF = ['--tools' => '0', '--port' => '0', '--pygmy' => '0', '--containers' => '0', '--ssh' => '0', '--webserver' => '0', '--bootstrap' => '0'];

  const NETWORK = 'network inspect amazeeio-network';

  const PYGMY_SERVICES = 'inspect --format {{.Name}} {{.State.Running}} amazeeio-ssh-agent amazeeio-mailhog amazeeio-haproxy amazeeio-dnsmasq';

  const PYGMY_AGENT = 'inspect --format {{.Name}} {{.State.Running}} amazeeio-ssh-agent';

  const SERVICES = 'compose ps --status=running --services';

  const URL = 'compose exec -T cli bash -c echo "${LOCALDEV_URL}"';

  const VOLUME = 'compose exec -T cli bash -c grep "^/dev" /etc/mtab | grep -q /tmp/amazeeio_ssh-agent';

  const AGENT_KEYS = 'compose exec -T cli bash -c ssh-add -l';

  /**
   * Name of the operating system that the command sees.
   */
  protected string $system = 'Darwin';

  protected function setUp(): void {
    parent::setUp();

    self::envSetMultiple(['HOME' => self::$tmp, 'USER' => 'testuser']);
    $this->registerMock('php_uname', self::MOCK_NAMESPACE, fn(string $mode): string => $mode === 's' ? $this->system : '1.2.3');
  }

  #[DataProvider('dataProviderChecks')]
  public function testChecks(array $options, array $tools, array $expected, int $expected_code = 0): void {
    $this->createTools($tools);

    $this->assertCheck($options, $expected, $expected_code);
  }

  public static function dataProviderChecks(): array {
    $installed = ['docker' => ['compose version' => 'v2'], 'pygmy' => [], 'ahoy' => []];

    return [
      'all checks turned off' => [[], [], [self::PASSED, '! [TASK]']],

      'tools installed' => [['--tools' => '1'], $installed, ['* [ OK ] check-tools', self::PASSED]],
      'tools missing are all reported' => [
        ['--tools' => '1'],
        [],
        ['* [FAIL] check-tools', '* Please install Docker', '* Please install Pygmy', '* Please install Ahoy', '! docker compose', '! All required checks'],
        1,
      ],
      'docker compose missing' => [
        ['--tools' => '1'],
        ['docker' => ['compose version' => ['', 1]]] + $installed,
        ['* [FAIL] check-tools', '* Please install docker compose', '! www.docker.com'],
        1,
      ],

      'port free' => [['--port' => '1'], ['lsof' => ['-i :80' => ['', 1]]], ['* [ OK ] check-port', self::PASSED]],
      'port held by Docker' => [['--port' => '1'], ['lsof' => ['-i :80' => "COMMAND\ncom.docke 1 TCP *:http (LISTEN)\nchrome 2 TCP a->b (CLOSED)"]], ['* [ OK ] check-port']],
      'port held by another service' => [['--port' => '1'], ['lsof' => ['-i :80' => 'httpd 1 TCP *:http (LISTEN)']], ['* [FAIL] check-port', '* Port 80 is occupied by a service other than Docker.'], 1],

      'pygmy running' => [
        ['--pygmy' => '1'],
        ['docker' => [self::NETWORK => '', self::PYGMY_SERVICES => "/amazeeio-ssh-agent true\n/amazeeio-mailhog true\n/amazeeio-haproxy true\n/amazeeio-dnsmasq true"]],
        ['* [TASK] Check that Pygmy is running', '* [ OK ] check-pygmy', self::PASSED],
      ],
      'pygmy service not running' => [
        ['--pygmy' => '1'],
        ['docker' => [self::NETWORK => '', self::PYGMY_SERVICES => "/amazeeio-ssh-agent false\n/amazeeio-mailhog true\n/amazeeio-haproxy true\n/amazeeio-dnsmasq true"]],
        ["* Pygmy service amazeeio-ssh-agent is not running. Run 'pygmy up' or 'pygmy restart' to fix."],
        1,
      ],
      'pygmy service missing' => [
        ['--pygmy' => '1'],
        ['docker' => [self::NETWORK => '', self::PYGMY_SERVICES => ["/amazeeio-ssh-agent true\n/amazeeio-mailhog true\n/amazeeio-haproxy true", 1]]],
        ["* Pygmy service amazeeio-dnsmasq is not running. Run 'pygmy up' or 'pygmy restart' to fix."],
        1,
      ],
      'pygmy network missing' => [
        ['--pygmy' => '1'],
        ['docker' => [self::NETWORK => ['', 1]]],
        ["* Pygmy network amazeeio-network does not exist. Run 'pygmy up' to fix."],
        1,
      ],
      'docker missing without the tools check' => [['--pygmy' => '1'], [], ['* Please install Docker'], 1],

      'containers running' => [['--containers' => '1'], ['docker' => [self::SERVICES => "cli\nappserver\nwebserver\ndatabase"]], ['* [ OK ] check-containers', self::PASSED]],
      'container not running' => [
        ['--containers' => '1'],
        ['docker' => [self::SERVICES => "appserver\nwebserver\ndatabase"]],
        ['* [FAIL] check-containers', "* cli container is not running. Run 'ahoy up'. Run 'ahoy logs cli' to see error logs."],
        1,
      ],
      'container name is not matched as a substring' => [['--containers' => '1'], ['docker' => [self::SERVICES => "clix\nappserver\nwebserver\ndatabase"]], ['* cli container is not running.'], 1],
    ];
  }

  public function testPortIsSkippedOnLinux(): void {
    $this->system = 'Linux';

    $this->assertCheck(['--port' => '1'], ['! check-port', self::PASSED]);
  }

  #[DataProvider('dataProviderPreflight')]
  public function testPreflight(array $options, array $env, array $missing, array $expected): void {
    $this->createTools(array_diff_key([
      'docker' => [self::NETWORK => '', self::PYGMY_AGENT => '/amazeeio-ssh-agent true', 'compose version' => 'v2'],
      'pygmy' => [],
      'ahoy' => [],
    ], array_flip($missing)));
    self::envSetMultiple($env);

    $tester = $this->runCommand(['command' => 'check local'] + $options);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());

    if ($expected === []) {
      $this->assertSame('', $tester->getDisplay() . $tester->getErrorOutput());
    }
    else {
      $this->assertStringContainsOrNot($tester->getDisplay(), $expected);
    }
  }

  public static function dataProviderPreflight(): array {
    $pygmy_only = ['* [TASK] Check that the Pygmy network and SSH agent are available', '* [ OK ] check-pygmy', self::PASSED, '! check-tools', '! check-port', '! check-containers', '! check-ssh', '! check-webserver', '! [FAIL]'];

    return [
      'option' => [['--preflight' => TRUE], [], [], $pygmy_only],
      'variable' => [[], ['VORTEX_CHECK_LOCAL_PREFLIGHT' => '1'], [], $pygmy_only],
      'with the tools check, by variable' => [['--preflight' => TRUE], ['VORTEX_CHECK_LOCAL_TOOLS' => '1'], [], ['* [ OK ] check-tools', '* [ OK ] check-pygmy', '! check-port']],
      'with the tools check, by option' => [['--preflight' => TRUE, '--tools' => '1'], [], [], ['* [ OK ] check-tools', '* [ OK ] check-pygmy', '! check-port']],
      'without the Pygmy check' => [['--preflight' => TRUE], ['VORTEX_CHECK_LOCAL_PYGMY' => '0'], [], ['! check-pygmy', self::PASSED]],
      'minimal' => [['--preflight' => TRUE, '--minimal' => TRUE], [], [], ['! check-pygmy', self::PASSED]],
      'turned off by the project' => [['--preflight' => TRUE], ['VORTEX_CHECK_LOCAL_PREFLIGHT' => '0'], [], []],
      'Pygmy not installed' => [['--preflight' => TRUE], [], ['pygmy'], []],
    ];
  }

  public function testMinimal(): void {
    $this->createTools(['docker' => ['compose version' => 'v2', self::SERVICES => "cli\nappserver\nwebserver\ndatabase"], 'pygmy' => [], 'ahoy' => []]);
    self::envSetMultiple(['VORTEX_CHECK_LOCAL_MINIMAL' => '1', 'VORTEX_CHECK_LOCAL_PORT' => '1', 'VORTEX_CHECK_LOCAL_SSH' => '1']);

    $tester = $this->runCommand(['command' => 'check local']);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsOrNot($tester->getDisplay(), ['* [ OK ] check-tools', '* [ OK ] check-containers', self::PASSED, '! check-port', '! check-pygmy', '! check-ssh', '! check-webserver', '! check-bootstrap']);
  }

  public function testRunsWithRefusedSettings(): void {
    file_put_contents('.env', "VORTEX_YES=1\nVORTEX_CHECK_LOCAL_PORT=0");

    $tester = $this->runCommand(['command' => 'check local'] + array_diff_key(self::ALL_OFF, ['--port' => '']));

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsOrNot($tester->getDisplay(), [self::PASSED, '! check-port']);
  }

  #[DataProvider('dataProviderSshKey')]
  public function testSshKey(string $kex, ?string $key, string $keygen, array $expected): void {
    $file = self::$tmp . '/.ssh/' . ($key ?? 'id_ed25519');

    if ($key !== NULL) {
      mkdir('.ssh');
      file_put_contents($file, 'fake');
    }

    $this->createTools([
      'ssh' => ['-Q kex' => $kex],
      'ssh-keygen' => ['-l -f ' . $file => $keygen],
      'pygmy' => ['status' => 'ssh-key: ' . $file],
      'docker' => [self::VOLUME => '', self::AGENT_KEYS => ''],
    ]);

    $expected = array_map(static fn(string $line): string => str_replace('{file}', $file, $line), $expected);
    $this->assertCheck(['--ssh' => '1'], array_merge($expected, ['* SSH key is available within the CLI container.', '* [ OK ] check-ssh', self::PASSED]));
  }

  public static function dataProviderSshKey(): array {
    $post_quantum = "curve25519-sha256\nsntrup761x25519-sha512@openssh.com";
    $classical = "curve25519-sha256\ndiffie-hellman-group14-sha256";

    return [
      'ed25519 key and post-quantum key exchange' => [$post_quantum, 'id_ed25519', '256 SHA256:abc you@example.com (ED25519)', ['* Local SSH client supports a post-quantum key exchange.', '* SSH key {file} is a ED25519 key.', '! [WARN]']],
      'rsa key and classical key exchange' => [
        $classical,
        'id_rsa',
        '3072 SHA256:abc you@example.com (RSA)',
        ['* [WARN] Local SSH client does not support a post-quantum key exchange. Upgrade OpenSSH to 8.5 or later.', "* [WARN] SSH key {file} is a RSA key. Rotate it to an Ed25519 key with: ssh-keygen -t ed25519 -C 'you@example.com' -f ~/.ssh/id_ed25519"],
      ],
      'ecdsa key' => [$post_quantum, 'id_ecdsa', '256 SHA256:abc you@example.com (ECDSA)', ['* [WARN] SSH key {file} is a ECDSA key.']],
      'unreadable key' => [$post_quantum, 'id_ed25519', '', ['* [WARN] Unable to determine the type of SSH key {file}.']],
      'missing key' => [$post_quantum, NULL, '', ['* [WARN] SSH key {file} does not exist.']],
    ];
  }

  #[DataProvider('dataProviderSshAccess')]
  public function testSshAccess(bool $is_added, array $docker, array $expected): void {
    self::envSet('VORTEX_SSH_FILE', '/home/testuser/.ssh/custom');
    $this->createTools([
      'ssh' => ['-Q kex' => 'mlkem768x25519-sha256'],
      'pygmy' => ['status' => $is_added ? 'ssh-key: /home/testuser/.ssh/custom' : 'none'],
      'docker' => $docker,
    ]);

    $this->assertCheck(['--ssh' => '1'], array_merge($expected, ['* [WARN] SSH key /home/testuser/.ssh/custom does not exist.', self::PASSED]));
  }

  public static function dataProviderSshAccess(): array {
    $available = 'SSH key is available within the CLI container.';

    return [
      'all passing' => [TRUE, [self::VOLUME => '', self::AGENT_KEYS => ''], ['* ' . $available]],
      'key not in pygmy' => [
        FALSE,
        [self::VOLUME => ''],
        ["* [WARN] SSH key is not added to pygmy. The SSH key will not be available in the CLI container. Run 'pygmy restart' and then 'ahoy up --no-deps --force-recreate cli'.", '! ' . $available],
      ],
      'volume not mounted' => [
        TRUE,
        [self::VOLUME => ['', 1]],
        ['* [WARN] SSH key volume is not mounted into CLI container.', '* "docker-compose.yml" has the following lines for CLI service:', '* volumes_from:', '* container:amazeeio-ssh-agent', "* After adding these lines, run 'ahoy up'.", '! ' . $available],
      ],
      'key not in the container' => [
        TRUE,
        [self::VOLUME => '', self::AGENT_KEYS => ['', 1]],
        ["* [WARN] SSH key was not added to the container. Run 'ahoy up --no-deps --force-recreate cli'.", "! Run 'pygmy restart'", '! ' . $available],
      ],
    ];
  }

  #[DataProvider('dataProviderWebserver')]
  public function testWebserver(bool $bootstrap, int $status, string $body, array $expected, int $expected_code = 0): void {
    $this->createTools(['docker' => [self::URL => 'test.docker.amazee.io']]);
    $urls = [];
    $this->registerMock('curl_init', self::MOCK_NAMESPACE, static function (string $url) use (&$urls): string {
      $urls[] = $url;

      return 'handle';
    });
    $this->registerMock('curl_setopt_array', self::MOCK_NAMESPACE, static fn(string $handle, array $options): bool => TRUE);
    $this->registerMock('curl_exec', self::MOCK_NAMESPACE, static fn(string $handle): string => $body);
    $this->registerMock('curl_getinfo', self::MOCK_NAMESPACE, static fn(string $handle): array => ['http_code' => $status]);

    $this->assertCheck(['--webserver' => '1', '--bootstrap' => $bootstrap ? '1' : '0'], $expected, $expected_code);
    $this->assertSame(['http://test.docker.amazee.io'], $urls);
  }

  public static function dataProviderWebserver(): array {
    $accessible = '* Web server is running and accessible at http://test.docker.amazee.io.';

    return [
      'accessible' => [FALSE, 200, '', [$accessible, '* [ OK ] check-webserver', self::PASSED, '! check-bootstrap']],
      'home page not allowed' => [FALSE, 403, '', [$accessible, self::PASSED]],
      'error' => [TRUE, 500, '', ['* [FAIL] check-webserver', '* Web server is not accessible at http://test.docker.amazee.io.', '! check-bootstrap'], 1],
      'no answer' => [FALSE, 0, '', ['* Web server is not accessible at http://test.docker.amazee.io.'], 1],
      'site starts' => [TRUE, 200, '<html><meta CHARSET="utf-8"></html>', [$accessible, '* [ OK ] check-bootstrap', self::PASSED]],
      'site does not start' => [TRUE, 200, '<html>no marker</html>', [$accessible, '* [FAIL] check-bootstrap', '* Website is running, but cannot be bootstrapped.'], 1],
    ];
  }

  public function testWebserverWithoutUrl(): void {
    $this->createTools(['docker' => [self::URL => '']]);

    $this->assertCheck(['--webserver' => '1', '--bootstrap' => '1'], ['* Skipped: LOCALDEV_URL is empty in the CLI container.', '* Skipped: the web server was not checked.', self::PASSED, '! Web server is running']);
  }

  public function testWebserverWithoutContainer(): void {
    $this->createTools(['docker' => [self::URL => ['', 1]]]);

    $this->assertCheck(['--webserver' => '1', '--bootstrap' => '1'], ['* [FAIL] check-webserver', "* The URL of the site cannot be read from the CLI container. Run 'ahoy up'.", '! All required checks'], 1);
  }

  public function testBootstrapNeedsWebserver(): void {
    $this->assertCheck(['--bootstrap' => '1'], ['! check-bootstrap', self::PASSED]);
  }

  #[DataProvider('dataProviderInfo')]
  public function testInfo(string $user, array $tools, array $expected): void {
    self::envSet('USER', $user);
    $this->registerMock('posix_geteuid', self::MOCK_NAMESPACE, static fn(): int => 501);
    $this->registerMock('posix_getpwuid', self::MOCK_NAMESPACE, static fn(int $id): array => ['name' => 'posixuser']);
    $this->createTools($tools);

    $tester = $this->runCommand(['command' => 'check local', '--info' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsOrNot($tester->getDisplay(), $expected);
  }

  public static function dataProviderInfo(): array {
    $docker_info = <<<'INFO'
      Name: Test-MacBook
      Username: registryuser
      Docker Root Dir: /Users/testuser/docker
      ID: 0a1b2c3d-0a1b-2c3d-4e5f-0a1b2c3d4e5f
      Commit: 0123456789abcdef0123456789abcdef01234567
      Address: 192.168.0.1
      HTTP Proxy: http://proxyuser:proxypass@proxy.example.com
    INFO;

    return [
      'everything installed' => [
        'testuser',
        [
          'sw_vers' => ['' => 'ProductName: macOS'],
          'docker' => ['-v' => 'Docker version 20.10.0', 'info' => $docker_info, 'compose version' => 'v2.1.0'],
          'docker-compose' => ['version' => 'v1.2.0'],
          'pygmy' => ['version' => 'v0.10.0'],
          'ahoy' => ['--version' => 'v2.4.0'],
        ],
        [
          '* System information report',
          "* OPERATING SYSTEM\nProductName: macOS",
          '* /bin/docker',
          '* Docker version 20.10.0',
          "* DOCKER COMPOSE V2\nVersion: v2.1.0",
          '* DOCKER-COMPOSE V1',
          '* Version: v1.2.0',
          '* Version: v0.10.0',
          '* Version: v2.4.0',
          '* Name: [REDACTED]',
          '* Username: [REDACTED]',
          '* /Users/[USERNAME_REDACTED]/docker',
          '* ID: [REDACTED]',
          '* Commit: [HASH_REDACTED]',
          '* Address: [IP_REDACTED]',
          '* http://[redacted]@proxy.example.com',
          '! testuser',
          '! registryuser',
          '! Test-MacBook',
          '! proxypass',
          '! not installed',
          '! All required checks have passed.',
        ],
      ],
      'nothing installed' => [
        'testuser',
        [],
        ["* OPERATING SYSTEM\nDarwin 1.2.3", '* Docker is not running, not installed or did not respond.', '* Docker Compose V2 is not installed.', '* Docker Compose V1 is not installed.', '* Pygmy is not installed or did not respond.', '* Ahoy is not installed or did not respond.'],
      ],
      'Linux, with the user name from the system' => [
        '',
        ['lsb_release' => ['-a' => 'Description: Ubuntu'], 'docker' => ['info' => 'Docker Root Dir: /home/posixuser/docker']],
        ["* OPERATING SYSTEM\nDescription: Ubuntu", '* /home/[USERNAME_REDACTED]/docker', '! posixuser'],
      ],
    ];
  }

  public function testInfoSkipsToolThatHangs(): void {
    $this->createTools(['ahoy' => ['--version' => 'v2.4.0']]);
    file_put_contents('bin/pygmy', "#!/bin/sh\nexec /bin/sleep 30\n");
    chmod('bin/pygmy', 0755);

    $command = new class('check local') extends CheckLocalCommand {

      const INFO_TIMEOUT = 1;

    };

    $tester = $this->runCommand(['command' => 'check local', '--info' => TRUE], $command);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsOrNot($tester->getDisplay(), ['* Pygmy is not installed or did not respond.', '* Version: v2.4.0']);
  }

  /**
   * Runs the command with only the given checks and asserts what it prints.
   *
   * @param array<string, string> $options
   *   Options of the checks to turn on.
   * @param array<string> $expected
   *   Text in the output, with '* ' if present and '! ' if absent.
   * @param int $expected_code
   *   The exit code.
   */
  protected function assertCheck(array $options, array $expected, int $expected_code = 0): void {
    // Symfony wraps an error at the terminal's width.
    self::envSet('COLUMNS', '300');

    $tester = $this->runCommand(['command' => 'check local'] + $options + self::ALL_OFF);

    $this->assertSame($expected_code, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsOrNot($tester->getDisplay() . $tester->getErrorOutput(), $expected);
  }

  /**
   * Creates the installed tools.
   *
   * @param array<string, array<string, string|array{string, int}>> $tools
   *   What each tool prints, keyed by its name and then by its arguments. An
   *   array also has the exit code.
   */
  protected function createTools(array $tools): void {
    foreach ($tools as $name => $responses) {
      $script = "#!/bin/sh\ncase \"\$*\" in\n";

      foreach ($responses as $arguments => $response) {
        [$output, $code] = is_array($response) ? $response : [$response, 0];
        $script .= sprintf("%s) printf '%%s\\n' %s; exit %d ;;\n", escapeshellarg((string) $arguments), escapeshellarg($output), $code);
      }

      file_put_contents('bin/' . $name, $script . "esac\necho \"Unexpected arguments: \$*\" >&2\nexit 99\n");
      chmod('bin/' . $name, 0755);
    }
  }

}
