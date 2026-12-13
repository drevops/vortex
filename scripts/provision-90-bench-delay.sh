#!/usr/bin/env bash
##
# Benchmark spike: delay the end of provisioning.
#
# Sleeps for BENCH_PROVISION_DELAY_SECONDS from .bench.env, standing in for
# the post-provision work of a large project.
#
# shellcheck disable=SC1091

set -eu
[ "${VORTEX_DEBUG-}" = "1" ] && set -x

# @formatter:off
info() { printf "   ==> %s\n" "${1}"; }
task() { printf "     > %s\n" "${1}"; }
pass() { printf "     + %s\n" "${1}"; }
# @formatter:on

# ------------------------------------------------------------------------------

[ -f ./.bench.env ] || exit 0

. ./.bench.env

info "Started benchmark provision delay."

task "Sleeping for ${BENCH_PROVISION_DELAY_SECONDS} seconds."
sleep "${BENCH_PROVISION_DELAY_SECONDS}"
pass "Slept for ${BENCH_PROVISION_DELAY_SECONDS} seconds."

info "Finished benchmark provision delay."
