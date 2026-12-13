<?php

/**
 * @file
 * Quant Hosting provider settings.
 *
 * Do not place any custom settings in this file.
 * It is used to explicitly map provider environments to
 * $settings['environment'] and set platform-specific settings only.
 * Instead, use per-module settings files.
 */

declare(strict_types=1);

// The platform does not tell a container which environment it runs in. The
// deployment workflow sets QUANT_ENV_TYPE in every hosted environment on
// each deployment: 'production' in the 'production' environment and
// 'development' in every other one. The local stack sets it to 'local' or
// leaves it empty.
$quant_hosting_env_type = getenv('QUANT_ENV_TYPE');

if (!empty($quant_hosting_env_type) && $quant_hosting_env_type !== 'local') {
  $settings['environment'] = $quant_hosting_env_type === 'production' ? ENVIRONMENT_PROD : ENVIRONMENT_DEV;

  // The platform provides the credentials of the managed database in the
  // DB_* variables.
  $quant_hosting_db = &$databases['default']['default'];
  $quant_hosting_db['host'] = getenv('DB_HOST') ?: $quant_hosting_db['host'];
  $quant_hosting_db['port'] = getenv('DB_PORT') ?: $quant_hosting_db['port'];
  $quant_hosting_db['database'] = getenv('DB_DATABASE') ?: $quant_hosting_db['database'];
  $quant_hosting_db['username'] = getenv('DB_USERNAME') ?: $quant_hosting_db['username'];
  $quant_hosting_db['password'] = getenv('DB_PASSWORD') ?: $quant_hosting_db['password'];

  // Connections to the managed database are encrypted unless DB_TLS_ENABLED
  // is set to '0'. The server certificate is verified when the image carries
  // the certificate authority bundle of the database service.
  if (getenv('DB_TLS_ENABLED') !== '0') {
    $quant_hosting_db_ca = getenv('DB_TLS_CA') ?: '/opt/rds-ca-certs/rds-ca-cert-bundle.pem';
    if (is_readable($quant_hosting_db_ca)) {
      $quant_hosting_db['pdo'][\PDO::MYSQL_ATTR_SSL_CA] = $quant_hosting_db_ca;
      $quant_hosting_db['pdo'][\PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = TRUE;
    }
    else {
      // An empty certificate authority path turns the encryption on without
      // the verification of the server certificate.
      $quant_hosting_db['pdo'][\PDO::MYSQL_ATTR_SSL_CA] = '';
      $quant_hosting_db['pdo'][\PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = FALSE;
    }
  }

  // The default salt is derived from the database host name before this file
  // is loaded. Production must have its own secret salt. Other environments
  // derive it from the database credentials, which are unique per environment.
  if (empty(getenv('DRUPAL_HASH_SALT'))) {
    if ($settings['environment'] === ENVIRONMENT_PROD) {
      throw new \RuntimeException('DRUPAL_HASH_SALT is required in the production environment.');
    }
    $settings['hash_salt'] = hash('sha256', implode(':', [
      $quant_hosting_db['host'],
      $quant_hosting_db['database'],
      $quant_hosting_db['username'],
      $quant_hosting_db['password'],
    ]));
  }

  unset($quant_hosting_db);

  // The platform serves requests through its edge proxy.
  if (getenv('DRUPAL_REVERSE_PROXY') !== '0') {
    $settings['reverse_proxy'] = TRUE;
    $quant_hosting_proxy_addresses = getenv('DRUPAL_REVERSE_PROXY_ADDRESSES');
    // Without a list of proxy addresses, trust the address the request came
    // from: only the platform proxy can reach the container.
    $settings['reverse_proxy_addresses'] = !empty($quant_hosting_proxy_addresses) ? array_map(trim(...), explode(',', $quant_hosting_proxy_addresses)) : [$_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'];
  }

  $settings['cache_prefix']['default'] = (getenv('VORTEX_PROJECT') ?: 'drupal') . '_' . $quant_hosting_env_type;

  // The platform sets REDIS_ENABLED to 'true' and provides the connection
  // details when a managed cache is attached to the application. The Redis
  // module settings file, loaded after this one, reads DRUPAL_REDIS_ENABLED
  // and REDIS_HOST.
  if (getenv('REDIS_ENABLED') === 'true') {
    putenv('DRUPAL_REDIS_ENABLED=1');

    if (getenv('REDIS_TLS') === '1' && !str_starts_with((string) getenv('REDIS_HOST'), 'tls://')) {
      putenv('REDIS_HOST=tls://' . (getenv('REDIS_HOST') ?: 'redis'));
    }

    $quant_hosting_redis_user = getenv('REDIS_USER');
    $quant_hosting_redis_password = getenv('REDIS_PASSWORD');
    if (!empty($quant_hosting_redis_password)) {
      // A password alone is passed as is, a user with a password as a pair.
      $settings['redis.connection']['password'] = $quant_hosting_redis_password;
      if (!empty($quant_hosting_redis_user)) {
        $settings['redis.connection']['password'] = [$quant_hosting_redis_user, $quant_hosting_redis_password];
      }
    }

    // The managed cache is shared by the environments of the application and
    // stores keys by hash slot. The hash tag keeps the keys of an environment
    // in a single slot, so that operations on several keys work.
    $settings['cache_prefix']['default'] = '{' . (getenv('CACHE_PREFIX') ?: $settings['cache_prefix']['default']) . '}';
  }

  // Trusted host patterns for the platform routes.
  // Do not modify this section. Instead, add your custom patterns to the
  // settings.php file.
  // URL when accessed from PHP processes in the container.
  $settings['trusted_host_patterns'][] = '^cli$';
  // Autogenerated routes of the platform.
  $settings['trusted_host_patterns'][] = '^[a-z0-9-]+\.apps\.(?:stage\.)?(?:quant\.cloud|quantgovsites\.com)$';
}
