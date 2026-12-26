#!/usr/bin/env bash
##
# Lint Vortex scripts.
#
# LCOV_EXCL_START

set -euo pipefail
[ "${VORTEX_DEBUG-}" = "1" ] && set -x

ROOT_DIR="$(dirname "$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)")"

[ ! -f "${ROOT_DIR}/.vortex/tests/vendor/bin/shellvar" ] && composer --working-dir="${ROOT_DIR}/.vortex/tests" install

# Mask out lines between '# @formatter:off' and '# @formatter:on' so that
# shfmt does not reformat helper functions that are intentionally kept on
# a single line. Each masked line is replaced with a ':' (no-op) placeholder
# indented to match the '# @formatter:off' line's own indentation, so the
# surrounding code parses as valid bash at the expected scope.
mask_protected() {
  awk -v file="${1}" '
    /# @formatter:off/ {
      in_block = 1
      match($0, /^[[:space:]]*/)
      indent = substr($0, 1, RLENGTH)
      print
      next
    }
    /# @formatter:on/ {
      in_block = 0
      print
      next
    }
    in_block { print indent ":"; next }
    { print }
    END {
      if (in_block) {
        printf "Unclosed formatter block in %s: missing # @formatter:on\n", file > "/dev/stderr"
        exit 2
      }
    }
  ' "${1}"
}

targets=()
while IFS= read -r -d $'\0'; do
  targets+=("${REPLY}")
done < <(
  find \
    "${ROOT_DIR}"/scripts \
    "${ROOT_DIR}"/.circleci \
    "${ROOT_DIR}"/hooks/library \
    "${ROOT_DIR}"/.vortex/docs \
    "${ROOT_DIR}"/.vortex/tooling/tests \
    "${ROOT_DIR}"/.vortex/tooling/playground \
    -type f \
    \( -name "*.sh" -or -name "*.bash" -or -name "*.bats" \) \
    -not -path "*vendor*" -not -path "*node_modules*" -not -path "*fixtures*" \
    -print0

  # Tooling scripts in '.vortex/tooling/src/' are extensionless executables;
  # include them unconditionally. PHP classes there are linted by the tooling
  # Composer 'lint' script.
  find \
    "${ROOT_DIR}"/.vortex/tooling/src \
    -type f \
    -not -name "*.php" \
    -print0

  # Container scripts are named after the command they provide, so they have no
  # extension.
  find \
    "${ROOT_DIR}"/.docker/scripts \
    -type f \
    -not -name "*.md" -not -name ".gitkeep" \
    -print0
)

echo "==> Linting Vortex scripts and tests in ${ROOT_DIR}."
for file in "${targets[@]}"; do

  if [ -f "${file}" ]; then
    echo "Checking file ${file}"
    if ! LC_ALL=C.UTF-8 shellcheck "${file}"; then
      exit 1
    fi

    if ! mask_protected "${file}" | LC_ALL=C.UTF-8 shfmt -i 2 -ci -s -d; then
      exit 1
    fi
  fi
done

# LCOV_EXCL_STOP
