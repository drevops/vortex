<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Command\LoginRegistryCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests 'vortex login registry'.
 */
#[CoversClass(LoginRegistryCommand::class)]
#[Group('cli')]
class LoginRegistryCommandTest extends CommandTestCase {

  const ENV = ['VORTEX_LOGIN_REGISTRY_USER' => 'user', 'VORTEX_LOGIN_REGISTRY_PASS' => 'SECRET', 'HOME' => '/home/me', 'DOCKER_CONFIG' => ''];

  #[DataProvider('dataProviderLogin')]
  public function testLogin(array $shell, array $options, string $expected): void {
    self::envSetMultiple($shell + self::ENV);
    $this->createPrograms(['docker']);

    $tester = $this->runCommand(['command' => 'login registry'] + $options);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame([$expected . ' < SECRET'], $this->getCalls());
    $this->assertStringContainsString('[ OK ] login-to-registry', $tester->getDisplay());
    $this->assertStringNotContainsString('SECRET', $tester->getDisplay());
  }

  public static function dataProviderLogin(): array {
    $login = 'docker --config %s login --username %s --password-stdin %s';

    return [
      'Docker Hub' => [[], [], sprintf($login, '/home/me/.docker', 'user', 'docker.io')],
      'variables' => [['VORTEX_LOGIN_REGISTRY_HOST' => 'ghcr.io', 'VORTEX_LOGIN_REGISTRY_DOCKER_CONFIG' => 'config'], [], sprintf($login, 'config', 'user', 'ghcr.io')],
      'options' => [[], ['--host' => 'localhost:5000', '--user' => 'me', '--docker-config' => 'other'], sprintf($login, 'other', 'me', 'localhost:5000')],
      "Docker's own variable" => [['DOCKER_CONFIG' => '/config'], [], sprintf($login, '/config', 'user', 'docker.io')],
    ];
  }

  #[DataProvider('dataProviderProblems')]
  public function testProblems(array $shell, string $expected): void {
    self::envSetMultiple($shell + self::ENV);
    $this->createPrograms(['docker']);

    $tester = $this->runCommand(['command' => 'login registry']);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
    $this->assertSame([], $this->getCalls());
  }

  public static function dataProviderProblems(): array {
    return [
      'no user' => [['VORTEX_LOGIN_REGISTRY_USER' => ''], 'VORTEX_LOGIN_REGISTRY_USER is required'],
      'no password' => [['VORTEX_LOGIN_REGISTRY_PASS' => ''], 'VORTEX_LOGIN_REGISTRY_PASS is required'],
      'option as a host' => [['VORTEX_LOGIN_REGISTRY_HOST' => '--help'], 'VORTEX_LOGIN_REGISTRY_HOST must be a host, such as ghcr.io, without a scheme, a user or a path.'],
      'URL as a host' => [['VORTEX_LOGIN_REGISTRY_HOST' => 'https://ghcr.io'], 'VORTEX_LOGIN_REGISTRY_HOST must be a host'],
    ];
  }

  public function testWithoutDocker(): void {
    self::envSetMultiple(self::ENV);

    $tester = $this->runCommand(['command' => 'login registry']);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('docker', $tester->getErrorOutput());
  }

  public function testFailure(): void {
    self::envSetMultiple(self::ENV + ['COLUMNS' => '1000']);
    file_put_contents('bin/docker', "#!/bin/sh\necho \"denied for SECRET\" >&2\nexit 1\n");
    chmod('bin/docker', 0755);

    $tester = $this->runCommand(['command' => 'login registry']);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('Docker cannot log in to docker.io: denied for [redacted]', $tester->getErrorOutput());
    $this->assertStringNotContainsString('SECRET', $tester->getErrorOutput() . $tester->getDisplay());
  }

}
