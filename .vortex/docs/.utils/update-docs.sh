#!/usr/bin/env bash
##
# Update docs.
#
# @usage
# cd .vortex/docs && ./update-docs.sh
#
# The assertion markers below contain literal backticks: the table renders paths
# as inline code.
#
# shellcheck disable=SC2016

set -eu
[ "${VORTEX_DEBUG-}" = "1" ] && set -x

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../../../" && pwd)"

table="$(docker run --rm -v"${ROOT_DIR}:/app" drevops/shellvar:1.7.0 extract \
  --skip-text="@docs:skip" \
  --skip-description-prefix=";<" \
  --skip-description-prefix=";>" \
  --exclude-local \
  --exclude-from-file=.vortex/docs/.utils/variables/variables.excluded.txt \
  --sort \
  --unset "UNDEFINED" \
  --format=md-table \
  --md-inline-code-extra-file=.vortex/docs/.utils/variables/variables.inline-code-extra.txt \
  --md-link-vars \
  --md-link-vars-anchor-case=lower \
  --path-strip-prefix="/app/" \
  --column-order="Name,Description,Default value,Defined or used in" \
  --fields='name=Name;description=Description;default_value=Default value;paths=Defined or used in' \
  .env \
  .env.local.example \
  scripts \
  .vortex/docs/.utils/variables/extra)"

# An input that yields no variables leaves the table unchanged, which the CI
# diff check reports as up-to-date docs. Each input is asserted to be present in
# the extracted table instead, before the file is written.
#
# $1 - substring marking the input in the "Defined or used in" column.
# $2 - input path to name in the failure message.
assert_source_present() {
  case "${table}" in
    *"${1}"*) return 0 ;;
  esac

  echo "ERROR: Shellvar extracted no variables from '${2}'." >&2
  exit 1
}

# The replacements below alias the 'extra' stub paths onto display labels,
# so the assertions run while the paths are still verbatim.
assert_source_present '`.env`' '.env'
assert_source_present '`.env.local.example`' '.env.local.example'
assert_source_present '`scripts/' 'scripts'
assert_source_present '`.vortex/docs/.utils/variables/extra/' '.vortex/docs/.utils/variables/extra'

for label in \
  "environment.variables.sh=ENVIRONMENT" \
  "acquia.variables.sh=ACQUIA ENVIRONMENT" \
  "lagoon.variables.sh=LAGOON ENVIRONMENT" \
  ".env.local.example.variables.sh=.env.local.example" \
  ".env.variables.sh=.env" \
  "docker-compose.variables.sh=docker-compose.yml" \
  "ci.variables.sh=CI config"; do
  table="${table//".vortex/docs/.utils/variables/extra/${label%%=*}"/${label#*=}}"
done

if [ ! -d "${ROOT_DIR}/.vortex/tooling/vendor" ]; then
  composer --working-dir="${ROOT_DIR}/.vortex/tooling" install --no-interaction
fi

php "${ROOT_DIR}/.vortex/docs/.utils/update-references.php" <<<"${table}"
