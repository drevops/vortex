<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Traits;

use DrevOps\VortexTooling\CopyWriter;

/**
 * Creates stand-ins for the programs that work with the site's database.
 *
 * They keep the "database" in 'database.json': its tables, and the name in the
 * 'vortex_copy' table. The procedure that dropping tables keeps is the file
 * 'other-data'. They write their calls to 'calls.log'. A file with the name
 * 'fail-<command>' makes a command fail. With 'DATABASE_HOST', they use the
 * spare database in 'spare.json', and write its name, user and password to
 * 'login.json'. 'fail-start' has the number of times that its host name cannot
 * be read.
 *
 * The migration has the same in 'database2.json', which the connection
 * 'migrate' and the variable 'DATABASE2_HOST' lead to. 'connections.json' has
 * the connections of the site. 'same-server' makes both lead to 1 server.
 */
trait SiteDatabaseTrait {

  /**
   * Creates the stand-ins for Drush, the database client and 'sanitizer'.
   */
  protected function createDatabase(): void {
    mkdir('.data');
    mkdir('vendor/bin', 0755, TRUE);

    $this->createProgram('vendor/bin/drush', <<<'PHP'
    $is_migration = in_array("--database=migrate", $argv, TRUE);
    $prefix = $is_migration ? "DATABASE2_" : "DATABASE_";
    $file = getenv($prefix . "HOST") ? "spare.json" : ($is_migration ? "database2.json" : "database.json");
    $database = json_decode(file_get_contents($file), TRUE);
    $query = $argv[3] ?? "";
    file_put_contents("calls.log", $argv[2] . ($is_migration ? " migrate" : "") . "\n", FILE_APPEND);
    if (file_exists("fail-" . str_replace(":", "-", $argv[2]))) {
      exit(4);
    }
    if ($argv[2] === "sql:connect") {
      echo "mysql --user='drupal' --password='SEC RET' --database='" . ($is_migration ? "migration" : "site") . "'\n";
    }
    elseif ($argv[2] === "sql:conf") {
      $connections = json_decode(file_get_contents("connections.json"), TRUE);
      if (getenv("DATABASE2_HOST")) {
        $connections["migrate"]["default"]["host"] = getenv("DATABASE2_HOST");
      }
      echo "PHP Warning: something\n" . json_encode($connections, JSON_PRETTY_PRINT) . "\n";
    }
    elseif (str_contains($query, "@@port")) {
      echo ($is_migration && !file_exists("same-server") ? "b" : "a") . "/3306/drupal\n";
    }
    elseif ($argv[2] === "sql:drop") {
      $database = ["tables" => [], "copy" => NULL];
    }
    elseif ($query === "SELECT @@hostname") {
      $fails = file_exists("fail-start") ? (int) file_get_contents("fail-start") : 0;
      if ($fails > 0) {
        file_put_contents("fail-start", $fails - 1);
        exit(1);
      }
      file_put_contents("login.json", json_encode([getenv($prefix . "NAME"), getenv($prefix . "USERNAME"), getenv($prefix . "PASSWORD")]));
      echo (file_exists("host-ignored") ? "site-database" : getenv($prefix . "HOST")) . "\n";
    }
    elseif ($query === "SHOW TABLES") {
      echo implode("\n", $database["tables"]) . "\n";
    }
    elseif (str_starts_with($query, "SHOW TABLES LIKE")) {
      echo $database["copy"] === NULL ? "\n" : "vortex_copy\n";
    }
    elseif (str_starts_with($query, "SELECT table_comment")) {
      echo ($database["pending"] ?? "") . "\n";
    }
    elseif (preg_match("/^ALTER TABLE vortex_copy COMMENT = '(.*)'$/", $query, $matches)) {
      $database["pending"] = $matches[1];
    }
    elseif (str_starts_with($query, "SELECT HEX")) {
      echo strtoupper(bin2hex($database["copy"])) . "\n";
    }
    elseif (preg_match("/0x([0-9a-f]+)/", $query, $matches)) {
      $database["copy"] = hex2bin($matches[1]);
      unset($database["pending"]);
    }
    elseif (str_starts_with($query, "UPDATE users_field_data")) {
      $database["accounts"][] = $query;
    }
    elseif (str_contains($query, "information_schema.routines")) {
      echo file_exists("other-data") ? "1\n" : "0\n";
    }
    elseif (str_starts_with($query, "CREATE PROCEDURE")) {
      if (file_exists("fail-procedure")) {
        exit(4);
      }
      touch("other-data");
    }
    elseif (str_starts_with($query, "SELECT COUNT")) {
      echo isset($database["accounts"]) ? "0\n" : "1\n";
    }
    file_put_contents($file, json_encode($database));
    PHP);

    $this->createProgram('bin/mysql', <<<'PHP'
    if ($argv[1] === "--help") {
      echo file_get_contents("client-help.txt");
      exit(file_exists("fail-help") ? 1 : 0);
    }
    file_put_contents("calls.log", "mysql " . json_encode(array_slice($argv, 1)) . "\n", FILE_APPEND);
    $sql = stream_get_contents(STDIN);
    file_put_contents("loaded.sql", $sql);
    if (str_contains($sql, "BROKEN")) {
      fwrite(STDERR, "ERROR 1064 at line 1\n");
      exit(1);
    }
    preg_match_all("/CREATE TABLE (\w+)/", $sql, $matches);
    $is_migration = in_array("--database=migration", $argv, TRUE);
    $file = getenv($is_migration ? "DATABASE2_HOST" : "DATABASE_HOST") ? "spare.json" : ($is_migration ? "database2.json" : "database.json");
    $database = json_decode(file_get_contents($file), TRUE);
    $database["tables"] = $matches[1];
    file_put_contents($file, json_encode($database));
    PHP);

    $this->createSanitizer("CREATE TABLE sanitized (id INT);\n" . CopyWriter::LAST_LINE . "2026-12-26 09:00:00\n");

    file_put_contents('client-help.txt', "  --binary-mode\n  --sandbox  Disallow commands that access the file system\n");
  }

  /**
   * Creates a 'sanitizer'.
   *
   * @param string $dump
   *   The dump that it prints.
   * @param int $exit_code
   *   The exit code.
   */
  protected function createSanitizer(string $dump, int $exit_code = 0): void {
    $this->createProgram('bin/sanitizer', sprintf('file_put_contents("calls.log", "sanitizer " . implode(" ", array_slice($argv, 1)) . "\n", FILE_APPEND); file_put_contents("sanitizer-login.json", json_encode(array_filter(getenv(), static fn(string $name): bool => str_starts_with($name, "SANITIZER_DB_"), ARRAY_FILTER_USE_KEY))); echo %s; exit(%d);', var_export($dump, TRUE), $exit_code));
  }

  /**
   * Creates a PHP program.
   *
   * @param string $path
   *   The path.
   * @param string $code
   *   The code.
   */
  protected function createProgram(string $path, string $code): void {
    file_put_contents($path, sprintf("#!%s\n<?php\n%s\n", PHP_BINARY, $code));
    chmod($path, 0755);
  }

  /**
   * Reads the stand-in for the database.
   *
   * @return array<mixed>
   *   The tables and the name of the copy.
   */
  protected function readDatabase(): array {
    return (array) json_decode((string) file_get_contents('database.json'), TRUE, flags: JSON_THROW_ON_ERROR);
  }

  /**
   * Reads the calls of the stand-ins.
   *
   * @return list<string>
   *   The calls, in order.
   */
  protected function readCalls(): array {
    return file_exists('calls.log') ? file('calls.log', FILE_IGNORE_NEW_LINES) ?: [] : [];
  }

}
