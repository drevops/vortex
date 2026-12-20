<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\Tests\Exceptions\QuitSuccessException;
use DrevOps\VortexTooling\Tests\Exceptions\QuitErrorException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[Group('deploy')]
#[RunTestsInSeparateProcesses]
class DeployLagoonTest extends UnitTestCase {

  protected function setUp(): void {
    parent::setUp();

    // Create SSH key file that the script expects.
    mkdir(self::$tmp . '/.ssh', 0700, TRUE);
    file_put_contents(self::$tmp . '/.ssh/id_rsa', 'test-key');

    $this->envSetMultiple([
      'LAGOON_PROJECT' => 'test-project',
      'VORTEX_DEPLOY_BRANCH' => 'develop',
      'HOME' => self::$tmp,
      'VORTEX_LAGOONCLI_PATH' => self::$tmp,
      // String-based variables.
      'VORTEX_DEPLOY_PR' => '',
      'VORTEX_DEPLOY_PR_HEAD' => '',
      'VORTEX_DEPLOY_SSH_FINGERPRINT' => '',
      'VORTEX_SSH_FINGERPRINT' => '',
      // Boolean-based variables.
      'VORTEX_DEPLOY_LAGOON_FAIL_ENV_LIMIT_EXCEEDED' => '0',
    ]);
  }

  public function testMissingLagoonProject(): void {
    // Set branch to non-empty to pass the branch/PR check.
    $this->envSet('VORTEX_DEPLOY_BRANCH', 'develop');
    $this->envUnset('LAGOON_PROJECT');

    $this->runScriptError('src/vortex-deploy-lagoon', 'Missing required value for VORTEX_DEPLOY_LAGOON_PROJECT, LAGOON_PROJECT');
  }

  public function testMissingBranchAndPr(): void {
    $this->envSet('VORTEX_DEPLOY_BRANCH', '');
    $this->envSet('VORTEX_DEPLOY_PR', '');

    $this->runScriptError('src/vortex-deploy-lagoon', 'Missing required value for VORTEX_DEPLOY_BRANCH or VORTEX_DEPLOY_PR');
  }

  public function testDestroyAction(): void {
    $this->envSet('VORTEX_DEPLOY_ACTION', 'destroy');

    // Create a fake lagoon binary to satisfy command_path check.
    $this->createFakeLagoonBinary();

    $this->mockQuit(0);

    $this->expectException(QuitSuccessException::class);

    $this->mockPassthru([
      'cmd' => $this->getSetupSshPath(),
      'output' => 'SSH setup complete',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonConfigAddCommand(),
      'output' => 'Config added',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getVersionCommand(),
      'output' => 'v0.32.0',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand('whoami'),
      'output' => 'tester',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand("delete environment --environment 'develop'"),
      'output' => 'Environment deleted',
      'result_code' => 0,
    ]);

    $output = $this->runScript('src/vortex-deploy-lagoon');

    $this->assertStringContainsString('Started Lagoon deployment.', $output);
    $this->assertStringContainsString('Destroying environment: project test-project, branch: develop.', $output);
    $this->assertStringContainsString('Finished Lagoon deployment.', $output);
  }

  public function testBranchFreshDeployment(): void {
    $this->createFakeLagoonBinary();

    $this->mockQuit(0);

    $this->expectException(QuitSuccessException::class);

    $this->mockPassthru([
      'cmd' => $this->getSetupSshPath(),
      'output' => 'SSH setup complete',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonConfigAddCommand(),
      'output' => 'Config added',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getVersionCommand(),
      'output' => 'v0.32.0',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand('whoami'),
      'output' => 'tester',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand('list environments --output-json --pretty'),
      'output' => '{"data":[{"name":"main","deploytype":"branch"}]}',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand("deploy branch --branch 'develop'"),
      'output' => 'Deploy queued',
      'result_code' => 0,
    ]);

    $output = $this->runScript('src/vortex-deploy-lagoon');

    $this->assertStringContainsString('Started Lagoon deployment.', $output);
    $this->assertStringContainsString('Configured Lagoon instance.', $output);
    $this->assertStringContainsString('Discovering existing environments for branch deployments.', $output);
    $this->assertStringContainsString('Discovered 1 existing branch environment(s).', $output);
    $this->assertStringContainsString('Deploying environment: project test-project, branch: develop.', $output);
    $this->assertStringContainsString('Finished Lagoon deployment.', $output);
  }

  public function testBranchRedeployment(): void {
    $this->createFakeLagoonBinary();

    $this->mockQuit(0);

    $this->expectException(QuitSuccessException::class);

    $this->mockPassthru([
      'cmd' => $this->getSetupSshPath(),
      'output' => 'SSH setup complete',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonConfigAddCommand(),
      'output' => 'Config added',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getVersionCommand(),
      'output' => 'v0.32.0',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand('whoami'),
      'output' => 'tester',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand('list environments --output-json --pretty'),
      'output' => '{"data":[{"name":"develop","deploytype":"branch"}]}',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand("list variables --environment 'develop' --reveal --output-json"),
      'output' => '{"data":[{"name":"OTHER_VARIABLE","value":"other","scope":"global"}]}',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand("add variable --environment 'develop' --name VORTEX_PROVISION_OVERRIDE_DB --value '0' --scope global"),
      'output' => 'Variable added',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand("deploy latest --environment 'develop'"),
      'output' => 'Deploy queued',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand("delete variable --environment 'develop' --name VORTEX_PROVISION_OVERRIDE_DB"),
      'output' => 'Variable deleted',
      'result_code' => 0,
    ]);

    $output = $this->runScript('src/vortex-deploy-lagoon');

    $this->assertStringContainsString('Found already deployed environment for branch "develop".', $output);
    $this->assertStringContainsString('No existing database import override flag found.', $output);
    $this->assertStringContainsString('Adding a database import override flag with value 0.', $output);
    $this->assertStringContainsString('Redeploying environment: project test-project, branch: develop.', $output);
    $this->assertStringContainsString('Removing a database import override flag.', $output);
    $this->assertStringContainsString('Finished Lagoon deployment.', $output);
  }

  public function testBranchRedeploymentWithDbOverride(): void {
    $this->envSet('VORTEX_DEPLOY_ACTION', 'deploy_override_db');
    $this->createFakeLagoonBinary();

    $this->mockQuit(0);

    $this->expectException(QuitSuccessException::class);

    $this->mockPassthru([
      'cmd' => $this->getSetupSshPath(),
      'output' => 'SSH setup complete',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonConfigAddCommand(),
      'output' => 'Config added',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getVersionCommand(),
      'output' => 'v0.32.0',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand('whoami'),
      'output' => 'tester',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand('list environments --output-json --pretty'),
      'output' => '{"data":[{"name":"develop","deploytype":"branch"}]}',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand("list variables --environment 'develop' --reveal --output-json"),
      'output' => '{"data":[{"name":"VORTEX_PROVISION_OVERRIDE_DB","value":"0","scope":"build"}]}',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand("update variable --environment 'develop' --name VORTEX_PROVISION_OVERRIDE_DB --value '1' --scope 'build'"),
      'output' => 'Variable updated',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand("deploy latest --environment 'develop'"),
      'output' => 'Deploy queued',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand("update variable --environment 'develop' --name VORTEX_PROVISION_OVERRIDE_DB --value '0' --scope 'build'"),
      'output' => 'Variable updated',
      'result_code' => 0,
    ]);

    $output = $this->runScript('src/vortex-deploy-lagoon');

    $this->assertStringContainsString('Found an existing database import override flag with value "0" and scope "build".', $output);
    $this->assertStringContainsString('Updating a database import override flag to 1.', $output);
    $this->assertStringContainsString('Waiting for deployment to be queued.', $output);
    $this->assertStringContainsString('Restoring a database import override flag to 0.', $output);
    $this->assertStringContainsString('Finished Lagoon deployment.', $output);
  }

  public function testPrFreshDeployment(): void {
    $this->envSetMultiple([
      'VORTEX_DEPLOY_PR' => '123',
      'VORTEX_DEPLOY_PR_HEAD' => 'abc123',
      'VORTEX_DEPLOY_BRANCH' => 'feature-branch',
    ]);
    $this->createFakeLagoonBinary();

    $this->mockQuit(0);

    $this->expectException(QuitSuccessException::class);

    $this->mockPassthru([
      'cmd' => $this->getSetupSshPath(),
      'output' => 'SSH setup complete',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonConfigAddCommand(),
      'output' => 'Config added',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getVersionCommand(),
      'output' => 'v0.32.0',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand('whoami'),
      'output' => 'tester',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand('list environments --output-json --pretty'),
      'output' => '{"data":[{"name":"pr-456","deploytype":"pullrequest"}]}',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand("deploy pullrequest --number '123' --base-branch-name 'develop' --base-branch-ref 'origin/develop' --head-branch-name 'feature-branch' --head-branch-ref 'abc123' --title 'pr-123'"),
      'output' => 'Deploy queued',
      'result_code' => 0,
    ]);

    $output = $this->runScript('src/vortex-deploy-lagoon');

    $this->assertStringContainsString('Started Lagoon deployment.', $output);
    $this->assertStringContainsString('Discovering existing environments for pullrequest deployments.', $output);
    $this->assertStringContainsString('Deploying environment: project test-project, PR: 123.', $output);
    $this->assertStringContainsString('Finished Lagoon deployment.', $output);
  }

  public function testPrRedeployment(): void {
    $this->envSetMultiple([
      'VORTEX_DEPLOY_PR' => '123',
      'VORTEX_DEPLOY_PR_HEAD' => 'abc123',
      'VORTEX_DEPLOY_BRANCH' => 'feature-branch',
    ]);
    $this->createFakeLagoonBinary();

    $this->mockQuit(0);

    $this->expectException(QuitSuccessException::class);

    $this->mockPassthru([
      'cmd' => $this->getSetupSshPath(),
      'output' => 'SSH setup complete',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonConfigAddCommand(),
      'output' => 'Config added',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getVersionCommand(),
      'output' => 'v0.32.0',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand('whoami'),
      'output' => 'tester',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand('list environments --output-json --pretty'),
      'output' => '{"data":[{"name":"pr-123","deploytype":"pullrequest"}]}',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand("list variables --environment 'pr-123' --reveal --output-json"),
      'output' => '{"data":[]}',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand("add variable --environment 'pr-123' --name VORTEX_PROVISION_OVERRIDE_DB --value '0' --scope global"),
      'output' => 'Variable added',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand("deploy pullrequest --number '123' --base-branch-name 'develop' --base-branch-ref 'origin/develop' --head-branch-name 'feature-branch' --head-branch-ref 'abc123' --title 'pr-123'"),
      'output' => 'Deploy queued',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand("delete variable --environment 'pr-123' --name VORTEX_PROVISION_OVERRIDE_DB"),
      'output' => 'Variable deleted',
      'result_code' => 0,
    ]);

    $output = $this->runScript('src/vortex-deploy-lagoon');

    $this->assertStringContainsString('Found already deployed environment for PR "123".', $output);
    $this->assertStringContainsString('No existing database import override flag found.', $output);
    $this->assertStringContainsString('Adding a database import override flag with value 0.', $output);
    $this->assertStringContainsString('Redeploying environment: project test-project, PR: 123.', $output);
    $this->assertStringContainsString('Removing a database import override flag.', $output);
    $this->assertStringContainsString('Finished Lagoon deployment.', $output);
  }

  public function testEnvironmentLimitExceeded(): void {
    $this->envSet('VORTEX_DEPLOY_LAGOON_FAIL_ENV_LIMIT_EXCEEDED', '0');
    $this->createFakeLagoonBinary();

    $this->mockQuit(0);

    $this->expectException(QuitSuccessException::class);

    $this->mockPassthru([
      'cmd' => $this->getSetupSshPath(),
      'output' => 'SSH setup complete',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonConfigAddCommand(),
      'output' => 'Config added',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getVersionCommand(),
      'output' => 'v0.32.0',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand('whoami'),
      'output' => 'tester',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand('list environments --output-json --pretty'),
      'output' => '{"data":[{"name":"main","deploytype":"branch"}]}',
      'result_code' => 0,
    ]);

    // Deploy succeeds but output contains "exceed" warning.
    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand("deploy branch --branch 'develop'"),
      'output' => 'Warning: This deployment would exceed the environment limit',
      'result_code' => 0,
    ]);

    $output = $this->runScript('src/vortex-deploy-lagoon');

    $this->assertStringContainsString('Lagoon environment limit exceeded.', $output);
    $this->assertStringContainsString('Ignoring environment limit exceeded error as per configuration.', $output);
    $this->assertStringContainsString('Finished Lagoon deployment.', $output);
  }

  public function testSshSetupFailure(): void {
    $this->createFakeLagoonBinary();

    $this->mockPassthru([
      'cmd' => $this->getSetupSshPath(),
      'output' => 'SSH setup failed',
      'result_code' => 1,
    ]);

    $this->mockQuit(1);

    $this->expectException(QuitErrorException::class);
    $this->expectExceptionCode(1);

    $this->runScript('src/vortex-deploy-lagoon');
  }

  public function testLagoonConfigFailure(): void {
    $this->createFakeLagoonBinary();

    $this->mockPassthru([
      'cmd' => $this->getSetupSshPath(),
      'output' => 'SSH setup complete',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonConfigAddCommand(),
      'output' => 'Config failed',
      'result_code' => 1,
    ]);

    $this->mockQuit(1);

    $this->expectException(QuitErrorException::class);
    $this->expectExceptionCode(1);

    $this->runScript('src/vortex-deploy-lagoon');
  }

  public function testLagoonCliCommandFailure(): void {
    $this->createFakeLagoonBinary();

    $this->mockPassthru([
      'cmd' => $this->getSetupSshPath(),
      'output' => 'SSH setup complete',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonConfigAddCommand(),
      'output' => 'Config added',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getVersionCommand(),
      'output' => 'v0.32.0',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand('whoami'),
      'output' => 'tester',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand('list environments --output-json --pretty'),
      'output' => 'Error: Failed to list environments',
      'result_code' => 2,
    ]);

    $this->mockQuit(1);

    $this->expectException(QuitErrorException::class);
    $this->expectExceptionCode(1);

    $output = $this->runScript('src/vortex-deploy-lagoon');

    $this->assertStringContainsString('[FAIL] Lagoon CLI command', $output);
  }

  public function testLagoonInvalidJsonResponse(): void {
    $this->createFakeLagoonBinary();

    $this->mockQuit(0);

    $this->expectException(QuitSuccessException::class);

    $this->mockPassthru([
      'cmd' => $this->getSetupSshPath(),
      'output' => 'SSH setup complete',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonConfigAddCommand(),
      'output' => 'Config added',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getVersionCommand(),
      'output' => 'v0.32.0',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand('whoami'),
      'output' => 'tester',
      'result_code' => 0,
    ]);

    // List environments returns invalid JSON.
    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand('list environments --output-json --pretty'),
      'output' => 'not valid json',
      'result_code' => 0,
    ]);

    // Fresh deployment since no existing environments found (invalid JSON
    // returns empty array).
    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand("deploy branch --branch 'develop'"),
      'output' => 'Deploy queued',
      'result_code' => 0,
    ]);

    $output = $this->runScript('src/vortex-deploy-lagoon');

    $this->assertStringContainsString('Deploying environment: project test-project, branch: develop.', $output);
    $this->assertStringContainsString('Finished Lagoon deployment.', $output);
  }

  public function testEnvironmentLimitExceededWithFailFlag(): void {
    $this->envSet('VORTEX_DEPLOY_LAGOON_FAIL_ENV_LIMIT_EXCEEDED', '1');
    $this->createFakeLagoonBinary();
    // Set GLOBALS after createFakeLagoonBinary() since setLagoonGlobals()
    // resets it.
    // The script's function uses 'global' keyword to access this value.
    $GLOBALS['deploy_lagoon_fail_when_env_limit_exceeded'] = TRUE;

    $this->mockQuit(1);

    $this->expectException(QuitErrorException::class);
    $this->expectExceptionCode(1);

    $this->mockPassthru([
      'cmd' => $this->getSetupSshPath(),
      'output' => 'SSH setup complete',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonConfigAddCommand(),
      'output' => 'Config added',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getVersionCommand(),
      'output' => 'v0.32.0',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand('whoami'),
      'output' => 'tester',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand('list environments --output-json --pretty'),
      'output' => '{"data":[{"name":"main","deploytype":"branch"}]}',
      'result_code' => 0,
    ]);

    // Deploy returns output containing "exceed".
    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand("deploy branch --branch 'develop'"),
      'output' => 'Warning: This deployment would exceed the environment limit',
      'result_code' => 0,
    ]);

    $output = $this->runScript('src/vortex-deploy-lagoon');

    $this->assertStringContainsString('Lagoon environment limit exceeded.', $output);
  }

  public function testPrRedeploymentWithDbOverride(): void {
    $this->envSetMultiple([
      'VORTEX_DEPLOY_PR' => '123',
      'VORTEX_DEPLOY_PR_HEAD' => 'abc123',
      'VORTEX_DEPLOY_BRANCH' => 'feature-branch',
      'VORTEX_DEPLOY_ACTION' => 'deploy_override_db',
    ]);
    $this->createFakeLagoonBinary();

    $this->mockQuit(0);

    $this->expectException(QuitSuccessException::class);

    $this->mockPassthru([
      'cmd' => $this->getSetupSshPath(),
      'output' => 'SSH setup complete',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonConfigAddCommand(),
      'output' => 'Config added',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getVersionCommand(),
      'output' => 'v0.32.0',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand('whoami'),
      'output' => 'tester',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand('list environments --output-json --pretty'),
      'output' => '{"data":[{"name":"pr-123","deploytype":"pullrequest"}]}',
      'result_code' => 0,
    ]);

    // Read the flag the environment already carries.
    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand("list variables --environment 'pr-123' --reveal --output-json"),
      'output' => '{"data":[{"name":"VORTEX_PROVISION_OVERRIDE_DB","value":"1","scope":"global"}]}',
      'result_code' => 0,
    ]);

    // Borrow the flag for this deployment.
    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand("update variable --environment 'pr-123' --name VORTEX_PROVISION_OVERRIDE_DB --value '1' --scope 'global'"),
      'output' => 'Variable updated',
      'result_code' => 0,
    ]);

    // Deploy PR.
    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand("deploy pullrequest --number '123' --base-branch-name 'develop' --base-branch-ref 'origin/develop' --head-branch-name 'feature-branch' --head-branch-ref 'abc123' --title 'pr-123'"),
      'output' => 'Deploy queued',
      'result_code' => 0,
    ]);

    // Return the flag to the value it was discovered with.
    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand("update variable --environment 'pr-123' --name VORTEX_PROVISION_OVERRIDE_DB --value '1' --scope 'global'"),
      'output' => 'Variable updated',
      'result_code' => 0,
    ]);

    $output = $this->runScript('src/vortex-deploy-lagoon');

    $this->assertStringContainsString('Found already deployed environment for PR "123".', $output);
    $this->assertStringContainsString('Found an existing database import override flag with value "1" and scope "global".', $output);
    $this->assertStringContainsString('Updating a database import override flag to 1.', $output);
    $this->assertStringContainsString('Redeploying environment: project test-project, PR: 123.', $output);
    $this->assertStringContainsString('Waiting for deployment to be queued.', $output);
    $this->assertStringContainsString('Restoring a database import override flag to 1.', $output);
    $this->assertStringContainsString('Finished Lagoon deployment.', $output);
  }

  public function testRedeploymentWithUnreadableVariables(): void {
    $this->createFakeLagoonBinary();

    $this->mockQuit(0);

    $this->expectException(QuitSuccessException::class);

    $this->mockPassthru([
      'cmd' => $this->getSetupSshPath(),
      'output' => 'SSH setup complete',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonConfigAddCommand(),
      'output' => 'Config added',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getVersionCommand(),
      'output' => 'v0.32.0',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand('whoami'),
      'output' => 'tester',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand('list environments --output-json --pretty'),
      'output' => '{"data":[{"name":"develop","deploytype":"branch"}]}',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand("list variables --environment 'develop' --reveal --output-json"),
      'output' => 'Error: permission denied',
      'result_code' => 1,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand("deploy latest --environment 'develop'"),
      'output' => 'Deploy queued',
      'result_code' => 0,
    ]);

    $output = $this->runScript('src/vortex-deploy-lagoon');

    $this->assertStringContainsString('WARNING: Could not read environment variables.', $output);
    $this->assertStringNotContainsString('Adding a database import override flag', $output);
    $this->assertStringNotContainsString('Removing a database import override flag', $output);
    $this->assertStringContainsString('Finished Lagoon deployment.', $output);
  }

  public function testRedeploymentWithMalformedVariables(): void {
    $this->createFakeLagoonBinary();

    $this->mockQuit(0);

    $this->expectException(QuitSuccessException::class);

    $this->mockPassthru([
      'cmd' => $this->getSetupSshPath(),
      'output' => 'SSH setup complete',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonConfigAddCommand(),
      'output' => 'Config added',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getVersionCommand(),
      'output' => 'v0.32.0',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand('whoami'),
      'output' => 'tester',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand('list environments --output-json --pretty'),
      'output' => '{"data":[{"name":"develop","deploytype":"branch"}]}',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand("list variables --environment 'develop' --reveal --output-json"),
      'output' => 'not json',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand("deploy latest --environment 'develop'"),
      'output' => 'Deploy queued',
      'result_code' => 0,
    ]);

    $output = $this->runScript('src/vortex-deploy-lagoon');

    $this->assertStringContainsString('WARNING: Could not read environment variables.', $output);
    $this->assertStringContainsString('Finished Lagoon deployment.', $output);
  }

  public function testDeployDebugSurfacesOutput(): void {
    $this->envSet('VORTEX_DEBUG', '1');
    $this->createFakeLagoonBinary();

    $this->mockQuit(0);

    $this->expectException(QuitSuccessException::class);

    $this->mockPassthru([
      'cmd' => $this->getSetupSshPath(),
      'output' => 'SSH setup complete',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonConfigAddCommand(),
      'output' => 'Config added',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getVersionCommand(),
      'output' => 'v0.32.0',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand('whoami'),
      'output' => 'tester',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand('list environments --output-json --pretty'),
      'output' => '{"data":[]}',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand("deploy branch --branch 'develop'"),
      'output' => 'Deployment of branch develop triggered.',
      'result_code' => 0,
    ]);

    $output = $this->runScript('src/vortex-deploy-lagoon');

    // In debug mode, the raw deploy CLI output is surfaced.
    $this->assertStringContainsString('Deployment of branch develop triggered.', $output);
    $this->assertStringContainsString('Finished Lagoon deployment.', $output);
  }

  public function testDeployFailureSurfacesCliErrorWithoutDebug(): void {
    $this->createFakeLagoonBinary();

    $this->mockPassthru([
      'cmd' => $this->getSetupSshPath(),
      'output' => 'SSH setup complete',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonConfigAddCommand(),
      'output' => 'Config added',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getVersionCommand(),
      'output' => 'v0.32.0',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand('whoami'),
      'output' => 'tester',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand('list environments --output-json --pretty'),
      'output' => '{"data":[]}',
      'result_code' => 0,
    ]);

    // The deploy fails for a reason unrelated to the environment limit.
    $this->mockPassthru([
      'cmd' => $this->getLagoonCommand("deploy branch --branch 'develop'"),
      'output' => 'Error: project test-project has no branch develop',
      'result_code' => 1,
    ]);

    $this->mockQuit(1);

    try {
      $this->runScript('src/vortex-deploy-lagoon');
      $this->fail('Expected the script to quit with an error.');
    }
    catch (QuitErrorException $e) {
      $output = $e->getOutput();
    }

    $this->assertStringContainsString('Lagoon deployment completed with errors.', $output);
    $this->assertStringContainsString('Error: project test-project has no branch develop', $output);
  }

  #[DataProvider('dataProviderFailedRedeployRestoresFlag')]
  public function testFailedRedeployRestoresFlag(array $env_vars, string $environments, string $environment, string $deploy_cmd, string $target): void {
    $this->envSetMultiple($env_vars + ['VORTEX_DEPLOY_ACTION' => 'deploy_override_db']);
    $this->createFakeLagoonBinary();
    $this->mockSleep();

    $this->mockPassthruMultiple([
      ['cmd' => $this->getSetupSshPath(), 'result_code' => 0],
      ['cmd' => $this->getLagoonConfigAddCommand(), 'result_code' => 0],
      ['cmd' => $this->getVersionCommand(), 'result_code' => 0],
      ['cmd' => $this->getLagoonCommand('whoami'), 'output' => 'tester', 'result_code' => 0],
      ['cmd' => $this->getLagoonCommand('list environments --output-json --pretty'), 'output' => $environments, 'result_code' => 0],
      [
        'cmd' => $this->getLagoonCommand(sprintf("list variables --environment '%s' --reveal --output-json", $environment)),
        'output' => '{"data":[{"name":"VORTEX_PROVISION_OVERRIDE_DB","value":"0","scope":"global"}]}',
        'result_code' => 0,
      ],
      ['cmd' => $this->getLagoonCommand(sprintf("update variable --environment '%s' --name VORTEX_PROVISION_OVERRIDE_DB --value '1' --scope 'global'", $environment)), 'result_code' => 0],
      // The deploy fails for a reason unrelated to the environment limit.
      ['cmd' => $this->getLagoonCommand($deploy_cmd), 'output' => 'Error: deployment rejected by policy.', 'result_code' => 1],
      ['cmd' => $this->getLagoonCommand(sprintf("update variable --environment '%s' --name VORTEX_PROVISION_OVERRIDE_DB --value '0' --scope 'global'", $environment)), 'result_code' => 0],
    ]);

    $this->mockQuit(1);

    $output = '';
    try {
      $this->runScript('src/vortex-deploy-lagoon');
      $this->fail('Expected the script to quit with an error.');
    }
    catch (QuitErrorException $e) {
      $output = $e->getOutput();
    }

    $this->assertStringContainsString(sprintf('Redeploying environment: %s.', $target), $output);
    $this->assertStringContainsString('Failed to request the environment redeployment.', $output);
    $this->assertStringContainsString('Restored a database import override flag to 0.', $output);
    $this->assertLessThan((int) strpos($output, 'Lagoon deployment completed with errors.'), (int) strpos($output, 'Restored a database import override flag to 0.'));
    $this->assertStringContainsString('Error: deployment rejected by policy.', $output);
  }

  public static function dataProviderFailedRedeployRestoresFlag(): array {
    return [
      'branch' => [
        [],
        '{"data":[{"name":"develop","deploytype":"branch"}]}',
        'develop',
        "deploy latest --environment 'develop'",
        'project test-project, branch: develop',
      ],
      'pull request' => [
        ['VORTEX_DEPLOY_PR' => '123', 'VORTEX_DEPLOY_PR_HEAD' => 'abc123', 'VORTEX_DEPLOY_BRANCH' => 'feature-branch'],
        '{"data":[{"name":"pr-123","deploytype":"pullrequest"}]}',
        'pr-123',
        "deploy pullrequest --number '123' --base-branch-name 'develop' --base-branch-ref 'origin/develop' --head-branch-name 'feature-branch' --head-branch-ref 'abc123' --title 'pr-123'",
        'project test-project, PR: 123',
      ],
    ];
  }

  protected function getVersionCommand(): string {
    return sprintf("'lagoon' --config-file '%s' --version 2>&1", $this->lagoonConfigFile());
  }

  protected function getSetupSshPath(): string {
    return dirname(__DIR__, 2) . '/src/vortex-setup-ssh';
  }

  protected function getLagoonCommand(string $subcommand): string {
    $ssh_file = self::$tmp . '/.ssh/id_rsa';
    return sprintf(
      "'lagoon' --config-file '%s' --force --skip-update-check --ssh-key '%s' --lagoon 'amazeeio' --project 'test-project' %s 2>&1",
      $this->lagoonConfigFile(),
      $ssh_file,
      $subcommand
    );
  }

  protected function getLagoonConfigAddCommand(): string {
    return sprintf("'lagoon' --config-file '%s' config add --force --lagoon 'amazeeio' --graphql 'https://api.lagoon.amazeeio.cloud/graphql' --hostname 'ssh.lagoon.amazeeio.cloud' --port '32222'", $this->lagoonConfigFile());
  }

  protected function createFakeLagoonBinary(): void {
    // Create a fake lagoon binary in a directory that's in PATH.
    $bin_dir = self::$tmp . '/bin';
    if (!is_dir($bin_dir)) {
      mkdir($bin_dir, 0755, TRUE);
    }

    $lagoon_path = $bin_dir . '/lagoon';
    file_put_contents($lagoon_path, "#!/bin/bash\necho 'fake lagoon'\n");
    chmod($lagoon_path, 0755);

    // Add to PATH so command_path finds it.
    putenv('PATH=' . $bin_dir . ':' . getenv('PATH'));

    // Set global variables that the script's functions access via 'global'.
    // When scripts are included via require, their variables are local to
    // the including function's scope, but functions using 'global' access
    // the actual global scope ($GLOBALS).
    $this->setLagoonGlobals('lagoon');
  }

  protected function setLagoonGlobals(string $lagoon_bin): void {
    $GLOBALS['lagoon_bin'] = $lagoon_bin;
    $GLOBALS['lagoon_instance'] = 'amazeeio';
    $GLOBALS['lagoon_project'] = 'test-project';
    $GLOBALS['lagoon_config_file'] = $this->lagoonConfigFile();
    $GLOBALS['ssh_file'] = self::$tmp . '/.ssh/id_rsa';
    $GLOBALS['deploy_lagoon_fail_when_env_limit_exceeded'] = FALSE;
  }

}
