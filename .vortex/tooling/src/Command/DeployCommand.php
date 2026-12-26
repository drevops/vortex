<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use AlexSkrypnyk\Prompty\Prompty;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Hosting;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Decision\PlaceType;
use DrevOps\VortexTooling\Decision\Reach;
use DrevOps\VortexTooling\Decision\Reason;
use DrevOps\VortexTooling\EnvironmentName;
use DrevOps\VortexTooling\HostingCli\HostingCliException;
use DrevOps\VortexTooling\HostingEnvironment;
use DrevOps\VortexTooling\HttpClient;
use DrevOps\VortexTooling\LagoonWebhook;
use DrevOps\VortexTooling\Questions;
use DrevOps\VortexTooling\Setting;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

/**
 * Puts a branch on an environment.
 *
 * It moves code, never data.
 */
#[AsCommand('deploy', 'Put a branch on an environment')]
class DeployCommand extends VortexCommand {

  use DeployArtifactTrait;
  use EnvironmentsTrait;

  /**
   * Ways to deploy, in the order in which they run.
   */
  const TYPES = ['artifact', 'webhook', 'lagoon'];

  /**
   * Type that deploys nothing.
   */
  const TYPE_NONE = 'none';

  /**
   * Branch to push an artifact of a tag to, with a token of Git Artifact.
   */
  const TAG_BRANCH = 'deployment/[tags:-]';

  /**
   * Names of the ways to deploy.
   *
   * @var list<string>
   */
  #[Setting('VORTEX_DEPLOY_TYPES', 'Ways to deploy: artifact, webhook, lagoon. Or none, to deploy nothing', option: 'type')]
  protected array $types = [];

  #[Setting('VORTEX_DEPLOY_BRANCH', 'Branch to deploy, when the command line names none. Empty for the current Git branch')]
  protected string $branch = '';

  #[Setting('VORTEX_DEPLOY_MODE', 'What is deployed: branch or tag')]
  protected string $mode = 'branch';

  #[Setting('VORTEX_DEPLOY_PR', "Number of the pull request to deploy, without 'pr-'")]
  protected string $pr = '';

  #[Setting('VORTEX_DEPLOY_PR_HEAD', 'Commit of the pull request. Empty for the newest one of its branch')]
  protected string $prHead = '';

  #[Setting('VORTEX_DEPLOY_PR_BASE_BRANCH', 'Branch that the pull request is for')]
  protected string $prBaseBranch = 'develop';

  /**
   * Labels of the pull request.
   *
   * @var list<string>
   */
  #[Setting('VORTEX_DEPLOY_PR_LABELS', 'Labels that the pull request has')]
  protected array $prLabels = [];

  #[Setting('VORTEX_DEPLOY_ALLOW_LABEL', 'Label that a pull request needs to be deployed. Empty for none')]
  protected string $allowLabel = '';

  #[Setting('VORTEX_DEPLOY_SKIP', 'Deploy nothing. Any value except an empty one and 0 does')]
  protected string $skip = '';

  #[Setting('VORTEX_DEPLOY_ALLOW_SKIP', 'Use the 2 lists of what to skip. Any value except an empty one and 0 does')]
  protected string $allowSkip = '';

  /**
   * Pull requests to skip.
   *
   * @var list<string>
   */
  #[Setting('VORTEX_DEPLOY_SKIP_PRS', 'Numbers of the pull requests to skip')]
  protected array $skipPrs = [];

  /**
   * Branches to skip.
   *
   * @var list<string>
   */
  #[Setting('VORTEX_DEPLOY_SKIP_BRANCHES', 'Names of the branches to skip')]
  protected array $skipBranches = [];

  #[Setting('VORTEX_DEPLOY_WEBHOOK_URL', 'URL to call. Needed only for the webhook type')]
  protected string $webhookUrl = '';

  #[Setting('VORTEX_DEPLOY_WEBHOOK_METHOD', 'HTTP method of the call', secret: FALSE)]
  protected string $webhookMethod = 'GET';

  #[Setting('VORTEX_DEPLOY_WEBHOOK_RESPONSE_STATUS', 'HTTP status that means success', secret: FALSE)]
  protected int $webhookStatus = 200;

  #[Setting('VORTEX_DEPLOY_LAGOON_WEBHOOK_TOKEN', 'Token that signs the event for Lagoon. Empty to use the Lagoon CLI')]
  protected string $lagoonWebhookToken = '';

  #[Setting('VORTEX_DEPLOY_LAGOON_WEBHOOK_ENDPOINT', "URL of Lagoon's webhook handler", secret: FALSE)]
  protected string $lagoonWebhookEndpoint = 'https://webhook.amazeeio.cloud/';

  #[Setting('VORTEX_DEPLOY_LAGOON_WEBHOOK_GIT_URL', "Git URL that the Lagoon project has. Empty for the one of Git's 'origin'", secret: FALSE)]
  protected string $lagoonGitUrl = '';

  #[Setting('VORTEX_DEPLOY_LAGOON_FAIL_ENV_LIMIT_EXCEEDED', 'Fail when the Lagoon CLI reports that the project cannot have more environments')]
  protected bool $isLimitFailure = FALSE;

  /**
   * The word after '--to', or an empty string without it.
   */
  protected string $to = '';

  /**
   * Why nothing is deployed, or an empty string if something is.
   */
  protected string $skipReason = '';

  /**
   * Constructs the command.
   *
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   */
  public function __construct(protected HttpClient $http = new HttpClient()) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    parent::configure();

    $this->addArgument('branch', InputArgument::OPTIONAL, 'Branch to deploy. The default is VORTEX_DEPLOY_BRANCH, then the current Git branch');
    $this->addOption('to', NULL, InputOption::VALUE_REQUIRED, 'Environment to put the branch on: prod, stage, uat, dev, or what the hosting calls it');
  }

  /**
   * {@inheritdoc}
   */
  protected function startup(): array {
    $problems = parent::startup();
    $argument = $this->input->getArgument('branch');
    $to = $this->input->getOption('to');
    $current_branch = $this->runGit('symbolic-ref', '--short', '-q', 'HEAD');

    $this->to = is_string($to) ? $to : '';
    $this->types = array_values(array_unique($this->types));
    $this->branch = is_string($argument) ? $argument : ($this->branch === '' ? $current_branch : $this->branch);
    $this->skipReason = $this->findSkipReason();

    if ($this->skipReason !== '') {
      return $problems;
    }

    if ($argument === '' || $to === '') {
      $problems[] = 'The branch and the environment after --to cannot be empty.';
    }

    if (preg_match('/^-|[\s[:cntrl:]]/', $this->branch) === 1) {
      $problems[] = 'The name of the branch is not valid.';
    }

    if (!in_array($this->mode, ['branch', 'tag'], TRUE)) {
      $problems[] = sprintf('VORTEX_DEPLOY_MODE must be branch or tag, but it is "%s".', $this->mode);
    }

    if ($this->pr !== '' && !ctype_digit($this->pr)) {
      $problems[] = sprintf('VORTEX_DEPLOY_PR must be a number, but it is "%s".', $this->pr);
    }

    if ($this->types === []) {
      $problems[] = sprintf('VORTEX_DEPLOY_TYPES is required, but it has no value. Use %s.', implode(', ', self::TYPES));
    }

    foreach (array_diff($this->types, self::TYPES) as $type) {
      $problems[] = sprintf('VORTEX_DEPLOY_TYPES has an unknown type "%s". Use %s.', $type, implode(', ', self::TYPES));
    }

    if ($this->hasType('artifact')) {
      array_push($problems, ...$this->checkArtifact());

      // CI can check out a commit without its branch.
      $is_named = is_string($argument) || ($this->to !== '' && $this->hosting === 'acquia' && $current_branch !== '');

      if ($is_named && $this->branch !== $current_branch) {
        $problems[] = sprintf('An artifact holds the checked-out code, which is %s. Check out "%s" and build it first.', $current_branch === '' ? 'not on a branch' : sprintf('the branch "%s"', $current_branch), $this->branch);
      }
    }

    if ($this->hasType('webhook') && $this->webhookUrl === '') {
      $problems[] = 'VORTEX_DEPLOY_WEBHOOK_URL is required to call a webhook, but it has no value.';
    }

    if ($this->isLagoonDeployed()) {
      array_push($problems, ...$this->checkLagoon());
    }

    // Only the name of the pushed branch can be given to Acquia.
    if ($this->to !== '' && $this->hosting === 'acquia' && ($this->branch === '' || str_contains($this->getPushedBranch(), '['))) {
      $problems[] = '--to needs the name of a branch, so it cannot be used for a tag, or when VORTEX_DEPLOY_ARTIFACT_DST_BRANCH has a token other than [branch].';
    }

    return $problems;
  }

  /**
   * Checks the settings of a deployment to Lagoon.
   *
   * @return list<string>
   *   Every problem, each naming its variable.
   */
  protected function checkLagoon(): array {
    $problems = [];

    if ($this->branch === '') {
      $problems[] = 'There is no branch to deploy. Name it, or set VORTEX_DEPLOY_BRANCH.';
    }

    if ($this->lagoonWebhookToken === '') {
      return $problems;
    }

    if ($this->lagoonGitUrl === '') {
      // 'git remote get-url' can give a URL that only works on this computer.
      $this->lagoonGitUrl = LagoonWebhook::convertRemote($this->runGit('config', '--get', 'remote.origin.url'));
    }

    if ($this->lagoonGitUrl === '') {
      $problems[] = "VORTEX_DEPLOY_LAGOON_WEBHOOK_GIT_URL is required, because Git's 'origin' does not have the URL of a Git host. Set it to the Git URL of the Lagoon project.";
    }

    return $problems;
  }

  /**
   * Finds out why nothing should be deployed.
   *
   * @return string
   *   The reason, or an empty string to deploy.
   */
  protected function findSkipReason(): string {
    $is_listed = !in_array($this->allowSkip, ['', '0'], TRUE);

    return match (TRUE) {
      !in_array($this->skip, ['', '0'], TRUE) => 'VORTEX_DEPLOY_SKIP is set.',
      $this->types === [self::TYPE_NONE] => 'The type is "none".',
      $is_listed && $this->pr !== '' && in_array($this->pr, $this->skipPrs, TRUE) => sprintf('VORTEX_DEPLOY_SKIP_PRS has the pull request %s.', $this->pr),
      $is_listed && $this->branch !== '' && in_array($this->branch, $this->skipBranches, TRUE) => sprintf('VORTEX_DEPLOY_SKIP_BRANCHES has the branch "%s".', $this->branch),
      $this->allowLabel !== '' && $this->pr !== '' && !in_array($this->allowLabel, $this->prLabels, TRUE) => sprintf('The pull request %s does not have the label "%s".', $this->pr, $this->allowLabel),
      $this->types === ['lagoon'] && $this->mode === 'tag' => 'Lagoon cannot deploy a tag.',
      default => '',
    };
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    if ($this->skipReason !== '') {
      return parent::collectFacts();
    }

    if ($this->to === '') {
      return new Facts(Operation::Deploy, Location::detect($this->variables->all()));
    }

    return match ($this->getHosting()) {
      Hosting::None => $this->createFacts(),
      Hosting::Lagoon => $this->createFacts(is_other: $this->isOtherEnvironment()),
      Hosting::Acquia => $this->createFacts($this->findSlot()),
    };
  }

  /**
   * Creates the facts about the environment after '--to'.
   *
   * @param \DrevOps\VortexTooling\Decision\Reach $reach
   *   Whether the environment was found.
   * @param bool $is_other
   *   Whether it is not the branch's own environment on Lagoon.
   *
   * @return \DrevOps\VortexTooling\Decision\Facts
   *   The facts.
   */
  protected function createFacts(Reach $reach = Reach::Available, bool $is_other = FALSE): Facts {
    return new Facts(Operation::Deploy, Location::detect($this->variables->all()), hosting: $this->getHosting(), place: PlaceType::Environment, placeReach: $reach, isPlaceNamed: TRUE, isOtherEnvironment: $is_other);
  }

  /**
   * Finds the Acquia environment that gets the branch.
   *
   * @return \DrevOps\VortexTooling\Decision\Reach
   *   Whether 1, several or no environments match. A person can also choose
   *   when no environment runs the branch that was named.
   */
  protected function findSlot(): Reach {
    $name = new EnvironmentName($this->to);
    $reach = $this->findEnvironment($name);

    return $reach === Reach::Missing && !$name->isRole() && $this->to === $this->branch ? Reach::Ambiguous : $reach;
  }

  /**
   * Checks whether '--to' names another environment than the branch's own.
   *
   * @return bool
   *   TRUE if it does. Only the name of a role needs the login of Lagoon.
   */
  protected function isOtherEnvironment(): bool {
    $name = new EnvironmentName($this->to);

    if (!$name->isRole()) {
      return $this->to !== $this->getLagoonEnvironment();
    }

    $this->findEnvironment($name);

    return !in_array($this->getLagoonEnvironment(), array_column($this->environments->find($name), 'name'), TRUE);
  }

  /**
   * {@inheritdoc}
   */
  protected function ask(Decision $decision, Facts $facts): ?Facts {
    $is_chosen = $this->environments->find($this->environmentName) === [] ? $this->chooseSlot() : $this->chooseEnvironment();

    return $is_chosen ? $this->createFacts() : NULL;
  }

  /**
   * Asks a person which of all the environments gets the branch.
   *
   * @return bool
   *   TRUE if the person chose one.
   */
  protected function chooseSlot(): bool {
    $environments = array_values($this->environments->all());

    if ($environments === []) {
      return FALSE;
    }

    Questions::drawOn($this->output);
    $answer = Prompty::select(sprintf('No environment runs "%s". Which one should?', $this->branch), array_map(static fn(HostingEnvironment $environment): string => $environment->describe(), $environments));
    $this->environment = $answer === NULL ? NULL : $environments[(int) $answer];

    return $this->environment instanceof HostingEnvironment;
  }

  /**
   * {@inheritdoc}
   */
  protected function explain(Decision $decision): string {
    return match ($decision->reason) {
      Reason::ChooseEnvironment, Reason::NoSuchPlace => $this->explainEnvironment('to'),
      Reason::NotConfigured => 'VORTEX_HOSTING is required for --to, but it has no value. Set it to lagoon or acquia.',
      default => parent::explain($decision),
    };
  }

  /**
   * {@inheritdoc}
   */
  protected function describe(Decision $decision, Facts $facts): array {
    $details = parent::describe($decision, $facts);

    if ($this->skipReason !== '') {
      return $details;
    }

    $details['Deploys'] = match (TRUE) {
      $this->pr !== '' => sprintf('pull request %s, branch %s', $this->pr, $this->branch),
      $this->mode === 'tag' => 'the current tag',
      default => 'branch ' . $this->branch,
    };
    $details['With'] = implode(', ', $this->types);

    if ($this->hasType('artifact')) {
      $details['Code from'] = $this->artifactSource;
    }

    if ($this->environment instanceof HostingEnvironment && $this->getHosting() === Hosting::Acquia) {
      $details['To'] = $this->environment->describe();
      $details['Replaces'] = $this->isBranchOnSlot() ? 'nothing: the environment runs this branch already' : ($this->environment->branch === '' ? 'the code of the environment' : 'branch ' . $this->environment->branch);
      $details['Keeps'] = 'the database and files of the environment';
    }

    return $details;
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    if ($this->skipReason !== '') {
      $this->output->writeln(OutputFormatter::escape('Nothing is deployed. ' . $this->skipReason));

      return;
    }

    $slot = $this->getHosting() === Hosting::Acquia ? $this->environment : NULL;

    if ($this->hasType('artifact')) {
      $this->addArtifactSteps($slot instanceof HostingEnvironment ? $this->getPushedBranch() : $this->getArtifactBranch(), $slot instanceof HostingEnvironment);
    }

    if ($this->hasType('webhook')) {
      $this->step('call-webhook', 'Call the deployment webhook', $this->callWebhook(...), 'what the webhook deploys');
    }

    if ($this->isLagoonDeployed()) {
      $this->addLagoonStep();
    }
    elseif ($this->hasType('lagoon')) {
      $this->output->writeln('Lagoon cannot deploy a tag, so the "lagoon" type is left out.');
    }

    if ($slot instanceof HostingEnvironment && !$this->isBranchOnSlot()) {
      $this->addSwitchStep($slot);
    }
  }

  /**
   * Adds the step that deploys to Lagoon.
   */
  protected function addLagoonStep(): void {
    $environment = $this->getLagoonEnvironment();
    // A problem with the login has to stop the command before its approval.
    $target = $this->lagoonWebhookToken === '' ? $this->createLagoonCli() : new LagoonWebhook($this->http, $this->lagoonWebhookEndpoint, $this->lagoonWebhookToken, $this->lagoonGitUrl);
    $description = sprintf('Start the deployment of "%s" on Lagoon with %s', $environment, $target instanceof LagoonWebhook ? 'its webhook' : 'its CLI');

    $this->step('deploy-lagoon', $description, function () use ($environment, $target): void {
      try {
        $this->pr === '' ? $target->deployBranch($this->branch) : $target->deployPullRequest((int) $this->pr, $this->prBaseBranch, $this->branch, $this->prHead === '' ? 'origin/' . $this->branch : $this->prHead);
      }
      catch (HostingCliException $exception) {
        if ($this->isLimitFailure || stripos($exception->getMessage(), 'would exceed') === FALSE) {
          throw $exception;
        }

        $this->output->writeln('<comment>Nothing was deployed: the Lagoon project cannot have more environments. Set VORTEX_DEPLOY_LAGOON_FAIL_ENV_LIMIT_EXCEEDED=1 to fail instead.</comment>');

        return;
      }

      $this->output->writeln(OutputFormatter::escape(sprintf('Lagoon started the deployment of "%s".', $environment)));
    }, sprintf('the Lagoon environment "%s"', $environment));
  }

  /**
   * Adds the step that puts the branch on an Acquia environment.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   */
  protected function addSwitchStep(HostingEnvironment $environment): void {
    $branch = $this->getPushedBranch();
    $cli = $this->createAcquiaCli();

    $this->step('switch-code', sprintf('Put the branch "%s" on the environment "%s"', $branch, $environment->name), static fn() => $cli->switchCode($environment->id, $branch), sprintf('the code of the environment "%s"', $environment->name));
  }

  /**
   * Calls the webhook.
   */
  protected function callWebhook(): void {
    $response = $this->http->request($this->webhookMethod, $this->webhookUrl);

    if ($response->status !== $this->webhookStatus) {
      throw new \RuntimeException(sprintf('The deployment webhook gave the status %s, and not %d.', $response->describe(), $this->webhookStatus));
    }
  }

  /**
   * Checks whether a type is used.
   *
   * @param string $type
   *   The type.
   *
   * @return bool
   *   TRUE if it is.
   */
  protected function hasType(string $type): bool {
    return in_array($type, $this->types, TRUE);
  }

  /**
   * Checks whether something is deployed to Lagoon.
   *
   * @return bool
   *   TRUE unless the type is not used, or a tag is deployed.
   */
  protected function isLagoonDeployed(): bool {
    return $this->hasType('lagoon') && $this->mode !== 'tag';
  }

  /**
   * Gets the name of the branch's own environment on Lagoon.
   *
   * @return string
   *   The name.
   */
  protected function getLagoonEnvironment(): string {
    return $this->pr === '' ? $this->branch : 'pr-' . $this->pr;
  }

  /**
   * Gets the branch to push an artifact to.
   *
   * @return string
   *   The branch, which can have tokens of Git Artifact.
   */
  protected function getArtifactBranch(): string {
    return $this->mode === 'tag' ? self::TAG_BRANCH : $this->artifactBranch;
  }

  /**
   * Gets the name that the deployed branch has in the hosting's repository.
   *
   * @return string
   *   The name. It has a token if the name is not known.
   */
  protected function getPushedBranch(): string {
    return str_replace('[branch]', $this->branch, $this->getArtifactBranch());
  }

  /**
   * Checks whether the environment runs the branch already.
   *
   * Acquia then deploys the code when it is pushed.
   *
   * @return bool
   *   TRUE if it does.
   */
  protected function isBranchOnSlot(): bool {
    return $this->environment?->branch === $this->getPushedBranch();
  }

}
