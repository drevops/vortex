<?php

declare(strict_types=1);

namespace DrevOps\Vortex\Tests\Functional;

use AlexSkrypnyk\File\File;
use DrevOps\Vortex\Tests\Traits\Subtests\SubtestAhoyTrait;
use DrevOps\Vortex\Tests\Traits\Subtests\SubtestDeploymentTrait;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests deployment workflows.
 */
class DeploymentTest extends FunctionalTestCase {

  use SubtestAhoyTrait;
  use SubtestDeploymentTrait;

  protected function setUp(): void {
    parent::setUp();

    static::$sutEnv = [];
    static::$sutPrompts = [];

    $this->dockerCleanup();
  }

  #[Group('p3')]
  public function testDeployment(): void {
    $this->logStepStart();

    static::$sutEnv = [
      'VORTEX_CUSTOMIZER_INSTALL_IS_DEMO' => '1',
    ];

    $this->logSubstep('Prepare SUT without full build (structure only)');
    $this->prepareSut();
    $this->createInstalledDependenciesStub();

    $this->logSubstep('Run webhook deployment');
    $this->cmd('./vendor/bin/vortex deploy --yes', [
      '* [ OK ] call-webhook',
    ], txt: 'Webhook deployment should complete successfully', env: [
      'SHELL_VERBOSITY' => FALSE,
      'VORTEX_DEPLOY_TYPES' => 'webhook',
      'VORTEX_DEPLOY_WEBHOOK_URL' => 'https://www.example.com',
      'VORTEX_DEPLOY_WEBHOOK_RESPONSE_STATUS' => '200',
    ]);

    $this->logStepFinish();
  }

  #[Group('p4')]
  public function testDeploymentSkipFlags(): void {
    $this->logStepStart();

    static::$sutEnv = [
      'VORTEX_CUSTOMIZER_INSTALL_IS_DEMO' => '1',
    ];

    $this->logSubstep('Prepare SUT without full build (structure only)');
    $this->prepareSut();
    $this->createInstalledDependenciesStub();

    $this->logSubstep('Subtest 1: Run deployment without skip flag set');
    $this->cmd('./vendor/bin/vortex deploy --yes', [
      '* [ OK ] call-webhook',
      '! Nothing is deployed.',
    ], txt: 'Deployment should proceed without skip flag', env: [
      'SHELL_VERBOSITY' => FALSE,
      'VORTEX_DEPLOY_TYPES' => 'webhook',
      'VORTEX_DEPLOY_WEBHOOK_URL' => 'https://www.example.com',
      'VORTEX_DEPLOY_WEBHOOK_RESPONSE_STATUS' => '200',
    ]);

    $this->logSubstep('Subtest 2: Run deployment with ALLOW_SKIP but no skip lists');
    $this->cmd('./vendor/bin/vortex deploy --yes', [
      '* [ OK ] call-webhook',
      '! Nothing is deployed.',
    ], txt: 'Deployment should proceed with ALLOW_SKIP but no specific skip', env: [
      'SHELL_VERBOSITY' => FALSE,
      'VORTEX_DEPLOY_TYPES' => 'webhook',
      'VORTEX_DEPLOY_WEBHOOK_URL' => 'https://www.example.com',
      'VORTEX_DEPLOY_WEBHOOK_RESPONSE_STATUS' => '200',
      'VORTEX_DEPLOY_ALLOW_SKIP' => '1',
    ]);

    $this->logSubstep('Subtest 3: Skip deployment for single PR');
    $this->cmd('./vendor/bin/vortex deploy --yes', [
      '* Nothing is deployed. VORTEX_DEPLOY_SKIP_PRS has the pull request 123.',
      '! call-webhook',
    ], txt: 'Deployment should be skipped for single PR', env: [
      'SHELL_VERBOSITY' => FALSE,
      'VORTEX_DEPLOY_TYPES' => 'webhook',
      'VORTEX_DEPLOY_WEBHOOK_URL' => 'https://www.example.com',
      'VORTEX_DEPLOY_WEBHOOK_RESPONSE_STATUS' => '200',
      'VORTEX_DEPLOY_ALLOW_SKIP' => '1',
      'VORTEX_DEPLOY_PR' => '123',
      'VORTEX_DEPLOY_SKIP_PRS' => '123',
    ]);

    $this->logSubstep('Subtest 4: Skip deployment for PR in comma-separated list');
    $this->cmd('./vendor/bin/vortex deploy --yes', [
      '* Nothing is deployed. VORTEX_DEPLOY_SKIP_PRS has the pull request 123.',
      '! call-webhook',
    ], txt: 'Deployment should be skipped for PR 123 in list', env: [
      'SHELL_VERBOSITY' => FALSE,
      'VORTEX_DEPLOY_TYPES' => 'webhook',
      'VORTEX_DEPLOY_WEBHOOK_URL' => 'https://www.example.com',
      'VORTEX_DEPLOY_WEBHOOK_RESPONSE_STATUS' => '200',
      'VORTEX_DEPLOY_ALLOW_SKIP' => '1',
      'VORTEX_DEPLOY_PR' => '123',
      'VORTEX_DEPLOY_SKIP_PRS' => '123,456,789',
    ]);

    $this->logSubstep('Subtest 5: Allow deployment for PR not in skip list');
    $this->cmd('./vendor/bin/vortex deploy --yes', [
      '* [ OK ] call-webhook',
      '! Nothing is deployed.',
    ], txt: 'Deployment should proceed for PR 999 not in skip list', env: [
      'SHELL_VERBOSITY' => FALSE,
      'VORTEX_DEPLOY_TYPES' => 'webhook',
      'VORTEX_DEPLOY_WEBHOOK_URL' => 'https://www.example.com',
      'VORTEX_DEPLOY_WEBHOOK_RESPONSE_STATUS' => '200',
      'VORTEX_DEPLOY_ALLOW_SKIP' => '1',
      'VORTEX_DEPLOY_PR' => '999',
      'VORTEX_DEPLOY_SKIP_PRS' => '123,456,789',
    ]);

    $this->logSubstep('Subtest 6: Skip deployment for single branch');
    $this->cmd('./vendor/bin/vortex deploy --yes', [
      '* Nothing is deployed. VORTEX_DEPLOY_SKIP_BRANCHES has the branch "feature/test".',
      '! call-webhook',
    ], txt: 'Deployment should be skipped for single branch', env: [
      'SHELL_VERBOSITY' => FALSE,
      'VORTEX_DEPLOY_TYPES' => 'webhook',
      'VORTEX_DEPLOY_WEBHOOK_URL' => 'https://www.example.com',
      'VORTEX_DEPLOY_WEBHOOK_RESPONSE_STATUS' => '200',
      'VORTEX_DEPLOY_ALLOW_SKIP' => '1',
      'VORTEX_DEPLOY_BRANCH' => 'feature/test',
      'VORTEX_DEPLOY_SKIP_BRANCHES' => 'feature/test',
    ]);

    $this->logSubstep('Subtest 7: Skip deployment for branch in comma-separated list');
    $this->cmd('./vendor/bin/vortex deploy --yes', [
      '* Nothing is deployed. VORTEX_DEPLOY_SKIP_BRANCHES has the branch "feature/test".',
      '! call-webhook',
    ], txt: 'Deployment should be skipped for branch in list', env: [
      'SHELL_VERBOSITY' => FALSE,
      'VORTEX_DEPLOY_TYPES' => 'webhook',
      'VORTEX_DEPLOY_WEBHOOK_URL' => 'https://www.example.com',
      'VORTEX_DEPLOY_WEBHOOK_RESPONSE_STATUS' => '200',
      'VORTEX_DEPLOY_ALLOW_SKIP' => '1',
      'VORTEX_DEPLOY_BRANCH' => 'feature/test',
      'VORTEX_DEPLOY_SKIP_BRANCHES' => 'feature/test,hotfix/urgent,project/experimental',
    ]);

    $this->logSubstep('Subtest 8: Allow deployment for branch not in skip list');
    $this->cmd('./vendor/bin/vortex deploy --yes', [
      '* [ OK ] call-webhook',
      '! Nothing is deployed.',
    ], txt: 'Deployment should proceed for branch not in skip list', env: [
      'SHELL_VERBOSITY' => FALSE,
      'VORTEX_DEPLOY_TYPES' => 'webhook',
      'VORTEX_DEPLOY_WEBHOOK_URL' => 'https://www.example.com',
      'VORTEX_DEPLOY_WEBHOOK_RESPONSE_STATUS' => '200',
      'VORTEX_DEPLOY_ALLOW_SKIP' => '1',
      'VORTEX_DEPLOY_BRANCH' => 'develop',
      'VORTEX_DEPLOY_SKIP_BRANCHES' => 'feature/test,hotfix/urgent',
    ]);

    $this->logSubstep('Subtest 9: Run deployment without ALLOW_SKIP despite skip lists');
    $this->cmd('./vendor/bin/vortex deploy --yes', [
      '* [ OK ] call-webhook',
      '! Nothing is deployed.',
    ], txt: 'Deployment should proceed when ALLOW_SKIP is not set', env: [
      'SHELL_VERBOSITY' => FALSE,
      'VORTEX_DEPLOY_TYPES' => 'webhook',
      'VORTEX_DEPLOY_WEBHOOK_URL' => 'https://www.example.com',
      'VORTEX_DEPLOY_WEBHOOK_RESPONSE_STATUS' => '200',
      'VORTEX_DEPLOY_PR' => '123',
      'VORTEX_DEPLOY_SKIP_PRS' => '123',
      'VORTEX_DEPLOY_BRANCH' => 'feature/test',
      'VORTEX_DEPLOY_SKIP_BRANCHES' => 'feature/test',
    ]);

    $this->logStepFinish();
  }

  #[Group('p5')]
  public function testDeploymentArtifact(): void {
    $this->logStepStart();

    static::$sutEnv = [
      'VORTEX_CUSTOMIZER_INSTALL_IS_DEMO' => '1',
    ];
    static::$sutPrompts = [
      'deploy_types' => ['artifact'],
    ];

    $this->logSubstep('Prepare SUT with full build');
    $this->prepareSut();
    $this->adjustAhoyForUnmountedVolumes();

    $this->logSubstep('Build site');
    $this->subtestAhoyBuild();
    $this->syncToHost();

    $this->logSubstep('Prepare deployment directories');
    $src_dir = static::$workspace . '/deployment_src';
    $remote_dir = static::$workspace . '/deployment_remote';

    $this->prepareDeploymentSource($src_dir);
    $this->prepareRemoteRepository($remote_dir);

    $this->logSubstep('Copy built codebase to deployment source');
    File::copy(static::$sut . '/.', $src_dir . '/');

    $this->logSubstep('Create excluded directory (should be ignored in artifact)');
    File::mkdir($src_dir . '/web/themes/custom/star_wars/node_modules');
    File::dump($src_dir . '/web/themes/custom/star_wars/node_modules/test.txt', '');

    $this->logSubstep('Run artifact deployment');
    $this->cmd('./vendor/bin/vortex deploy --yes', [
      '* [ OK ] prepare-artifact',
      '* [ OK ] push-artifact',
    ], txt: 'Artifact deployment should complete successfully', env: [
      'SHELL_VERBOSITY' => FALSE,
      'VORTEX_DEPLOY_TYPES' => 'artifact',
      'VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE' => $remote_dir . '/.git',
      'VORTEX_DEPLOY_ARTIFACT_ROOT' => static::$sut,
      'VORTEX_DEPLOY_ARTIFACT_SRC' => $src_dir,
      'VORTEX_DEPLOY_ARTIFACT_GIT_USER_EMAIL' => 'testuser@example.com',
      // The remote is a local path, so the push opens no SSH connection.
      'VORTEX_DEPLOY_ARTIFACT_SSH_FILE' => 'false',
      'VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING' => '1',
    ]);

    $this->logSubstep('Assert deployment files in remote repository');
    $this->assertDeploymentFilesPresent($remote_dir);

    $this->logStepFinish();
  }

}
