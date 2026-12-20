<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\Tests\Exceptions\QuitErrorException;
use DrevOps\VortexTooling\Tests\Exceptions\QuitSuccessException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests for doctor script.
 */
#[Group('utility')]
#[RunTestsInSeparateProcesses]
class DoctorTest extends UnitTestCase {

  protected function setUp(): void {
    parent::setUp();

    // Report the required tools (docker, pygmy, ahoy) as present so the
    // command preflight does not depend on the host having them installed.
    $this->mockCommandExists();

    // Disable all checks by default; tests enable specific ones.
    $this->envSetMultiple([
      'VORTEX_DOCTOR_CHECK_TOOLS' => '0',
      'VORTEX_DOCTOR_CHECK_PORT' => '0',
      'VORTEX_DOCTOR_CHECK_PYGMY' => '0',
      'VORTEX_DOCTOR_CHECK_CONTAINERS' => '0',
      'VORTEX_DOCTOR_CHECK_SSH' => '0',
      'VORTEX_DOCTOR_CHECK_WEBSERVER' => '0',
      'VORTEX_DOCTOR_CHECK_BOOTSTRAP' => '0',
      'HOME' => self::$tmp,
    ]);
  }

  #[DataProvider('dataProviderDoctor')]
  public function testDoctor(array $env_vars, array $mocks, array $expected, bool $expect_error = FALSE): void {
    if (!empty($env_vars)) {
      $this->envSetMultiple($env_vars);
    }

    foreach ($mocks as $mock) {
      if (isset($mock['shell_exec'])) {
        $this->mockShellExec($mock['shell_exec']);
      }
      elseif (isset($mock['request'])) {
        $this->mockRequestMultiple([$mock['request']]);
      }
      else {
        $this->mockPassthru($mock);
      }
    }

    if ($expect_error) {
      try {
        $this->runScript('src/vortex-doctor', 1);
      }
      catch (QuitErrorException $e) {
        if (!empty($expected)) {
          $this->assertStringContainsOrNot($e->getOutput(), $expected);
        }
        throw $e;
      }
      return;
    }

    $output = $this->runScript('src/vortex-doctor');

    $this->assertStringContainsOrNot($output, $expected);
  }

  #[DataProvider('dataProviderDoctorPreflightSkipped')]
  public function testDoctorPreflightSkipped(array $env_vars, array $missing_commands): void {
    $GLOBALS['argv'] = ['doctor', 'preflight'];
    $this->envUnsetMultiple(['VORTEX_DOCTOR_CHECK_TOOLS', 'VORTEX_DOCTOR_CHECK_PORT', 'VORTEX_DOCTOR_CHECK_PYGMY', 'VORTEX_DOCTOR_CHECK_PREFLIGHT']);
    $this->envSetMultiple($env_vars);
    $this->mockCommandMissing(...$missing_commands);

    try {
      $this->runScript('src/vortex-doctor', 0);
    }
    catch (QuitSuccessException $e) {
      $this->assertSame('', $e->getOutput());

      throw $e;
    }
  }

  public static function dataProviderDoctorPreflightSkipped(): array {
    return [
      'disabled' => [['VORTEX_DOCTOR_CHECK_PREFLIGHT' => '0'], []],
      'pygmy not installed' => [[], ['pygmy']],
    ];
  }

  #[DataProvider('dataProviderDoctorPreflight')]
  public function testDoctorPreflight(array $env_vars, array $expected): void {
    $GLOBALS['argv'] = ['doctor', 'preflight'];
    $this->envUnsetMultiple(['VORTEX_DOCTOR_CHECK_TOOLS', 'VORTEX_DOCTOR_CHECK_PORT', 'VORTEX_DOCTOR_CHECK_PYGMY', 'VORTEX_DOCTOR_CHECK_PREFLIGHT']);
    $this->envSetMultiple($env_vars);

    $this->mockPassthru(['cmd' => 'docker network inspect amazeeio-network >/dev/null 2>&1', 'result_code' => 0]);
    $this->mockShellExec("/amazeeio-ssh-agent true\n");

    $output = $this->runScript('src/vortex-doctor');

    $this->assertStringContainsOrNot($output, $expected);
  }

  public static function dataProviderDoctorPreflight(): array {
    return [
      'defaults' => [
        [],
        [
          '* [ OK ] Pygmy network and SSH agent are available.',
          '* [ OK ] All required checks have passed.',
          '! All required tools are present.',
          '! Port 80',
          '! containers',
          '! [FAIL]',
        ],
      ],
      'tools check enabled' => [
        ['VORTEX_DOCTOR_CHECK_TOOLS' => '1'],
        [
          '* [ OK ] All required tools are present.',
          '* [ OK ] Pygmy network and SSH agent are available.',
          '! [FAIL]',
        ],
      ],
    ];
  }

  public function testDoctorInfo(): void {
    $GLOBALS['argv'] = ['doctor', 'info'];

    $os_cmd = PHP_OS === 'Darwin' ? 'sw_vers' : 'lsb_release -a 2>/dev/null';

    $this->envSet('USER', 'testuser');

    // The only shell_exec call is 'docker info'; its output must have the
    // username redacted by sanitize_system_info().
    $this->mockShellExec('Docker Server Version: 20.10.0 at /Users/testuser/docker');

    // Passthru calls in order.
    $this->mockPassthru(['cmd' => $os_cmd, 'result_code' => 0]);
    $this->mockPassthru(['cmd' => 'docker -v', 'result_code' => 0]);
    $this->mockPassthru(['cmd' => 'docker compose version 2>/dev/null || echo "Docker Compose V2 is not installed."', 'result_code' => 0]);
    $this->mockPassthru(['cmd' => 'docker-compose version 2>/dev/null || echo "Docker Compose V1 is not installed."', 'result_code' => 0]);
    $this->mockPassthru(['cmd' => 'pygmy version 2>/dev/null || echo "Pygmy is not installed."', 'result_code' => 0]);
    $this->mockPassthru(['cmd' => 'ahoy --version 2>/dev/null || echo "Ahoy is not installed."', 'result_code' => 0]);

    try {
      $this->runScript('src/vortex-doctor', 0);
    }
    catch (QuitSuccessException $e) {
      $this->assertStringContainsOrNot($e->getOutput(), [
        '* System information report',
        '* OPERATING SYSTEM',
        '* DOCKER',
        '* Path to binary:',
        '* DOCKER COMPOSE V2',
        '* DOCKER-COMPOSE V1',
        '* PYGMY',
        '* AHOY',
        '* at /Users/[USERNAME_REDACTED]/docker',
        '! /Users/testuser/',
        '! Docker is not running',
      ]);

      throw $e;
    }
  }

  public function testDoctorInfoDockerNotRunning(): void {
    $GLOBALS['argv'] = ['doctor', 'info'];

    $os_cmd = PHP_OS === 'Darwin' ? 'sw_vers' : 'lsb_release -a 2>/dev/null';

    $this->envSet('USER', 'testuser');

    // The 'docker info' shell_exec call returns empty (docker not running).
    $this->mockShellExec('');

    $this->mockPassthru(['cmd' => $os_cmd, 'result_code' => 0]);
    $this->mockPassthru(['cmd' => 'docker -v', 'result_code' => 0]);
    $this->mockPassthru(['cmd' => 'docker compose version 2>/dev/null || echo "Docker Compose V2 is not installed."', 'result_code' => 0]);
    $this->mockPassthru(['cmd' => 'docker-compose version 2>/dev/null || echo "Docker Compose V1 is not installed."', 'result_code' => 0]);
    $this->mockPassthru(['cmd' => 'pygmy version 2>/dev/null || echo "Pygmy is not installed."', 'result_code' => 0]);
    $this->mockPassthru(['cmd' => 'ahoy --version 2>/dev/null || echo "Ahoy is not installed."', 'result_code' => 0]);

    try {
      $this->runScript('src/vortex-doctor', 0);
    }
    catch (QuitSuccessException $e) {
      $this->assertStringContainsOrNot($e->getOutput(), [
        '* System information report',
        '* Docker is not running or not installed.',
        '* DOCKER COMPOSE V2',
      ]);

      throw $e;
    }
  }

  public function testDoctorInfoUsernameFromPosix(): void {
    $GLOBALS['argv'] = ['doctor', 'info'];

    $os_cmd = PHP_OS === 'Darwin' ? 'sw_vers' : 'lsb_release -a 2>/dev/null';

    // With no USER in the environment, the username comes from posix.
    $this->envSet('USER', '');
    $this->registerMock('posix_geteuid', 'DrevOps\\VortexTooling', static fn(): int => 501);
    $this->registerMock('posix_getpwuid', 'DrevOps\\VortexTooling', static fn(int $euid): array => ['name' => 'posixuser']);

    $this->mockShellExec('Docker Server Version: 20.10.0 at /home/posixuser/docker');

    $this->mockPassthru(['cmd' => $os_cmd, 'result_code' => 0]);
    $this->mockPassthru(['cmd' => 'docker -v', 'result_code' => 0]);
    $this->mockPassthru(['cmd' => 'docker compose version 2>/dev/null || echo "Docker Compose V2 is not installed."', 'result_code' => 0]);
    $this->mockPassthru(['cmd' => 'docker-compose version 2>/dev/null || echo "Docker Compose V1 is not installed."', 'result_code' => 0]);
    $this->mockPassthru(['cmd' => 'pygmy version 2>/dev/null || echo "Pygmy is not installed."', 'result_code' => 0]);
    $this->mockPassthru(['cmd' => 'ahoy --version 2>/dev/null || echo "Ahoy is not installed."', 'result_code' => 0]);

    try {
      $this->runScript('src/vortex-doctor', 0);
    }
    catch (QuitSuccessException $e) {
      $this->assertStringContainsOrNot($e->getOutput(), [
        '* at /home/[USERNAME_REDACTED]/docker',
        '! /home/posixuser/',
      ]);

      throw $e;
    }
  }

  #[DataProvider('dataProviderDoctorSshKey')]
  public function testDoctorSshKey(string $kex, ?string $key_file, string $keygen, array $expected): void {
    $this->envSet('VORTEX_DOCTOR_CHECK_SSH', '1');
    $this->envUnset('VORTEX_SSH_FILE');

    if ($key_file !== NULL) {
      mkdir(self::$tmp . '/.ssh', 0700, TRUE);
      file_put_contents(self::$tmp . '/.ssh/' . $key_file, "fake ssh key\n");
    }

    $ssh_file = self::$tmp . '/.ssh/' . ($key_file ?? 'id_ed25519');

    $this->mockShellExecMultiple(array_filter([
      ['value' => $kex],
      $key_file !== NULL ? ['value' => $keygen] : NULL,
      ['value' => 'amazeeio-ssh-agent: Running' . "\nssh-key: " . $ssh_file],
    ]));
    $this->mockPassthruMultiple([
      ['cmd' => 'docker compose exec -T cli bash -c \'grep "^/dev" /etc/mtab | grep -q /tmp/amazeeio_ssh-agent\'', 'result_code' => 0],
      ['cmd' => "docker compose exec -T cli bash -c 'ssh-add -l >/dev/null 2>&1'", 'result_code' => 0],
    ]);

    $output = $this->runScript('src/vortex-doctor');

    foreach ($expected as $line) {
      $this->assertStringContainsString(str_replace('{file}', $ssh_file, $line), $output);
    }
    $this->assertStringContainsString('[ OK ] All required checks have passed.', $output);
  }

  public static function dataProviderDoctorSshKey(): array {
    $kex_pq = "curve25519-sha256\nsntrup761x25519-sha512@openssh.com";
    $kex_classical = "curve25519-sha256\ndiffie-hellman-group14-sha256";

    return [
      'ed25519 key and post-quantum key exchange' => [
        $kex_pq,
        'id_ed25519',
        '256 SHA256:abc you@example.com (ED25519)',
        ['[ OK ] Local SSH client supports a post-quantum key exchange.', '[ OK ] SSH key {file} is a ED25519 key.'],
      ],
      'rsa key and classical key exchange' => [
        $kex_classical,
        'id_rsa',
        '3072 SHA256:abc you@example.com (RSA)',
        ['[WARN] Local SSH client does not support a post-quantum key exchange. Upgrade OpenSSH to 8.5 or later.', "[WARN] SSH key {file} is a RSA key. Rotate it to an Ed25519 key with: ssh-keygen -t ed25519 -C 'you@example.com' -f ~/.ssh/id_ed25519"],
      ],
      'ecdsa key' => [
        $kex_pq,
        'id_ecdsa',
        '256 SHA256:abc you@example.com (ECDSA)',
        ['[WARN] SSH key {file} is a ECDSA key.'],
      ],
      'unreadable key' => [
        $kex_pq,
        'id_ed25519',
        '',
        ['[WARN] Unable to determine the type of SSH key {file}.'],
      ],
      'missing key' => [
        $kex_pq,
        NULL,
        '',
        ['[WARN] SSH key {file} does not exist.'],
      ],
    ];
  }

  public static function dataProviderDoctor(): array {
    $containers_running = fn(): array => [['shell_exec' => "cli\nappserver\nwebserver\ndatabase"]];
    $pygmy_network = fn(int $code): array => ['cmd' => 'docker network inspect amazeeio-network >/dev/null 2>&1', 'result_code' => $code];

    $ssh_file = '/home/testuser/.ssh/id_rsa';
    $ssh_pygmy_status = fn(bool $added): array => ['shell_exec' => 'amazeeio-ssh-agent: Running' . ($added ? "\nssh-key: " . $ssh_file : '')];
    $ssh_volume_cmd = fn(int $code): array => ['cmd' => 'docker compose exec -T cli bash -c \'grep "^/dev" /etc/mtab | grep -q /tmp/amazeeio_ssh-agent\'', 'result_code' => $code];
    $ssh_kex = ['shell_exec' => "curve25519-sha256\nmlkem768x25519-sha256"];
    $ssh_key_cmd = fn(int $code): array => ['cmd' => "docker compose exec -T cli bash -c 'ssh-add -l >/dev/null 2>&1'", 'result_code' => $code];

    $webserver_url = 'test.docker.amazee.io';
    $web_request = fn(int $status, string $body = ''): array => ['request' => ['url' => $webserver_url, 'method' => 'GET', 'response' => ['status' => $status, 'body' => $body]]];

    return [
      'all checks disabled' => [
        [],
        [],
        [
          '* [INFO] Checking project requirements.',
          '* [ OK ] All required checks have passed.',
          '! All required tools are present.',
          '! Port 80',
          '! Pygmy',
          '! containers',
          '! SSH',
          '! Web server',
          '! Bootstrapped',
        ],
      ],

      'tools all present' => [
        ['VORTEX_DOCTOR_CHECK_TOOLS' => '1'],
        [],
        [
          '* [INFO] Checking project requirements.',
          '* [ OK ] All required tools are present.',
          '* [ OK ] All required checks have passed.',
          '! [FAIL]',
        ],
      ],

      'containers all running' => [
        ['VORTEX_DOCTOR_CHECK_CONTAINERS' => '1'],
        $containers_running(),
        [
          '* [INFO] Checking project requirements.',
          '* [ OK ] All containers are running.',
          '* [ OK ] All required checks have passed.',
          '! [FAIL]',
        ],
      ],

      'container not running' => [
        ['VORTEX_DOCTOR_CHECK_CONTAINERS' => '1'],
        [['shell_exec' => "appserver\nwebserver\ndatabase"]],
        [
          '* [INFO] Checking project requirements.',
          '* [FAIL] cli container is not running.',
          "* Run 'ahoy up'.",
          "* Run 'ahoy logs cli' to see error logs.",
        ],
        TRUE,
      ],

      'container name is not matched as a substring' => [
        ['VORTEX_DOCTOR_CHECK_CONTAINERS' => '1'],
        [['shell_exec' => "clix\nappserver\nwebserver\ndatabase"]],
        [
          '* [INFO] Checking project requirements.',
          '* [FAIL] cli container is not running.',
        ],
        TRUE,
      ],

      'pygmy all running' => [
        ['VORTEX_DOCTOR_CHECK_PYGMY' => '1'],
        [
          $pygmy_network(0),
          ['shell_exec' => "/amazeeio-ssh-agent true\n/amazeeio-mailhog true\n/amazeeio-haproxy true\n/amazeeio-dnsmasq true\n"],
        ],
        [
          '* [INFO] Checking project requirements.',
          '* [ OK ] Pygmy is running.',
          '* [ OK ] All required checks have passed.',
          '! [FAIL]',
        ],
      ],

      'pygmy service not running' => [
        ['VORTEX_DOCTOR_CHECK_PYGMY' => '1'],
        [
          $pygmy_network(0),
          ['shell_exec' => "/amazeeio-ssh-agent false\n/amazeeio-mailhog true\n/amazeeio-haproxy true\n/amazeeio-dnsmasq true\n"],
        ],
        ["* [FAIL] Pygmy service amazeeio-ssh-agent is not running. Run 'pygmy up' or 'pygmy restart' to fix."],
        TRUE,
      ],

      'pygmy service missing' => [
        ['VORTEX_DOCTOR_CHECK_PYGMY' => '1'],
        [
          $pygmy_network(0),
          ['shell_exec' => "/amazeeio-ssh-agent true\n/amazeeio-mailhog true\n/amazeeio-haproxy true\n"],
        ],
        ["* [FAIL] Pygmy service amazeeio-dnsmasq is not running. Run 'pygmy up' or 'pygmy restart' to fix."],
        TRUE,
      ],

      'pygmy network missing' => [
        ['VORTEX_DOCTOR_CHECK_PYGMY' => '1'],
        [$pygmy_network(1)],
        ["* [FAIL] Pygmy network amazeeio-network does not exist. Run 'pygmy up' to fix."],
        TRUE,
      ],

      'preflight mode checks only the network and the SSH agent' => [
        ['VORTEX_DOCTOR_CHECK_PREFLIGHT' => '1', 'VORTEX_DOCTOR_CHECK_PYGMY' => '1'],
        [
          $pygmy_network(0),
          ['shell_exec' => "/amazeeio-ssh-agent true\n"],
        ],
        [
          '* [ OK ] Pygmy network and SSH agent are available.',
          '* [ OK ] All required checks have passed.',
          '! Pygmy is running.',
          '! [FAIL]',
        ],
      ],

      'ssh all passing' => [
        [
          'VORTEX_DOCTOR_CHECK_SSH' => '1',
          'VORTEX_SSH_FILE' => $ssh_file,
        ],
        [$ssh_kex, $ssh_pygmy_status(TRUE), $ssh_volume_cmd(0), $ssh_key_cmd(0)],
        [
          '* [INFO] Checking project requirements.',
          '* [ OK ] Local SSH client supports a post-quantum key exchange.',
          '* [WARN] SSH key ' . $ssh_file . ' does not exist.',
          '* [ OK ] SSH key is available within the CLI container.',
          '* [ OK ] All required checks have passed.',
          '! [FAIL]',
        ],
      ],

      'ssh key not in pygmy' => [
        [
          'VORTEX_DOCTOR_CHECK_SSH' => '1',
          'VORTEX_SSH_FILE' => $ssh_file,
        ],
        [$ssh_kex, $ssh_pygmy_status(FALSE), $ssh_volume_cmd(0)],
        [
          '* [INFO] Checking project requirements.',
          '* [FAIL] SSH key is not added to pygmy.',
          "* The SSH key will not be available in the CLI container. Run 'pygmy restart' and then 'ahoy up --no-deps --force-recreate cli'.",
          "! and then 'ahoy up'.",
          '! [ OK ] SSH key is available within the CLI container.',
          '* [ OK ] All required checks have passed.',
        ],
      ],

      'ssh volume not mounted' => [
        [
          'VORTEX_DOCTOR_CHECK_SSH' => '1',
          'VORTEX_SSH_FILE' => $ssh_file,
        ],
        [$ssh_kex, $ssh_pygmy_status(TRUE), $ssh_volume_cmd(1)],
        [
          '* [INFO] Checking project requirements.',
          '* [FAIL] SSH key volume is not mounted into CLI container.',
          '* Make sure that your "docker-compose.yml" has the following lines for CLI service:',
          '* volumes_from:',
          '* container:amazeeio-ssh-agent',
          "* After adding these lines, run 'ahoy up'.",
          '! [ OK ] SSH key is available within the CLI container.',
          '* [ OK ] All required checks have passed.',
        ],
      ],

      'ssh key not in container' => [
        [
          'VORTEX_DOCTOR_CHECK_SSH' => '1',
          'VORTEX_SSH_FILE' => $ssh_file,
        ],
        [$ssh_kex, $ssh_pygmy_status(TRUE), $ssh_volume_cmd(0), $ssh_key_cmd(1)],
        [
          '* [INFO] Checking project requirements.',
          "* [FAIL] SSH key was not added to the container. Run 'ahoy up --no-deps --force-recreate cli'.",
          "! Run 'pygmy restart'.",
          '! [ OK ] SSH key is available within the CLI container.',
          '* [ OK ] All required checks have passed.',
        ],
      ],

      'webserver accessible' => [
        ['VORTEX_DOCTOR_CHECK_WEBSERVER' => '1'],
        [
          ['shell_exec' => $webserver_url],
          $web_request(200),
        ],
        [
          '* [INFO] Checking project requirements.',
          '* [ OK ] Web server is running and accessible at http://' . $webserver_url . '.',
          '* [ OK ] All required checks have passed.',
          '! [FAIL]',
        ],
      ],

      'webserver not accessible' => [
        ['VORTEX_DOCTOR_CHECK_WEBSERVER' => '1'],
        [
          ['shell_exec' => $webserver_url],
          $web_request(500),
        ],
        ['* [FAIL] Web server is not accessible at http://' . $webserver_url . '.'],
        TRUE,
      ],

      'bootstrap success' => [
        [
          'VORTEX_DOCTOR_CHECK_WEBSERVER' => '1',
          'VORTEX_DOCTOR_CHECK_BOOTSTRAP' => '1',
        ],
        [
          ['shell_exec' => $webserver_url],
          $web_request(200, '<html><meta charset="utf-8"></html>'),
        ],
        [
          '* [INFO] Checking project requirements.',
          '* [ OK ] Web server is running and accessible at http://' . $webserver_url . '.',
          '* [ OK ] Bootstrapped website at http://' . $webserver_url . '.',
          '* [ OK ] All required checks have passed.',
          '! [FAIL]',
        ],
      ],

      'bootstrap failure' => [
        [
          'VORTEX_DOCTOR_CHECK_WEBSERVER' => '1',
          'VORTEX_DOCTOR_CHECK_BOOTSTRAP' => '1',
        ],
        [
          ['shell_exec' => $webserver_url],
          $web_request(200, '<html>no bootstrap marker</html>'),
        ],
        ['* [FAIL] Website is running, but cannot be bootstrapped.'],
        TRUE,
      ],

      'webserver empty url' => [
        ['VORTEX_DOCTOR_CHECK_WEBSERVER' => '1'],
        [

          ['shell_exec' => ''],
        ],
        [
          '* [INFO] Checking project requirements.',
          '! Web server is running',
          '! Web server is not accessible',
          '* [ OK ] All required checks have passed.',
        ],
      ],

      'preflight mode' => [
        [
          'VORTEX_DOCTOR_CHECK_PREFLIGHT' => '1',
        ],
        [],
        [
          '* [INFO] Checking project requirements.',
          '* [ OK ] All required checks have passed.',
          '! [FAIL]',
        ],
      ],

      'minimal check mode' => [
        [
          'VORTEX_DOCTOR_CHECK_MINIMAL' => '1',
          'VORTEX_DOCTOR_CHECK_TOOLS' => '1',
          'VORTEX_DOCTOR_CHECK_PORT' => '1',
          'VORTEX_DOCTOR_CHECK_PYGMY' => '1',
          'VORTEX_DOCTOR_CHECK_CONTAINERS' => '1',
          'VORTEX_DOCTOR_CHECK_SSH' => '1',
          'VORTEX_DOCTOR_CHECK_WEBSERVER' => '1',
          'VORTEX_DOCTOR_CHECK_BOOTSTRAP' => '1',
        ],
        $containers_running(),
        [
          '* [INFO] Checking project requirements.',
          '* [ OK ] All required tools are present.',
          '* [ OK ] All containers are running.',
          '! Pygmy is running.',
          '! SSH key',
          '! Web server',
          '! Bootstrapped',
          '* [ OK ] All required checks have passed.',
          '! [FAIL]',
        ],
      ],
    ];
  }

}
