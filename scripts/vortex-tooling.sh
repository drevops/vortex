#!/usr/bin/env bash
##
# Install 'drevops/vortex-tooling' and the libraries it requires into 'vendor/'.
#
# Host-side recipes (ahoy fresh, ahoy doctor, etc.) and the
# 'vendor/bin/vortex' application need the package before the project's full
# 'composer install' has run. This script installs it via a throwaway Composer
# project in 'vendor-temp/' and copies the result into 'vendor/'. A later
# 'composer install' replaces everything copied. The project's composer.lock is
# not touched.
#
# In a 'vendor/' that Composer has already installed, only the missing tooling
# package and its 'vortex-*' scripts are added. The 'vortex' application needs the
# project's autoloader to include the package, so Composer has to install it.
#
# Idempotent: exits early if the package, its binaries and the autoloader exist.
#
# Patches declared for 'drevops/vortex-tooling' in the project composer.json
# under 'extra.patches' (and the optional 'extra.patches-file') are copied
# over to the throwaway project and applied automatically by
# 'cweagans/composer-patches' during install.
#
# shellcheck disable=SC1090,SC1091

set -eu
[ "${VORTEX_DEBUG-}" = "1" ] && set -x
# @formatter:off
xtrace_off() { { set +x; } 2>/dev/null; }
xtrace_on() { case "${VORTEX_DEBUG-}" in 1) set -x ;; esac; }
# @formatter:on

# ------------------------------------------------------------------------------

# @formatter:off
info() { [ "${TERM:-}" != "dumb" ] && tput colors >/dev/null 2>&1 && printf "\033[36m[INFO] %s\033[0m\n" "${1}" || printf "[INFO] %s\n" "${1}"; }
note() { printf "       %s\n" "${1}"; }
task() { _TASK_START=$(date +%s); [ "${TERM:-}" != "dumb" ] && tput colors >/dev/null 2>&1 && printf "\033[34m[TASK] %s\033[0m\n" "${1}" || printf "[TASK] %s\n" "${1}"; }
pass() { _d=""; [ -n "${_TASK_START:-}" ] && _d=" ($(($(date +%s) - _TASK_START))s)" && unset _TASK_START; [ "${TERM:-}" != "dumb" ] && tput colors >/dev/null 2>&1 && printf "\033[32m[ OK ] %s%s\033[0m\n" "${1}" "${_d}" || printf "[ OK ] %s%s\n" "${1}" "${_d}"; }
fail() { [ "${TERM:-}" != "dumb" ] && tput colors >/dev/null 2>&1 && printf "\033[31m[FAIL] %s\033[0m\n" "${1}" || printf "[FAIL] %s\n" "${1}"; exit "${2:-1}"; }
# @formatter:on

# Run Composer without exposing its progress output, which is an internal detail
# of this bootstrap rather than something that was asked for. The captured
# output is replayed on stderr when the command fails, so failures remain
# diagnosable. Debug mode streams the output as it happens.
composer_run() {
  if [ "${VORTEX_DEBUG-}" = "1" ]; then
    composer "$@"
    return
  fi

  local output status=0
  output=$(composer "$@" 2>&1) || status=$?

  if [ "${status}" -ne 0 ]; then
    if [ -n "${output}" ]; then
      printf "%s\n" "${output}" >&2
    fi

    fail "Composer command failed." "${status}"
  fi
}

# Already installed - nothing to do. If the package is present but its
# 'vendor/bin/' proxies or the autoloader are missing, remove it so the install
# below re-creates all of them.
if [ -d ./vendor/drevops/vortex-tooling ]; then
  if [ -f ./vendor/autoload.php ] && compgen -G './vendor/bin/vortex-*' >/dev/null; then
    exit 0
  fi
  rm -rf ./vendor/drevops/vortex-tooling
fi

info "Started Vortex tooling installation."

mkdir -p vendor-temp vendor/drevops

# Always remove the throwaway project on exit - including when an intermediate
# step fails under 'set -e' - so a re-run never starts from a dirty state.
trap 'rm -rf vendor-temp' EXIT

# Authenticate Composer with GitHub if a token is available, to avoid hitting
# the anonymous API rate limit when downloading packages from GitHub.
xtrace_off
if [ -n "${VORTEX_COMPOSER_PACKAGE_TOKEN:-}" ]; then
  export COMPOSER_AUTH="{\"github-oauth\": {\"github.com\": \"${VORTEX_COMPOSER_PACKAGE_TOKEN}\"}}"
fi
xtrace_on

# Bootstrap a throwaway Composer project that requires only the tooling: at the
# version from composer.lock, or at the constraint from composer.json when it is
# not locked.
#
# A conflict with every version other than the locked one holds the libraries at
# their locked versions. Development versions are left out because they can come
# from a repository that the throwaway project does not have. Advisories and the
# cooldown do not block a locked version, so neither can break the bootstrap.
# Versions that are not locked follow the dependency policy of the project.
# shellcheck disable=SC2016
php -r '
  $name = "drevops/vortex-tooling";
  $lock = is_file("composer.lock") ? json_decode(file_get_contents("composer.lock"), TRUE) : [];
  $locked = array_column($lock["packages"] ?? [], "version", "name");
  $root = json_decode(file_get_contents("composer.json"), TRUE);
  $project = ["require" => [$name => $locked[$name] ?? $root["require"][$name]]];

  if (isset($locked[$name])) {
    unset($locked[$name]);
    $pinned = array_filter($locked, fn($version) => !preg_match("/^dev-|-dev$/", $version));
    $project["conflict"] = (object) array_map(fn($version) => "!=" . $version, $pinned);
    $project["minimum-stability"] = "dev";
    $project["prefer-stable"] = TRUE;
    $project["config"]["policy"]["advisories"]["block"] = FALSE;
  }
  elseif (isset($root["config"]["policy"])) {
    $project["config"]["policy"] = $root["config"]["policy"];
  }

  file_put_contents("vendor-temp/composer.json", json_encode($project));
'

#;< VORTEX_DEV
# In dev mode the package is not yet on Packagist, so add a path repository
# pointing at the in-tree copy. The CLI install command strips this VORTEX_DEV-fenced
# block from consumer sites.
composer_run --working-dir=vendor-temp config repositories.vortex-tooling --json '{"type":"path","url":"../.vortex/tooling","options":{"symlink":false,"versions":{"drevops/vortex-tooling":"2.0.0-alpha1"}}}'
#;> VORTEX_DEV

# Carry over inline patches declared for our package, if any.
patches=$(composer config extra.patches.drevops/vortex-tooling --json 2>/dev/null) || patches=
if [ -n "${patches}" ] && [ "${patches}" != "[]" ] && [ "${patches}" != "{}" ]; then
  composer_run --working-dir=vendor-temp config extra.patches.drevops/vortex-tooling --json "${patches}"
fi

# Carry over the patches-file pointer, if defined. Prefix with '..' so the
# path resolves from inside 'vendor-temp/' back to the project root.
patches_file=$(composer config extra.patches-file 2>/dev/null) || patches_file=
if [ -n "${patches_file}" ]; then
  composer_run --working-dir=vendor-temp config extra.patches-file "../${patches_file}"
fi

# When any patches were registered, pull in the composer-patches plugin and
# allow it to run during install.
if [ -n "${patches}" ] || [ -n "${patches_file}" ]; then
  composer_run --working-dir=vendor-temp require --no-update cweagans/composer-patches:^2
  composer_run --working-dir=vendor-temp config allow-plugins.cweagans/composer-patches true
  # Inline 'extra.patches' paths (and paths inside a 'patches-file') are
  # relative to the project root. Copy the project 'patches/' directory into
  # the throwaway project so those paths resolve from inside 'vendor-temp/'.
  if [ -d patches ]; then
    cp -R patches vendor-temp/
  fi
fi

composer_run --working-dir=vendor-temp install --no-dev --no-interaction

#;< VORTEX_DEV
# The 2.x tooling marks itself as "Vortex 2.x tooling" in its composer.json
# description. Fail the bootstrap if a non-2.x tooling was resolved.
if ! grep -q 'Vortex 2.x tooling' vendor-temp/vendor/drevops/vortex-tooling/composer.json; then
  echo "ERROR: resolved drevops/vortex-tooling is not the 2.x tooling (composer.json description marker not found)." >&2
  exit 1
fi
#;> VORTEX_DEV

# Keep the binaries aside until everything they load is in place, so an
# interrupted run is not taken for a finished one.
mv vendor-temp/vendor/bin vendor-temp/bin

if [ -f vendor/composer/installed.json ]; then
  # Composer manages this 'vendor/', so its libraries and autoloader stay as is.
  mv vendor-temp/vendor/drevops/vortex-tooling vendor/drevops/
  rm -f vendor-temp/bin/vortex
else
  # Without 'installed.json' Composer treats every package as not installed, so
  # 'composer install' replaces all of them.
  rm -f vendor-temp/vendor/composer/installed.json
  rm -f vendor/bin/vortex vendor/bin/vortex-*
  cp -R vendor-temp/vendor/. vendor/
fi

# Expose the tooling binaries under 'vendor/bin/'. The throwaway install created
# them as proxies with relative targets, which resolve once the proxies sit
# alongside the package under 'vendor/'.
mkdir -p vendor/bin
for bin in vendor-temp/bin/vortex*; do
  [ -e "${bin}" ] && mv "${bin}" vendor/bin/
done

pass "Finished Vortex tooling installation."
