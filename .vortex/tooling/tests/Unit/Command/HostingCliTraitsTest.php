<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Command\AcquiaCliTrait;
use DrevOps\VortexTooling\Command\LagoonCliTrait;
use DrevOps\VortexTooling\Command\ToolDownloaderTrait;
use DrevOps\VortexTooling\Tests\Fixtures\Command\HostingCliCommand;
use DrevOps\VortexTooling\Tests\Traits\FakeCliTrait;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests running a hosting's CLI from a command.
 */
#[CoversTrait(AcquiaCliTrait::class)]
#[CoversTrait(LagoonCliTrait::class)]
#[CoversTrait(ToolDownloaderTrait::class)]
#[Group('cli')]
class HostingCliTraitsTest extends CommandTestCase {

  use FakeCliTrait;

  protected function setUp(): void {
    parent::setUp();

    self::envSet('HOME', self::$tmp . '/home');
    $this->createDirectoryStructure('home', ['.ssh' => ['id_rsa' => '', 'id_other' => '', 'id_rsa_aabb' => '']]);
  }

  #[DataProvider('dataProviderLagoon')]
  public function testLagoon(string $env, string $login, string $command): void {
    file_put_contents('.env', "VORTEX_HOSTING_LAGOON_PROJECT=mysite\n" . $env);
    $this->createFakeCli('bin/lagoon', ['ok' => TRUE]);

    $tester = $this->runCommand(['command' => 'hosting-cli', 'hosting' => 'lagoon'], new HostingCliCommand());

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('{"ok":true}', $tester->getDisplay());

    $calls = $this->getCliCalls();
    $this->assertStringEndsWith(' ' . $login, implode(' ', $calls[0]['arguments']));
    $this->assertStringEndsWith(sprintf('--output-json %s --project mysite example', $command), str_replace(self::$tmp . '/', '', implode(' ', $calls[1]['arguments'])));
  }

  public static function dataProviderLagoon(): array {
    $login = '--lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22';

    return [
      'defaults' => ['', $login, '--ssh-key home/.ssh/id_rsa --lagoon amazeeio'],
      'agent' => ['VORTEX_HOSTING_LAGOON_SSH_FILE=', $login, '--lagoon amazeeio'],
      'file' => ['VORTEX_HOSTING_LAGOON_SSH_FILE=home/.ssh/id_other', $login, '--ssh-key home/.ssh/id_other --lagoon amazeeio'],
      'fingerprint' => ['VORTEX_HOSTING_LAGOON_SSH_FINGERPRINT=aa:bb', $login, '--ssh-key home/.ssh/id_rsa_aabb --lagoon amazeeio'],
      'instance' => [
        "VORTEX_HOSTING_LAGOON_INSTANCE=example\nVORTEX_HOSTING_LAGOON_INSTANCE_GRAPHQL=https://example.com\nVORTEX_HOSTING_LAGOON_INSTANCE_HOSTNAME=token.example.com\nVORTEX_HOSTING_LAGOON_INSTANCE_PORT=2222",
        '--lagoon example --graphql https://example.com --hostname token.example.com --port 2222',
        '--ssh-key home/.ssh/id_rsa --lagoon example',
      ],
    ];
  }

  public function testAcquia(): void {
    file_put_contents('.env.local', "VORTEX_HOSTING_ACQUIA_KEY=example-key\nVORTEX_HOSTING_ACQUIA_SECRET=example-secret\nVORTEX_ACLI_PATH=cache");
    $this->createFakeCli('bin/acli', ['ok' => TRUE]);

    $tester = $this->runCommand(['command' => 'hosting-cli', 'hosting' => 'acquia'], new HostingCliCommand());

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('{"ok":true}', $tester->getDisplay());

    $call = $this->getCliCalls()[0];
    $this->assertSame(['example-key', 'example-secret'], [$call['environment']['ACLI_KEY'], $call['environment']['ACLI_SECRET']]);
    $this->assertStringStartsWith(realpath('cache') . '/acli-config-', $call['directory']);
    $this->assertSame([], glob('cache/*'));
  }

  #[DataProvider('dataProviderMissingLogin')]
  public function testMissingLogin(string $hosting, string $env, string $expected): void {
    file_put_contents('.env', $env);

    $tester = $this->runCommand(['command' => 'hosting-cli', 'hosting' => $hosting], new HostingCliCommand());

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString(str_replace(' ', '', $expected), (string) preg_replace('/\s+/', '', $tester->getErrorOutput()), 'The console wraps a long message.');
  }

  public static function dataProviderMissingLogin(): array {
    return [
      'Lagoon' => ['lagoon', '', 'VORTEX_HOSTING_LAGOON_PROJECT is required to reach Lagoon, but it has no value.'],
      'Acquia' => ['acquia', '', 'Required to reach Acquia, but without a value: VORTEX_HOSTING_ACQUIA_KEY, VORTEX_HOSTING_ACQUIA_SECRET.'],
      'Acquia without a secret' => ['acquia', 'VORTEX_HOSTING_ACQUIA_KEY=example', 'without a value: VORTEX_HOSTING_ACQUIA_SECRET.'],
    ];
  }

}
