#!/usr/bin/env bash
##
# Run Vortex tests in CI.
#
# LCOV_EXCL_START

set -eu
[ "${VORTEX_DEBUG-}" = "1" ] && set -x

ROOT_DIR="$(dirname "$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)")"

SCRIPTS_DIR="${ROOT_DIR}/.vortex/tooling/src"

TOOLING_DIR="${ROOT_DIR}/.vortex/tooling"

BATS_DIR="${TOOLING_DIR}/tests"

# ------------------------------------------------------------------------------

# Configure git username and email if it is not set.
[ "$(git config --global user.name)" = "" ] && echo "==> Configuring global test git user name" && git config --global user.name "Test user"
[ "$(git config --global user.email)" = "" ] && echo "==> Configuring global test git user email" && git config --global user.email "someone@example.com"

# Create stub of local framework.
docker network create amazeeio-network 2>/dev/null || true

echo "==> Run common functional tests."
[ ! -d "${TOOLING_DIR}/node_modules" ] && echo "  > Install tooling Node dependencies." && yarn --cwd="${TOOLING_DIR}" install --frozen-lockfile

bats() {
  pushd "${ROOT_DIR}" >/dev/null || exit 1
  "${TOOLING_DIR}/node_modules/.bin/bats" "$@"
  popd >/dev/null || exit 1
}

# Runs a test file under kcov. The output is printed when the file finishes, so
# that files running at the same time do not mix their lines.
bats_coverage_file() {
  local file="${1}"
  local name
  local status=0

  name="$(basename "${file}" .bats)"
  kcov --include-pattern=.sh,.bash --bash-parse-files-in-dir="${SCRIPTS_DIR}","${BATS_DIR}" --exclude-pattern=vendor,node_modules "${COVERAGE_PARTS_DIR}/${name}" "${TOOLING_DIR}/node_modules/.bin/bats" "${file}" >"${COVERAGE_LOGS_DIR}/${name}.log" 2>&1 || status=1
  cat "${COVERAGE_LOGS_DIR}/${name}.log"

  return "${status}"
}

# Runs each test file under a separate kcov process and merges the reports.
# A single kcov process over the whole suite grows until the runner kills it.
bats_coverage() {
  local dir="${1}"
  local status=0

  export SCRIPTS_DIR BATS_DIR TOOLING_DIR
  export COVERAGE_PARTS_DIR="${VORTEX_DEV_TEST_COVERAGE_DIR}-parts"
  export COVERAGE_LOGS_DIR="${VORTEX_DEV_TEST_COVERAGE_DIR}-logs"
  export -f bats_coverage_file

  pushd "${ROOT_DIR}" >/dev/null || exit 1
  rm -rf "${COVERAGE_PARTS_DIR}" "${COVERAGE_LOGS_DIR}"
  mkdir -p "${VORTEX_DEV_TEST_COVERAGE_DIR}" "${COVERAGE_PARTS_DIR}" "${COVERAGE_LOGS_DIR}"

  # The largest files take the longest, so they start first.
  # shellcheck disable=SC2012,SC2016
  ls -S "${dir}"/*.bats | xargs -P "$(nproc)" -I {} bash -c 'bats_coverage_file "${1}"' _ {} || status=1

  kcov --merge "${VORTEX_DEV_TEST_COVERAGE_DIR}" "${COVERAGE_PARTS_DIR}"/*
  popd >/dev/null || exit 1

  return "${status}"
}

if [ -n "${VORTEX_DEV_TEST_COVERAGE_DIR:-}" ]; then
  bats_coverage "${BATS_DIR}/unit"
else
  bats "${BATS_DIR}/unit"
fi

# LCOV_EXCL_STOP
