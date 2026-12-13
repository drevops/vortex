#!/usr/bin/env bash
##
# Benchmark spike: pad the database dump to a target size.
#
# Appends a 'bench_payload' table with 1 MB rows of random data to
# .data/db.sql until it holds BENCH_DB_SIZE_MB megabytes, read from
# .bench.env. Random data compresses poorly, so the CI cache stores close to
# the full size.
#
# shellcheck disable=SC1091

set -eu

. ./.bench.env

file=".data/db.sql"

if [ ! -f "${file}" ]; then
  echo "==> ${file} does not exist."
  exit 1
fi

echo "==> Padding ${file} with ${BENCH_DB_SIZE_MB} MB."

{
  echo 'DROP TABLE IF EXISTS `bench_payload`;'
  echo 'CREATE TABLE `bench_payload` (`id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY, `data` LONGTEXT NOT NULL) ENGINE=InnoDB;'
  # 786432 random bytes encode to 1 MB of base64 text.
  for _ in $(seq 1 "${BENCH_DB_SIZE_MB}"); do
    printf "INSERT INTO \`bench_payload\` (\`data\`) VALUES ('%s');\n" "$(head -c 786432 /dev/urandom | base64 -w 0)"
  done
} >>"${file}"

du -h "${file}"
