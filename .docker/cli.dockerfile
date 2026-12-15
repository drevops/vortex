# check=skip=SecretsUsedInArgOrEnv
# CLI container.
#
# All CLI operations performed in this container.
#
# The codebase comes from the 'php' image. The 'vendor' stage installs this
# image's own PHP dependencies, with development packages only when
# VORTEX_CLI_DEV_DEPENDENCIES is 1, and they replace the copied ones.
#
# The check skipped above is BuildKit's twin of DL3064, ignored inline below.
#
# @see https://hub.docker.com/r/uselagoon/php-8.4-cli-drupal/tags
# @see https://github.com/uselagoon/lagoon-images/tree/main/images/php-cli-drupal

ARG PHP_IMAGE
FROM ${PHP_IMAGE:-php} AS php

FROM uselagoon/php-8.4-cli-drupal:26.12.1 AS base

# Add missing variables.
# @todo Remove once https://github.com/uselagoon/lagoon/issues/3121 is resolved.
ARG LAGOON_PR_HEAD_BRANCH=""
ENV LAGOON_PR_HEAD_BRANCH=${LAGOON_PR_HEAD_BRANCH}
ARG LAGOON_PR_HEAD_SHA=""
ENV LAGOON_PR_HEAD_SHA=${LAGOON_PR_HEAD_SHA}

ARG WEBROOT=web
ENV WEBROOT=${WEBROOT}

ARG DRUPAL_PUBLIC_FILES="sites/default/files"
ENV DRUPAL_PUBLIC_FILES=${DRUPAL_PUBLIC_FILES}

ARG DRUPAL_PRIVATE_FILES="sites/default/files/private"
ENV DRUPAL_PRIVATE_FILES=${DRUPAL_PRIVATE_FILES}

ARG DRUPAL_TEMPORARY_FILES="${TMP:-/tmp}"
ENV DRUPAL_TEMPORARY_FILES=${DRUPAL_TEMPORARY_FILES}

ARG DRUPAL_THEME="your_site_theme"
ENV DRUPAL_THEME=${DRUPAL_THEME}

ARG VORTEX_FRONTEND_BUILD_SKIP="0"
ENV VORTEX_FRONTEND_BUILD_SKIP=${VORTEX_FRONTEND_BUILD_SKIP}

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_CACHE_DIR=/tmp/.composer/cache

# Allow custom PHP runtime configuration for Drush CLI commands.
ARG PHP_INI_SCAN_DIR=""
ENV PHP_INI_SCAN_DIR="${PHP_INI_SCAN_DIR}:/app/drush/php-ini"

# Add more tools.
# hadolint ignore=DL3018 # the package set tracks the pinned base image
RUN apk add --no-cache ncurses pv tzdata autoconf g++ make && \
    pie install --no-build-tools-check pecl/pcov && \
    docker-php-ext-install pcntl && \
    apk del g++ make autoconf

COPY ./.docker/config/cli/custom.ini /usr/local/etc/php/conf.d/custom.ini

WORKDIR /app

################################################################################
FROM base AS vendor

# Token is used to access private repositories. Builds read it from the
# 'package_token' build secret. Lagoon passes project variables only as build
# arguments, so its builds fall back to this argument.
# @see https://github.com/uselagoon/build-deploy-tool/blob/main/internal/generator/build_data.go
# hadolint ignore=DL3064 # Lagoon passes the token only as a build argument
ARG PACKAGE_TOKEN=""

# Install development dependencies too. Set to 1 only for images that run
# linting and tests, never for deployed images.
ARG VORTEX_CLI_DEV_DEPENDENCIES="0"

# Only the dependency manifests are copied, so a change to any other file
# reuses the cached dependencies.
COPY patches /app/patches
COPY composer.json composer.* patches.lock.* /app/

#;< VORTEX_DEV
# Copy the in-tree drevops/vortex-tooling package so the path repository
# declared in composer.json can resolve during the build. Consumer sites
# get the package from packagist; the installer strips this block.
COPY .vortex/tooling /app/.vortex/tooling
#;> VORTEX_DEV

RUN --mount=type=secret,id=package_token \
    token=$(if [ -s /run/secrets/package_token ]; then cat /run/secrets/package_token; else echo "${PACKAGE_TOKEN}"; fi) && \
    if [ -n "${token}" ]; then export COMPOSER_AUTH="{\"github-oauth\": {\"github.com\": \"${token}\"}}"; fi && \
    if [ "${VORTEX_CLI_DEV_DEPENDENCIES}" = "1" ]; then \
      COMPOSER_MEMORY_LIMIT=-1 composer install -n --ansi --prefer-dist --no-autoloader; \
    else \
      COMPOSER_MEMORY_LIMIT=-1 composer install -n --no-dev --ansi --prefer-dist --no-autoloader; \
    fi

# Root Node.js packages are only linters and test runners.
COPY package.json package-lock.json /app/
# hadolint ignore=DL3059 # separate layer, so a package.json change keeps the Composer layer
RUN mkdir -p /app/node_modules && \
    if [ "${VORTEX_CLI_DEV_DEPENDENCIES}" = "1" ]; then \
      npm ci --no-progress --no-audit --no-fund --cache /tmp/npm-cache && \
      rm -rf /tmp/npm-cache; \
    fi

################################################################################
# The last stage, so a build without a target produces it.
FROM base AS cli

ARG VORTEX_CLI_DEV_DEPENDENCIES="0"

COPY --from=php /app /app

# Copied after the codebase, so this image's dependencies replace the ones
# from the 'php' image.
COPY --from=vendor /app/vendor /app/vendor
COPY --from=vendor /app/node_modules /app/node_modules

# The autoloader maps classes in the codebase, so it is generated here and not
# in the 'vendor' stage, which holds only the manifests.
RUN if [ "${VORTEX_CLI_DEV_DEPENDENCIES}" = "1" ]; then \
      composer dump-autoload -n --ansi; \
    else \
      composer dump-autoload -n --no-dev --ansi --optimize; \
    fi
