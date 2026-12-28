<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\ConfigurationCheck;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Finding;
use DrevOps\VortexTooling\HttpResponse;
use DrevOps\VortexTooling\Repository;
use DrevOps\VortexTooling\Rule;
use DrevOps\VortexTooling\Tests\Fixtures\RecordingHttpClient;
use DrevOps\VortexTooling\Variables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the rules about the configuration.
 */
#[CoversClass(ConfigurationCheck::class)]
#[CoversClass(Finding::class)]
#[CoversClass(Repository::class)]
#[CoversClass(Rule::class)]
#[Group('cli')]
class ConfigurationCheckTest extends UnitTestCase {

  const S3 = ['VORTEX_DB_DEPOT' => 's3', 'VORTEX_DB_DEPOT_S3_BUCKET' => 'mysite', 'VORTEX_DB_DEPOT_S3_REGION' => 'my-region'];

  const REGISTRY = ['VORTEX_DB_DEPOT2' => 'registry', 'VORTEX_DB_DEPOT2_REGISTRY_HOST' => 'ghcr.io', 'VORTEX_DB_DEPOT2_REGISTRY_REPOSITORY' => 'myorg/mysite'];

  const FILES = ['VORTEX_FILES_DEPOT' => 's3', 'VORTEX_FILES_PULL_FROM' => 'depot'];

  const PUSH = self::S3 + ['VORTEX_DB_PULL_FROM' => 'depot'];

  const IMAGE = self::S3 + self::REGISTRY + ['VORTEX_DB_PULL_FROM' => 'depot2', 'VORTEX_DB_STORAGE' => 'image'];

  const LAGOON = ['LAGOON_KUBERNETES' => 'lagoon', 'LAGOON_GIT_BRANCH' => 'main', 'LAGOON_ENVIRONMENT_TYPE' => 'production'];

  #[DataProvider('dataProviderSettings')]
  public function testSettings(array $env, array $shell, array $expected): void {
    $findings = (new ConfigurationCheck(new Variables($shell, [], $env)))->findInSettings();

    $this->assertSame(array_keys($expected), array_map(static fn(Finding $finding): string => $finding->rule->value, $findings));

    foreach (array_values($expected) as $index => $text) {
      $this->assertStringContainsString($text, $findings[$index]->text);
    }
  }

  public static function dataProviderSettings(): array {
    $pull = ['VORTEX_DB_PULL_FROM' => 'prod'];
    $raw = ['VORTEX_DB_PUSH_SANITIZE' => '0'];
    $image = ['VORTEX_DB_IMAGE' => 'org/image'];
    $second = ['VORTEX_DB_DEPOT2' => 's3', 'VORTEX_DB_DEPOT2_S3_BUCKET' => 'second'];
    $db2 = ['VORTEX_DB2_ORIGIN' => 'url', 'VORTEX_DB2_PULL_FROM' => 'origin', 'VORTEX_DB2_DEPOT' => 's3'];

    return [
      'nothing' => [[], [], []],
      'raw pull' => [$pull + ['VORTEX_DB_PULL_SANITIZE' => '0', 'VORTEX_FILES_PULL_FROM' => 'prod', 'VORTEX_FILES_PULL_SANITIZE' => '0'], [], []],
      'sanitized pull' => [$pull + ['VORTEX_FILES_PULL_FROM' => 'prod'], [], []],
      'sanitized push' => [self::PUSH + self::FILES, [], []],
      'sanitized push with an image' => [self::IMAGE + self::FILES, [], []],

      'depot-raw' => [self::PUSH + $raw, [], ['depot-raw' => 'Real data can be sent to depot (s3), which developers read. Send only sanitized copies: set VORTEX_DB_PUSH_SANITIZE to 1.']],
      'depot-raw: empty value' => [self::PUSH + ['VORTEX_DB_PUSH_SANITIZE' => ''], [], ['depot-raw' => 'depot (s3)']],
      'depot-raw: files' => [self::PUSH + self::FILES + ['VORTEX_FILES_PUSH_SANITIZE' => '0'], [], ['depot-raw' => 'files depot (s3)']],
      'depot-raw: only the image is read' => [self::IMAGE + $raw + ['VORTEX_DB_PUSH_TO' => 'depot'], [], []],
      'depot-raw: sanitizing is on' => [self::PUSH + ['VORTEX_DB_PUSH_SANITIZE' => '1'], [], []],

      'presets-mixed: depot that nothing pushes to' => [['VORTEX_DB_PULL_FROM' => 'stage'] + self::PUSH, [], ['presets-mixed' => 'VORTEX_DB_DEPOT is set, but VORTEX_DB_PULL_FROM is "stage"']],
      'presets-mixed: push leaves the depot out' => [self::PUSH + $second + ['VORTEX_DB_PUSH_TO' => 'depot2'], [], ['presets-mixed' => 'Nothing pushes to depot, which VORTEX_DB_PULL_FROM names']],
      'presets-mixed: push names the depot' => [self::PUSH + $second + ['VORTEX_DB_PUSH_TO' => 'depot2, depot'], [], []],
      'presets-mixed: depot of a migration' => [self::PUSH + $db2, [], []],
      'presets-mixed: registry without image storage' => [['VORTEX_DB_STORAGE' => 'dump'] + self::IMAGE, [], ['presets-mixed' => 'VORTEX_DB_PULL_FROM names a registry, but VORTEX_DB_STORAGE is not "image"']],
      'presets-mixed: image storage without the registry' => [['VORTEX_DB_PULL_FROM' => 'depot'] + self::IMAGE, [], ['presets-mixed' => 'VORTEX_DB_STORAGE is "image", but VORTEX_DB_PULL_FROM does not name']],
      'presets-mixed: image without dumps' => [self::REGISTRY + ['VORTEX_DB_PULL_FROM' => 'depot2', 'VORTEX_DB_STORAGE' => 'image'], [], ['presets-mixed' => 'there is no depot on ftp or s3']],
      'presets-mixed: database and files' => [self::PUSH + ['VORTEX_FILES_PULL_FROM' => 'prod'], [], ['presets-mixed' => 'in different ways: sanitized push and sanitized pull.']],

      'pull-production' => [$pull + self::S3, [], ['pull-production' => '"vortex pull db" reads Production, although depot (s3) is there. Set VORTEX_DB_PULL_FROM to depot.']],
      'pull-production: name of the environment' => [['VORTEX_DB_PULL_FROM' => 'main', 'VORTEX_ENVIRONMENT_PROD' => 'main'] + self::S3, [], ['pull-production' => 'reads Production']],
      'pull-production: no depot' => [$pull, [], []],

      'image-production' => [self::PUSH + $image, self::LAGOON, ['image-production' => 'VORTEX_DB_IMAGE has a value on Production']],
      'image-production: empty in the hosting' => [self::PUSH + $image, self::LAGOON + ['VORTEX_DB_IMAGE' => ''], []],
      'image-production: other environment' => [self::PUSH + $image, ['LAGOON_ENVIRONMENT_TYPE' => 'development'] + self::LAGOON, []],
      'image-production: Acquia' => [self::PUSH + $image, ['AH_SITE_ENVIRONMENT' => 'prod'], []],

      'production-unclear: only the hosting' => [['VORTEX_ENVIRONMENT_PROD' => 'live'], self::LAGOON, ['production-unclear' => 'The hosting says that "main" is Production, but VORTEX_ENVIRONMENT_PROD does not name it.']],
      'production-unclear: only the project' => [['VORTEX_ENVIRONMENT_PROD' => 'test'], ['AH_SITE_ENVIRONMENT' => 'test'], ['production-unclear' => 'The hosting says that "test" is not Production, but VORTEX_ENVIRONMENT_PROD names it.']],
      'production-unclear: both agree' => [['VORTEX_ENVIRONMENT_PROD' => 'main'], self::LAGOON, []],
      'production-unclear: project does not say' => [[], self::LAGOON, []],
      'production-unclear: not on hosting' => [['VORTEX_ENVIRONMENT_PROD' => 'main'], [], []],
    ];
  }

  #[DataProvider('dataProviderPublicCache')]
  public function testPublicCache(array $variables, string $event, ?HttpResponse $response, ?string $expected): void {
    file_put_contents(self::$tmp . '/event.json', $event);
    $http = new RecordingHttpClient();
    $http->responses = $response instanceof HttpResponse ? [$response] : [];

    $check = new ConfigurationCheck(new Variables($variables + ['GITHUB_EVENT_PATH' => self::$tmp . '/event.json', 'VORTEX_DB_PULL_FROM' => 'prod', 'VORTEX_DB_PULL_SANITIZE' => '0'], [], []));
    $findings = $check->findPublicCache($http, ...$check->findRawDatabases());

    $this->assertCount($expected === NULL ? 0 : 1, $findings);
    $this->assertStringContainsString((string) $expected, isset($findings[0]) ? $findings[0]->text : '');
    $this->assertSame([], $http->responses, 'GitHub is asked only when it has to be.');
  }

  public static function dataProviderPublicCache(): array {
    $ci = ['CI' => 'true'];
    $github = $ci + ['GITHUB_REPOSITORY' => 'myorg/mysite'];
    $public = '{"repository": {"private": false}}';
    $circle = static fn(string $url): array => $ci + ['CIRCLE_REPOSITORY_URL' => $url];
    $found = 'because the repository is public';
    $ok = new HttpResponse(200);

    return [
      'event says public' => [$github, $public, NULL, $found],
      'event says private' => [$github, '{"repository": {"private": true}}', NULL, NULL],
      'schedule event, public' => [$github, '{"schedule": "0 1 * * *"}', $ok, $found],
      'schedule event, private' => [$github, '{}', new HttpResponse(404), NULL],
      'GitHub does not answer' => [$github, '', new HttpResponse(0, error: 'timeout'), 'GitHub did not say whether https://github.com/myorg/mysite is public: 0 (timeout).'],
      'CircleCI, SSH address' => [$circle('git@github.com:myorg/mysite.git'), '', $ok, $found],
      'CircleCI, HTTPS address' => [$circle('https://github.com/myorg/mysite'), '', $ok, $found],
      'CircleCI, other host' => [$circle('git@bitbucket.org:myorg/mysite.git'), '', NULL, NULL],
      'GitHub Enterprise' => [$github + ['GITHUB_SERVER_URL' => 'https://git.example.com'], '', NULL, NULL],
      'sanitized' => [$github + ['VORTEX_DB_PULL_SANITIZE' => '1'], $public, NULL, NULL],
      'image storage, which is built from a dump' => [$github + ['VORTEX_DB_STORAGE' => 'image'], $public, NULL, $found],
      'files are not cached' => [$github + ['VORTEX_DB_PULL_FROM' => '', 'VORTEX_FILES_PULL_FROM' => 'prod', 'VORTEX_FILES_PULL_SANITIZE' => '0'], $public, NULL, NULL],
      'not in CI' => [['GITHUB_REPOSITORY' => 'myorg/mysite'], $public, NULL, NULL],
    ];
  }

  public function testKindsOfRules(): void {
    $errors = array_values(array_filter(Rule::cases(), static fn(Rule $rule): bool => $rule->isError()));

    $this->assertCount(11, Rule::cases());
    $this->assertSame([Rule::CachePublic, Rule::ImageProduction, Rule::ImageNoRegistry, Rule::EnvDangerous], $errors);
  }

  #[DataProvider('dataProviderIgnore')]
  public function testIgnore(string $name, ?string $expected): void {
    $problems = Rule::findIgnoreProblems([$name]);

    $this->assertCount($expected === NULL ? 0 : 1, $problems);
    $this->assertStringContainsString((string) $expected, $problems[0] ?? '');
  }

  public static function dataProviderIgnore(): array {
    $cases = [
      'unknown' => ['copy-old', 'has an unknown warning "copy-old". Use depot-raw, presets-mixed, pull-production, copy-stale, key-too-wide, access-too-wide, production-unclear.'],
      'credentials stay hidden' => ['https://u:p@host', '"https://[redacted]@host"'],
    ];

    foreach (Rule::cases() as $rule) {
      $cases[$rule->value] = [$rule->value, $rule->isError() ? sprintf('cannot have "%s", because it is an error', $rule->value) : NULL];
    }

    return $cases;
  }

  public function testDatasetWithoutSettingIsSanitized(): void {
    $this->assertTrue((new ConfigurationCheck(new Variables([], [], [])))->isSanitized(Dataset::Files, 'PULL'));
  }

}
