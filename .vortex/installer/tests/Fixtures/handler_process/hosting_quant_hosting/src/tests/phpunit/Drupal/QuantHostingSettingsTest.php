<?php

declare(strict_types=1);

namespace Drupal;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Class QuantHostingSettingsTest.
 *
 * Tests for Quant Hosting provider settings.
 */
#[Group('drupal_settings')]
class QuantHostingSettingsTest extends SettingsTestCase {

  /**
   * Test that the environment type is mapped from the platform type.
   */
  #[DataProvider('dataProviderEnvironment')]
  public function testEnvironment(array $vars, string $expected): void {
    $this->setEnvVars($vars);

    $this->requireSettingsFile();

    $this->assertSettingsContains(['environment' => $expected]);
  }

  /**
   * Data provider for the environment type mapping.
   */
  public static function dataProviderEnvironment(): \Iterator {
    yield 'not set' => [[], self::ENVIRONMENT_LOCAL];
    yield 'local' => [['QUANT_ENV_TYPE' => 'local'], self::ENVIRONMENT_LOCAL];
    yield 'development' => [['QUANT_ENV_TYPE' => 'development'], self::ENVIRONMENT_DEV];
    yield 'unknown' => [['QUANT_ENV_TYPE' => 'other'], self::ENVIRONMENT_DEV];
    yield 'production' => [['QUANT_ENV_TYPE' => 'production', 'DRUPAL_HASH_SALT' => 'salt'], self::ENVIRONMENT_PROD];
    yield 'override' => [['QUANT_ENV_TYPE' => 'development', 'ENVIRONMENT_TYPE' => self::ENVIRONMENT_STAGE], self::ENVIRONMENT_STAGE];
  }

  /**
   * Test that the platform database variables are not used locally.
   */
  public function testDatabaseLocal(): void {
    $this->setEnvVars([
      'QUANT_ENV_TYPE' => 'local',
      'DB_HOST' => 'platform_host',
      'DATABASE_HOST' => 'local_host',
    ]);

    $this->requireSettingsFile();

    $this->assertSame('local_host', $this->databases['default']['default']['host']);
    $this->assertArrayNotHasKey('pdo', $this->databases['default']['default']);
  }

  /**
   * Test that the platform database variables are mapped.
   */
  public function testDatabase(): void {
    $this->setEnvVars([
      'QUANT_ENV_TYPE' => 'development',
      'DB_HOST' => 'platform_host',
      'DB_PORT' => '3307',
      'DB_DATABASE' => 'platform_database',
      'DB_USERNAME' => 'platform_username',
      'DB_PASSWORD' => 'platform_password',
      'DB_TLS_CA' => '/nonexistent/ca.pem',
    ]);

    $this->requireSettingsFile();

    $database = $this->databases['default']['default'];
    $this->assertSame('platform_host', $database['host']);
    $this->assertSame('3307', $database['port']);
    $this->assertSame('platform_database', $database['database']);
    $this->assertSame('platform_username', $database['username']);
    $this->assertSame('platform_password', $database['password']);
    $this->assertSame('', $database['pdo'][\PDO::MYSQL_ATTR_SSL_CA]);
    $this->assertFalse($database['pdo'][\PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT]);
  }

  /**
   * Test that the server certificate is verified when the bundle is present.
   */
  public function testDatabaseTlsVerified(): void {
    $this->setEnvVars([
      'QUANT_ENV_TYPE' => 'development',
      'DB_TLS_CA' => __FILE__,
    ]);

    $this->requireSettingsFile();

    $database = $this->databases['default']['default'];
    $this->assertSame(__FILE__, $database['pdo'][\PDO::MYSQL_ATTR_SSL_CA]);
    $this->assertTrue($database['pdo'][\PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT]);
  }

  /**
   * Test that the connection encryption can be turned off.
   */
  public function testDatabaseTlsDisabled(): void {
    $this->setEnvVars([
      'QUANT_ENV_TYPE' => 'development',
      'DB_TLS_ENABLED' => '0',
    ]);

    $this->requireSettingsFile();

    $this->assertArrayNotHasKey('pdo', $this->databases['default']['default']);
  }

  /**
   * Test that the hash salt is derived from the database credentials.
   */
  public function testHashSaltDerived(): void {
    $this->setEnvVars([
      'QUANT_ENV_TYPE' => 'development',
      'DB_HOST' => 'h',
      'DB_DATABASE' => 'd',
      'DB_USERNAME' => 'u',
      'DB_PASSWORD' => 'p',
    ]);

    $this->requireSettingsFile();

    $this->assertSettingsContains(['hash_salt' => hash('sha256', 'h:d:u:p')]);
  }

  /**
   * Test that the provided hash salt is used.
   */
  public function testHashSaltProvided(): void {
    $this->setEnvVars([
      'QUANT_ENV_TYPE' => 'production',
      'DRUPAL_HASH_SALT' => 'provided_salt',
    ]);

    $this->requireSettingsFile();

    $this->assertSettingsContains(['hash_salt' => 'provided_salt']);
  }

  /**
   * Test that production refuses to run without a hash salt.
   */
  public function testHashSaltRequiredInProduction(): void {
    $this->setEnvVars([
      'QUANT_ENV_TYPE' => 'production',
    ]);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('DRUPAL_HASH_SALT is required in the production environment.');

    $this->requireSettingsFile();
  }

  /**
   * Test reverse proxy and trusted host settings.
   */
  public function testProxyAndHosts(): void {
    $this->setEnvVars([
      'QUANT_ENV_TYPE' => 'development',
      'DRUPAL_REVERSE_PROXY_ADDRESSES' => '10.0.0.1, 10.0.0.2',
    ]);

    $this->requireSettingsFile();

    $this->assertSettingsContains([
      'reverse_proxy' => TRUE,
      'reverse_proxy_addresses' => ['10.0.0.1', '10.0.0.2'],
    ]);

    $patterns = $this->settings['trusted_host_patterns'];
    $this->assertContains('^cli$', $patterns);
    $route = end($patterns);
    $this->assertMatchesRegularExpression('/' . $route . '/', 'app--feature-1--org.apps.quantgovsites.com');
    $this->assertMatchesRegularExpression('/' . $route . '/', 'app--main--org--2.apps.quantgovsites.com');
    $this->assertMatchesRegularExpression('/' . $route . '/', 'app--main--org.apps.quant.cloud');
    $this->assertMatchesRegularExpression('/' . $route . '/', 'app--main--org.apps.stage.quant.cloud');
    $this->assertDoesNotMatchRegularExpression('/' . $route . '/', 'app--main--org.apps.quantgovsites.com.example.com');
    $this->assertDoesNotMatchRegularExpression('/' . $route . '/', 'example.com');
  }

  /**
   * Test that the managed cache variables of the platform are mapped.
   */
  public function testManagedCache(): void {
    $this->setEnvVars([
      'QUANT_ENV_TYPE' => 'development',
      'REDIS_ENABLED' => 'true',
      'REDIS_HOST' => 'cache.example.com',
      'REDIS_TLS' => '1',
      'REDIS_USER' => 'cache_user',
      'REDIS_PASSWORD' => 'cache_password',
      'CACHE_PREFIX' => 'app_env',
    ]);

    $this->requireSettingsFile();

    $this->assertSame('1', getenv('DRUPAL_REDIS_ENABLED'));
    $this->assertSame('tls://cache.example.com', getenv('REDIS_HOST'));
    $this->assertSame(['cache_user', 'cache_password'], $this->settings['redis.connection']['password']);
    $this->assertSame('{app_env}', $this->settings['cache_prefix']['default']);
  }

  /**
   * Test that the cache settings stay as they are without a managed cache.
   */
  public function testManagedCacheNotAttached(): void {
    $this->setEnvVars([
      'QUANT_ENV_TYPE' => 'development',
    ]);

    $this->requireSettingsFile();

    $this->assertArrayNotHasKey('redis.connection', $this->settings);
    $this->assertStringStartsNotWith('{', $this->settings['cache_prefix']['default']);
  }

  /**
   * Test that the reverse proxy can be turned off.
   */
  public function testProxyDisabled(): void {
    $this->setEnvVars([
      'QUANT_ENV_TYPE' => 'development',
      'DRUPAL_REVERSE_PROXY' => '0',
    ]);

    $this->requireSettingsFile();

    $this->assertSettingsNotContains(['reverse_proxy' => TRUE]);
  }

}
